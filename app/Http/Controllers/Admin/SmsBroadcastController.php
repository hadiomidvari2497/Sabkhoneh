<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendSmsJob;
use App\Models\SmsBroadcast;
use App\Models\SmsLog;
use App\Models\SmsProvider;
use App\Models\User;
use App\Support\JalaliDate;
use App\Support\MobileNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** ارسال پیامک دلخواه برای کاربران فعال با شماره موبایل تأییدشده. */
class SmsBroadcastController extends Controller
{
    private const MAX_RECIPIENTS = 2000;

    public function index()
    {
        $provider = SmsProvider::current();
        $recipients = $this->recipients();

        return view('admin.sms.broadcast.index', [
            'recipientCount' => $recipients->count(),
            'recipientSearchUrl' => route('admin.sms.broadcast.recipients'),
            'provider' => $provider,
            'providerReady' => $provider && $provider->last_test_ok === true,
            'maxRecipients' => self::MAX_RECIPIENTS,
            'canViewLogs' => auth('admin')->user()?->hasPermission('sms.logs') ?? false,
            'canManageProviders' => auth('admin')->user()?->hasPermission('sms.settings') ?? false,
            'scheduledBroadcasts' => SmsBroadcast::query()->latest('id')->limit(20)->get(),
        ]);
    }

    public function recipientSearch(Request $request)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:80']]);
        $term = trim(MobileNumber::toLatinDigits((string) ($data['q'] ?? '')));
        // نام‌ها ممکن است با «ی/ک» فارسی یا «ي/ك» عربی ذخیره شده باشند؛ هر دو حالت جستجو می‌شود.
        $termFa = strtr($term, ['ي' => 'ی', 'ك' => 'ک']);
        $termAr = strtr($term, ['ی' => 'ي', 'ک' => 'ك']);
        $nameTerms = array_values(array_unique([$term, $termFa, $termAr]));
        // شماره ممکن است با 09، +98، 0098 یا بدون صفر ذخیره شده باشد؛ فقط هسته‌ی رقمی جستجو می‌شود.
        $digits = preg_replace('/\D/', '', $term);
        $core = preg_replace('/^(?:0098|98|0)/', '', $digits);
        $users = $this->eligibleRecipientsQuery()
            ->when($term !== '', fn ($base) => $base->where(function ($query) use ($term, $nameTerms, $digits, $core) {
                foreach ($nameTerms as $t) {
                    $query->orWhere('first_name', 'like', '%'.$t.'%')
                        ->orWhere('last_name', 'like', '%'.$t.'%')
                        ->orWhere('company_name', 'like', '%'.$t.'%');
                }
                $query->orWhere('mobile', 'like', '%'.$term.'%');
                if ($digits !== '') {
                    $query->orWhere('mobile', 'like', '%'.$digits.'%');
                    $query->orWhereRaw('CAST(id AS CHAR) LIKE ?', ['%'.$digits.'%']);
                }
                if (strlen($core) >= 2) {
                    $query->orWhere('mobile', 'like', '%'.$core.'%');
                }
            }))
            ->orderBy('id')
            ->limit(50)
            ->get(['id', 'mobile', 'first_name', 'last_name', 'company_name', 'person_type'])
            ->filter(fn (User $user) => MobileNumber::normalize($user->mobile) !== null)
            ->values()
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->display_name !== '' ? $user->display_name : 'کاربر بدون نام', 'mobile' => MobileNumber::normalize($user->mobile)]);
        return response()->json(['data' => $users]);
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:1000'],
            'expected_count' => ['required', 'integer', 'min:1', 'max:'.self::MAX_RECIPIENTS],
            'recipient_mode' => ['required', 'in:all,selected'],
            'recipient_ids' => ['required_if:recipient_mode,selected', 'array', 'min:1', 'max:'.self::MAX_RECIPIENTS],
            'recipient_ids.*' => ['integer', 'distinct'],
            'confirmation' => ['required', 'in:ارسال'],
            'authorized' => ['accepted'],
        ], [
            'message.required' => 'متن پیامک را وارد کنید.',
            'message.min' => 'متن پیامک باید حداقل ۳ کاراکتر باشد.',
            'message.max' => 'متن پیامک نمی‌تواند بیشتر از ۱۰۰۰ کاراکتر باشد.',
            'expected_count.required' => 'تعداد گیرندگان مشخص نیست؛ صفحه را دوباره بارگذاری کنید.',
            'confirmation.in' => 'برای تأیید عملیات، عبارت «ارسال» را دقیق وارد کنید.',
            'authorized.accepted' => 'تأیید مجاز بودن ارسال پیامک الزامی است.',
        ]);

        $recipients = $this->resolveRecipients($data);
        if ($recipients->count() !== (int) $data['expected_count']) {
            throw ValidationException::withMessages([
                'expected_count' => 'فهرست کاربران از زمان پیش‌نمایش تغییر کرده است. صفحه را تازه‌سازی و تعداد گیرندگان را دوباره بررسی کنید.',
            ]);
        }

        if ($recipients->isEmpty() || $recipients->count() > self::MAX_RECIPIENTS) {
            throw ValidationException::withMessages([
                'expected_count' => 'تعداد گیرندگان خارج از محدوده مجاز است.',
            ]);
        }

        $provider = SmsProvider::current();
        if (! $provider || $provider->last_test_ok !== true) {
            throw ValidationException::withMessages([
                'provider' => 'برای جلوگیری از ارسال ناخواسته، ابتدا یک اتصال پیامکی پیش‌فرض را فعال و تست موفق آن را ثبت کنید.',
            ]);
        }

        $sent = 0;
        $queued = 0;
        $failed = 0;
        foreach ($recipients as $user) {
            $mobile = MobileNumber::normalize($user->mobile);
            if (! $mobile) {
                continue;
            }

            $log = SmsLog::create([
                'user_id' => $user->id,
                'mobile' => $mobile,
                'template_key' => 'admin_broadcast',
                'body' => $data['message'],
                'status' => 'queued',
            ]);

            try {
                // در اتصال sync ارسال همان لحظه انجام می‌شود؛ در database/redis به worker سپرده می‌شود.
                SendSmsJob::dispatch($log->id, $mobile, $data['message'], 'admin_broadcast');
                $log->refresh();
                match ($log->status) {
                    'sent' => $sent++,
                    'failed' => $failed++,
                    default => $queued++,
                };
            } catch (Throwable $e) {
                $log->refresh();
                if ($log->status === 'queued') {
                    $log->update([
                        'status' => 'failed',
                        'gateway' => $provider->name,
                        'error' => 'ارسال در صف قرار نگرفت: '.Str::limit($e->getMessage(), 180, '…'),
                    ]);
                }
                $failed++;
            }
        }

        return redirect()->route('admin.sms.broadcast.index')->with('status', sprintf(
            'نتیجه ثبت %s پیامک: %s ارسال‌شده، %s در صف و %s ناموفق. جزئیات هر شماره در آرشیو پیامک موجود است.',
            number_format($sent + $queued + $failed),
            number_format($sent),
            number_format($queued),
            number_format($failed)
        ));
    }

    public function schedule(Request $request)
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:1000'],
            'expected_count' => ['required', 'integer', 'min:1', 'max:'.self::MAX_RECIPIENTS],
            'recipient_mode' => ['required', 'in:all,selected'],
            'recipient_ids' => ['required_if:recipient_mode,selected', 'array', 'min:1', 'max:'.self::MAX_RECIPIENTS],
            'recipient_ids.*' => ['integer', 'distinct'],
            'date' => ['required', 'string', 'max:10'],
            'time' => ['required', 'regex:/^(?:[01]\\d|2[0-3]):[0-5]\\d$/'],
            'confirmation' => ['required', 'in:زمان‌بندی'],
            'authorized' => ['accepted'],
        ], [
            'message.required' => 'متن پیامک را وارد کنید.',
            'date.required' => 'تاریخ ارسال را وارد کنید.',
            'time.required' => 'ساعت ارسال را وارد کنید.',
            'time.regex' => 'ساعت ارسال معتبر نیست.',
            'confirmation.in' => 'برای تأیید، عبارت «زمان‌بندی» را دقیق وارد کنید.',
            'authorized.accepted' => 'تأیید مجاز بودن ارسال پیامک الزامی است.',
        ]);

        $recipients = $this->resolveRecipients($data);
        if ($recipients->count() !== (int) $data['expected_count']) {
            throw ValidationException::withMessages(['expected_count' => 'فهرست کاربران تغییر کرده است. صفحه را تازه‌سازی کنید.']);
        }
        if ($recipients->isEmpty() || $recipients->count() > self::MAX_RECIPIENTS) {
            throw ValidationException::withMessages(['expected_count' => 'تعداد گیرندگان خارج از محدوده مجاز است.']);
        }

        $provider = SmsProvider::current();
        if (! $provider || $provider->last_test_ok !== true) {
            throw ValidationException::withMessages(['provider' => 'ابتدا اتصال پیامکی پیش‌فرض را فعال و تست موفق آن را ثبت کنید.']);
        }

        $date = JalaliDate::parse($data['date']);
        if (! $date) {
            throw ValidationException::withMessages(['date' => 'تاریخ شمسی واردشده معتبر نیست.']);
        }
        $scheduledAt = $date->setTimeFromTimeString($data['time'])->timezone(config('app.timezone'));
        if ($scheduledAt->lt(now()->addMinute())) {
            throw ValidationException::withMessages(['time' => 'زمان ارسال باید حداقل یک دقیقه در آینده باشد.']);
        }
        if ($scheduledAt->gt(now()->addYear())) {
            throw ValidationException::withMessages(['date' => 'امکان زمان‌بندی بیشتر از یک سال آینده وجود ندارد.']);
        }

        $snapshot = $recipients->map(fn (User $user) => ['user_id' => $user->id, 'mobile' => MobileNumber::normalize($user->mobile)])->values()->all();
        $broadcast = SmsBroadcast::create([
            'admin_user_id' => auth('admin')->id(),
            'message' => $data['message'],
            'recipients' => $snapshot,
            'recipient_count' => count($snapshot),
            'scheduled_at' => $scheduledAt,
            'status' => 'pending',
        ]);

        return redirect()->route('admin.sms.broadcast.index')->with('status',
            'ارسال '.number_format($broadcast->recipient_count).' پیامک برای '.JalaliDate::format($scheduledAt).' ساعت '.$scheduledAt->format('H:i').' زمان‌بندی شد.');
    }

    public function cancel(SmsBroadcast $broadcast)
    {
        $cancelled = SmsBroadcast::query()
            ->whereKey($broadcast->id)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled']);

        if (! $cancelled) {
            return redirect()->route('admin.sms.broadcast.index')->withErrors(['broadcast' => 'این برنامه قبلاً شروع شده یا لغو شده است.']);
        }

        return redirect()->route('admin.sms.broadcast.index')->with('status', 'ارسال زمان‌بندی‌شده لغو شد.');
    }
    private function recipients()
    {
        return $this->eligibleRecipientsQuery()
            ->orderBy('id')
            ->get(['id', 'mobile'])
            ->filter(fn (User $user) => MobileNumber::normalize($user->mobile) !== null)
            ->values();
    }

    private function eligibleRecipientsQuery()
    {
        return User::query()
            ->where('status', 'active')
            ->whereNotNull('mobile_verified_at')
            ->whereNotNull('mobile')
            ->where('mobile', '!=', '');
    }

    private function resolveRecipients(array $data)
    {
        if ($data['recipient_mode'] === 'all') {
            return $this->recipients();
        }
        $ids = array_values(array_unique(array_map('intval', $data['recipient_ids'] ?? [])));
        if ($ids === [] || count($ids) > self::MAX_RECIPIENTS) {
            throw ValidationException::withMessages(['recipient_ids' => 'حداقل یک گیرنده و حداکثر ۲۰۰۰ گیرنده را انتخاب کن.']);
        }
        $recipients = $this->eligibleRecipientsQuery()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get(['id', 'mobile'])
            ->filter(fn (User $user) => MobileNumber::normalize($user->mobile) !== null)
            ->values();
        if ($recipients->count() !== count($ids)) {
            throw ValidationException::withMessages(['recipient_ids' => 'یک یا چند گیرنده انتخاب‌شده دیگر فعال یا دارای شماره تأییدشده معتبر نیستند. دوباره انتخاب کن.']);
        }
        return $recipients;
    }
}
