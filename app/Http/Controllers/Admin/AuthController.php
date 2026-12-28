<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\OtpException;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Auth\OtpService;
use App\Services\AdminTelegramService;
use App\Support\MobileNumber;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    private const CHALLENGE_TTL = 300;
    private const CHALLENGE_MAX_TRIES = 5;

    public function showLogin()
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:60'], 'password' => ['required', 'string']]);
        $guard = Auth::guard('admin');
        $provider = $guard->getProvider();
        $credentials = ['username' => $data['username'], 'password' => $data['password'], 'status' => 'active'];
        $user = $provider->retrieveByCredentials($credentials);

        if (! $user || ! $provider->validateCredentials($user, $credentials)) {
            return back()->withErrors(['username' => 'نام کاربری یا رمز عبور نادرست است.'])->onlyInput('username');
        }

        if ($user->two_factor_enabled && $user->two_factor_secret) {
            $request->session()->put('admin_2fa', [
                'id' => $user->id, 'remember' => $request->boolean('remember'),
                'expires' => now()->timestamp + self::CHALLENGE_TTL, 'started_at' => now()->timestamp, 'tries' => 0,
            ]);

            return redirect()->route('admin.two-factor.challenge');
        }

        return $this->finish($request, $user, $request->boolean('remember'));
    }

    public function challenge(Request $request)
    {
        $pending = $this->pendingChallenge($request);
        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'نشست تأیید دومرحله‌ای منقضی شده است؛ دوباره وارد شوید.');
        }

        $user = AdminUser::with('baleConnection')->find($pending['id']);
        $telegramAvailable = $user && $user->isActive() && $user->two_factor_enabled
            && $user->two_factor_telegram_enabled && $user->telegram_chat_id && $user->telegram_verified_at;
        $baleAvailable = $user && $user->isActive() && $user->two_factor_enabled
            && filled(config('bale.bot_token')) && $user->baleConnection?->chat_id;

        return view('admin.two-factor', [
            // Each linked and verified delivery channel is available as an independent user-selected option.
            'smsAvailable' => $user && $user->isActive() && $user->two_factor_enabled
                && $user->two_factor_sms_enabled && $user->mobile && $user->mobile_verified_at,
            'telegramAvailable' => $telegramAvailable,
            'baleAvailable' => (bool) $baleAvailable,
            'maskedMobile' => $user?->mobile ? substr($user->mobile, 0, 4).'*****'.substr($user->mobile, -2) : null,
            'recoveryAvailable' => $user && count($user->two_factor_recovery_codes ?? []) > 0,
            'recoveryDelay' => max(0, (($pending['started_at'] ?? now()->timestamp) + 120) - now()->timestamp),
        ]);
    }

    public function requestSmsChallenge(Request $request, AdminTelegramService $telegram)
    {
        $pending = $this->pendingChallenge($request);
        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'نشست تأیید دومرحله‌ای منقضی شده است.');
        }

        $user = AdminUser::find($pending['id']);
        if (! $user || ! $user->isActive() || ! $user->two_factor_enabled) {
            return redirect()->route('admin.login')->with('error', 'ورود ممکن نیست.');
        }

        try {
            $telegram->issueTwoFactorCode($user, 'sms');
        } catch (OtpException $exception) {
            return back()->with('two_factor_tab', 'otp')->withErrors(['otp_code' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            report($exception);
            return back()->with('two_factor_tab', 'otp')->withErrors(['otp_code' => 'ارسال کد پیامکی ناموفق بود.']);
        }

        return back()->with('two_factor_tab', 'otp')->with('status', 'کد ورود فقط از طریق پیامک ارسال شد.');
    }

    public function verifySmsChallenge(Request $request, OtpService $otp)
    {
        $pending = $this->pendingChallenge($request);
        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'نشست تأیید دومرحله‌ای منقضی شده است.');
        }

        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);
        $user = AdminUser::find($pending['id']);
        if (! $user || ! $user->isActive() || ! $user->two_factor_enabled || ! $user->two_factor_sms_enabled
            || ! $user->mobile || ! $user->mobile_verified_at) {
            $request->session()->forget('admin_2fa');

            return redirect()->route('admin.login')->withErrors(['username' => 'ورود ممکن نیست.']);
        }

        $ok = $otp->verify($user->mobile, MobileNumber::toLatinDigits($data['code']), 'admin_two_factor');
        if (! $ok) {
            $pending['tries']++;
            if ($pending['tries'] >= self::CHALLENGE_MAX_TRIES) {
                $request->session()->forget('admin_2fa');

                return redirect()->route('admin.login')->with('error', 'تعداد تلاش‌های ناموفق زیاد بود؛ دوباره وارد شوید.');
            }
            $request->session()->put('admin_2fa', $pending);

            return back()->with('two_factor_tab', 'sms')->withErrors(['code' => 'کد پیامکی نادرست یا منقضی شده است.']);
        }

        $request->session()->forget('admin_2fa');

        return $this->finish($request, $user, (bool) $pending['remember']);
    }

    public function requestTelegramChallenge(Request $request, AdminTelegramService $telegram)
    {
        $pending = $this->pendingChallenge($request);
        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'نشست تأیید دومرحله‌ای منقضی شده است.');
        }

        $user = AdminUser::find($pending['id']);
        if (! $user || ! $user->isActive() || ! $user->two_factor_enabled) {
            return redirect()->route('admin.login')->with('error', 'ورود ممکن نیست.');
        }

        try {
            $telegram->issueTwoFactorCode($user, 'telegram');
        } catch (OtpException $exception) {
            return back()->with('two_factor_tab', 'otp')->withErrors(['otp_code' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            report($exception);
            return back()->with('two_factor_tab', 'otp')->withErrors(['otp_code' => 'ارسال کد تلگرامی ناموفق بود.']);
        }

        return back()->with('two_factor_tab', 'otp')->with('status', 'کد ورود فقط از طریق تلگرام ارسال شد.');
    }

    public function requestBaleChallenge(Request $request, AdminTelegramService $telegram)
    {
        $pending = $this->pendingChallenge($request);
        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'نشست تأیید دومرحله‌ای منقضی شده است.');
        }

        $user = AdminUser::with('baleConnection')->find($pending['id']);
        if (! $user || ! $user->isActive() || ! $user->two_factor_enabled || ! $user->baleConnection?->chat_id) {
            return redirect()->route('admin.login')->with('error', 'ورود از طریق بله برای این حساب در دسترس نیست.');
        }

        try {
            $telegram->issueTwoFactorCode($user, 'bale');
        } catch (OtpException $exception) {
            return back()->with('two_factor_tab', 'otp')->withErrors(['otp_code' => $exception->getMessage()]);
        } catch (\\Throwable $exception) {
            report($exception);
            return back()->with('two_factor_tab', 'otp')->withErrors(['otp_code' => 'ارسال کد از طریق بله ناموفق بود.']);
        }

        return back()->with('two_factor_tab', 'otp')->with('status', 'کد ورود فقط از طریق بله ارسال شد.');
    }

    public function verifyTelegramChallenge(Request $request, OtpService $otp)
    {
        $pending = $this->pendingChallenge($request);
        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'نشست تأیید دومرحله‌ای منقضی شده است.');
        }

        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);
        $user = AdminUser::find($pending['id']);
        if (! $user || ! $user->isActive() || ! $user->two_factor_enabled
            || ! $user->two_factor_telegram_enabled || ! $user->telegram_chat_id || ! $user->telegram_verified_at) {
            $request->session()->forget('admin_2fa');
            return redirect()->route('admin.login')->withErrors(['username' => 'ورود ممکن نیست.']);
        }

        $otpMobile = $user->mobile ?: 'a'.base_convert((string) $user->id, 10, 36);
        $ok = $otp->verify($otpMobile, MobileNumber::toLatinDigits($data['code']), 'admin_two_factor');
        if (! $ok) {
            $pending['tries']++;
            if ($pending['tries'] >= self::CHALLENGE_MAX_TRIES) {
                $request->session()->forget('admin_2fa');
                return redirect()->route('admin.login')->with('error', 'تعداد تلاش‌های ناموفق زیاد بود؛ دوباره وارد شوید.');
            }
            $request->session()->put('admin_2fa', $pending);
            return back()->with('two_factor_tab', 'telegram')->withErrors(['telegram_code' => 'کد تلگرام یا پیامک پشتیبان نادرست یا منقضی شده است.']);
        }

        $request->session()->forget('admin_2fa');
        return $this->finish($request, $user, (bool) $pending['remember']);
    }

    public function verifyOtpChallenge(Request $request, OtpService $otp)
    {
        $pending = $this->pendingChallenge($request);
        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'نشست تأیید دومرحله‌ای منقضی شده است؛ دوباره وارد شوید.');
        }

        $data = $request->validate(['code' => ['required', 'string', 'size:6']]);
        $user = AdminUser::find($pending['id']);
        $smsAvailable = $user && $user->two_factor_sms_enabled && $user->mobile && $user->mobile_verified_at;
        $telegramAvailable = $user && $user->two_factor_telegram_enabled && $user->telegram_chat_id && $user->telegram_verified_at;
        $baleAvailable = $user && $user->baleConnection()->whereNotNull('chat_id')->exists();
        if (! $user || ! $user->isActive() || ! $user->two_factor_enabled || (! $smsAvailable && ! $telegramAvailable && ! $baleAvailable)) {
            $request->session()->forget('admin_2fa');
            return redirect()->route('admin.login')->withErrors(['username' => 'ورود ممکن نیست.']);
        }

        $otpMobile = $user->mobile ?: 'a'.base_convert((string) $user->id, 10, 36);
        $ok = $otp->verify($otpMobile, MobileNumber::toLatinDigits($data['code']), 'admin_two_factor');
        if (! $ok) {
            $pending['tries']++;
            if ($pending['tries'] >= self::CHALLENGE_MAX_TRIES) {
                $request->session()->forget('admin_2fa');
                return redirect()->route('admin.login')->with('error', 'تعداد تلاش‌های ناموفق زیاد بود؛ دوباره وارد شوید.');
            }
            $request->session()->put('admin_2fa', $pending);
            return back()->with('two_factor_tab', 'otp')->withErrors(['otp_code' => 'کد واردشده نادرست یا منقضی شده است.']);
        }

        $request->session()->forget('admin_2fa');
        return $this->finish($request, $user, (bool) $pending['remember']);
    }

    public function verifyChallenge(Request $request)
    {
        $pending = $this->pendingChallenge($request);
        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'نشست تأیید دومرحله‌ای منقضی شده است؛ دوباره وارد شوید.');
        }

        $user = AdminUser::find($pending['id']);
        if (! $user || ! $user->isActive() || ! $user->two_factor_enabled || ! $user->two_factor_secret) {
            $request->session()->forget('admin_2fa');

            return redirect()->route('admin.login')->withErrors(['username' => 'ورود ممکن نیست.']);
        }

        $code = MobileNumber::toLatinDigits((string) $request->input('code'));
        if (! Totp::verify($user->two_factor_secret, $code)) {
            $pending['tries']++;
            if ($pending['tries'] >= self::CHALLENGE_MAX_TRIES) {
                $request->session()->forget('admin_2fa');

                return redirect()->route('admin.login')->with('error', 'تعداد تلاش‌های ناموفق زیاد بود؛ دوباره وارد شوید.');
            }
            $request->session()->put('admin_2fa', $pending);

            return back()->with('two_factor_tab', 'authenticator')->withErrors(['code' => 'کد تأیید نادرست است.']);
        }

        $request->session()->forget('admin_2fa');

        return $this->finish($request, $user, (bool) $pending['remember']);
    }


    public function verifyRecoveryChallenge(Request $request)
    {
        $pending = $this->pendingChallenge($request);
        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'نشست تأیید دومرحله‌ای منقضی شده است؛ دوباره وارد شوید.');
        }

        $recoveryUnlockAt = ($pending['started_at'] ?? now()->timestamp) + 120;
        if (now()->timestamp < $recoveryUnlockAt) {
            return redirect()->route('admin.two-factor.challenge')->with('error', 'کد بازیابی اضطراری پس از گذشت دو دقیقه از شروع تأیید دومرحله‌ای فعال می‌شود.');
        }

        $data = $request->validate(['code' => ['required', 'string', 'min:16', 'max:22']]);
        $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', $data['code']));

        $user = DB::transaction(function () use ($pending, $code) {
            $admin = AdminUser::query()->whereKey($pending['id'])->lockForUpdate()->first();
            if (! $admin || ! $admin->isActive() || ! $admin->two_factor_enabled) {
                return null;
            }

            $codes = $admin->two_factor_recovery_codes ?? [];
            foreach ($codes as $index => $hash) {
                if (is_string($hash) && Hash::check($code, $hash)) {
                    unset($codes[$index]);
                    $admin->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                    return $admin;
                }
            }

            return null;
        });

        if (! $user) {
            $pending['tries']++;
            if ($pending['tries'] >= self::CHALLENGE_MAX_TRIES) {
                $request->session()->forget('admin_2fa');

                return redirect()->route('admin.login')->with('error', 'تعداد تلاش‌های ناموفق زیاد بود؛ دوباره وارد شوید.');
            }
            $request->session()->put('admin_2fa', $pending);

            return back()->with('show_recovery_form', true)->withErrors(['recovery_code' => 'کد بازیابی نامعتبر یا قبلاً استفاده شده است.']);
        }

        $request->session()->forget('admin_2fa');

        return $this->finish($request, $user, (bool) $pending['remember']);
    }

    public function logout(Request $request)
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('status', 'از پنل مدیریت خارج شدید.');
    }

    private function finish(Request $request, AdminUser $user, bool $remember)
    {
        Auth::guard('admin')->login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->to($this->landingUrl($request));
    }

    private function landingUrl(Request $request): string
    {
        $home = route('admin.dashboard');
        $intended = $request->session()->pull('url.intended');
        if (! is_string($intended)) {
            return $home;
        }

        $base = rtrim((string) parse_url($home, PHP_URL_PATH), '/');
        $path = (string) parse_url($intended, PHP_URL_PATH);
        $sameHost = parse_url($intended, PHP_URL_HOST) === parse_url($home, PHP_URL_HOST);

        return $sameHost && ($path === $base || str_starts_with($path, $base.'/')) ? $intended : $home;
    }

    private function pendingChallenge(Request $request): ?array
    {
        $pending = $request->session()->get('admin_2fa');
        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget('admin_2fa');

            return null;
        }

        return $pending;
    }
}
