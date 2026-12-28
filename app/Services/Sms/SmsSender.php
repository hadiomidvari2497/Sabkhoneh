<?php

namespace App\Services\Sms;

use App\Jobs\SendSmsJob;
use App\Models\SmsLog;
use App\Models\SmsTemplate;
use App\Models\User;
use App\Services\BaleNotificationDelivery;
use App\Services\NotificationChannelPreferences;
use Throwable;

/** رندر قالب ← ثبت لاگ ← ارسال فوری به‌صورت پیش‌فرض؛ صف اختیاری است. */
class SmsSender
{
    public function sendTemplate(string $key, string $mobile, array $vars = [], ?int $userId = null, ?int $buildingId = null): SmsLog
    {
        $body = $this->render($key, $vars, $buildingId);
        $user = $userId ? User::query()->with('baleConnection')->find($userId) : null;
        $channels = $user ? app(NotificationChannelPreferences::class)->channels($user, $key) : ['sms'];
        $sensitive = in_array($key, config('sms.sensitive', []), true);
        $baleAttempted = false;
        $baleSent = false;

        $log = SmsLog::create([
            'building_id' => $buildingId, 'user_id' => $userId, 'mobile' => $mobile,
            'template_key' => $key, 'body' => $sensitive ? '[محرمانه]' : $body, 'status' => 'queued',
        ]);

        if ($user?->baleConnection?->chat_id && in_array('bale', $channels, true)) {
            $baleAttempted = true;
            $baleSent = app(BaleNotificationDelivery::class)->sendToUser($user->id, $key, $body);
            if (! in_array('sms', $channels, true) && $baleSent) {
                $log->update(['status' => 'sent', 'gateway' => 'Bale', 'sent_at' => now()]);
                return $log->fresh();
            }
            // در حالت بله‌تنها، شکست ارسال بله با پیامک جبران می‌شود.
        }

        if (config('sms.queue', false)) {
            SendSmsJob::dispatch($log->id, $mobile, $body, $key, $vars);
            return $log;
        }

        try {
            SendSmsJob::dispatchSync($log->id, $mobile, $body, $key, $vars);
        } catch (Throwable $e) {
            $log->refresh();
            if ($log->status === 'queued') {
                $log->update([
                    'status' => 'failed', 'gateway' => 'unknown',
                    'error' => 'ارسال اجرا نشد: '.\Illuminate\Support\Str::limit($e->getMessage(), 200, '…'),
                ]);
            }
        }

        $log->refresh();
        // در ارسال هم‌زمان، بعد از ثبت شکست نهایی پیامک، بله به‌عنوان مسیر جایگزین امتحان می‌شود.
        if ($log->status === 'failed' && ! $baleAttempted) {
            app(BaleNotificationDelivery::class)->sendToUser($userId, $key, $body);
        }

        return $log->fresh();
    }

    private function render(string $key, array $vars, ?int $buildingId): string
    {
        $row = SmsTemplate::where('key', $key)->where('is_active', true)
            ->where(fn ($q) => $q->where('building_id', $buildingId)->orWhereNull('building_id'))
            ->orderByRaw('building_id is null')->first();
        $text = $row?->body ?? config("sms.templates.{$key}");
        if ($text === null) throw new \InvalidArgumentException("قالب پیامک «{$key}» تعریف نشده است.");
        $pairs = [];
        foreach ($vars as $k => $v) $pairs['{'.$k.'}'] = (string) $v;
        return strtr($text, $pairs);
    }
}
