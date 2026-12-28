<?php

namespace App\Services;

use App\Exceptions\OtpException;
use App\Models\AdminUser;
use App\Models\LoginOtp;
use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class AdminTelegramService
{
    public function __construct(private readonly SmsSender $sms) {}

    public function configured(): bool
    {
        return filled(config('telegram.bot_token'));
    }

    public function hasSuperAdminRecipients(): bool
    {
        $preferences = app(NotificationChannelPreferences::class);
        return AdminUser::query()->where('is_super', true)->where('status', 'active')
            ->with('baleConnection')->get()->contains(function (AdminUser $admin) use ($preferences) {
                $channels = $preferences->channels($admin, 'admin_alert');
                return (in_array('telegram', $channels, true) && $this->configured() && $admin->telegram_chat_id && $admin->telegram_verified_at)
                    || (in_array('bale', $channels, true) && (bool) $admin->baleConnection?->chat_id)
                    || (in_array('sms', $channels, true) && (bool) ($admin->mobile && $admin->mobile_verified_at))
                    || (in_array('sms', $channels, true) && (bool) $admin->baleConnection?->chat_id);
            });
    }

    public function createLink(AdminUser $admin): string
    {
        $username = (string) ($this->api('getMe')['result']['username'] ?? '');
        if ($username === '') {
            throw new \RuntimeException('Telegram bot username was not returned.');
        }
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        Cache::put($this->linkKey($token), $admin->id, now()->addMinutes((int) config('telegram.link_ttl_minutes', 10)));

        return 'https://t.me/'.$username.'?start='.$token;
    }

    /**
     * Uses getUpdates polling, so this bot must not have a webhook configured.
     * The administrator opens the one-time deep link, presses Start, then confirms here.
     */
    public function completeLink(AdminUser $admin): bool
    {
        $offset = (int) Cache::get('admin-telegram:update-offset', 0);
        $updates = $this->api('getUpdates', ['offset' => $offset, 'timeout' => 0, 'allowed_updates' => ['message']])['result'] ?? [];
        $nextOffset = $offset;

        // Preserve valid link messages for their intended admin, even if another admin polls first.
        foreach ($updates as $update) {
            $nextOffset = max($nextOffset, ((int) ($update['update_id'] ?? 0)) + 1);
            $message = $update['message'] ?? [];
            $text = trim((string) ($message['text'] ?? ''));
            if (! preg_match('/^\\/start(?:@\\w+)?\\s+([A-Za-z0-9_-]{20,80})$/', $text, $matches)) {
                continue;
            }

            $cacheKey = $this->linkKey($matches[1]);
            $ownerId = Cache::get($cacheKey);
            $chatId = $message['chat']['id'] ?? null;
            if (! $ownerId || ! is_scalar($chatId)) {
                continue;
            }

            Cache::put('admin-telegram:pending-chat:'.$ownerId, (string) $chatId, now()->addMinutes((int) config('telegram.link_ttl_minutes', 10)));
            Cache::forget($cacheKey);
        }

        Cache::put('admin-telegram:update-offset', $nextOffset, now()->addDays(30));
        $chatId = Cache::pull('admin-telegram:pending-chat:'.$admin->id);
        if (! $chatId) {
            return false;
        }

        $admin->forceFill([
            'telegram_chat_id' => (string) $chatId,
            'telegram_verified_at' => now(),
            'two_factor_telegram_enabled' => false,
        ])->save();

        return true;
    }

    /** Sends a one-time code only through the channel explicitly selected by the administrator. */
    public function issueTwoFactorCode(AdminUser $admin, string $channel): string
    {
        if (! in_array($channel, ['sms', 'telegram', 'bale'], true)) {
            throw new \InvalidArgumentException('Unsupported two-factor channel.');
        }

        $admin->loadMissing('baleConnection');
        $mobile = $admin->mobile ?: 'a'.base_convert((string) $admin->id, 10, 36);
        $smsEnabled = (bool) ($admin->two_factor_sms_enabled && $admin->mobile && $admin->mobile_verified_at);
        $telegramEnabled = (bool) ($admin->two_factor_telegram_enabled && $admin->telegram_chat_id && $admin->telegram_verified_at);
        $baleEnabled = (bool) ($admin->baleConnection?->chat_id && filled(config('bale.bot_token')));

        if (($channel === 'sms' && ! $smsEnabled) || ($channel === 'telegram' && ! $telegramEnabled) || ($channel === 'bale' && ! $baleEnabled)) {
            throw new OtpException(match ($channel) {
                'sms' => 'ورود پیامکی برای این حساب فعال نیست.',
                'telegram' => 'ورود تلگرامی برای این حساب فعال نیست.',
                default => 'برای ورود از طریق بله، ابتدا حساب بله مدیر را به صابخونه متصل کنید.',
            });
        }

        $purpose = 'admin_two_factor';
        $last = LoginOtp::where('mobile', $mobile)->where('purpose', $purpose)->latest('id')->first();
        if ($last && $last->created_at->diffInSeconds(now()) < 60) {
            throw new OtpException('لطفاً کمی صبر کنید و دوباره درخواست دهید.', 60 - (int) $last->created_at->diffInSeconds(now()));
        }
        if (LoginOtp::where('mobile', $mobile)->where('created_at', '>=', now()->subHour())->count() >= 5) {
            throw new OtpException('تعداد درخواست کد برای این حساب زیاد است؛ بعداً تلاش کنید.', 3600);
        }

        $code = (string) random_int(100000, 999999);
        try {
            $message = "صابخونه | کد ورود پنل مدیریت\n\nکد تأیید: {$code}\nاعتبار: ۲ دقیقه\nاگر شما درخواست ورود نداده‌اید، این پیام را نادیده بگیرید.";
            if ($channel === 'telegram') {
                $this->sendMessage((string) $admin->telegram_chat_id, $message);
            } elseif ($channel === 'bale') {
                app(BaleBotService::class)->sendMessage((string) $admin->baleConnection->chat_id, $message);
            } else {
                $log = $this->sms->sendTemplate('otp', $mobile, ['code' => $code]);
                if ($log->status === 'failed') {
                    throw new \RuntimeException('SMS gateway reported a failed delivery.');
                }
            }
        } catch (Throwable $exception) {
            report($exception);
            throw new OtpException(match ($channel) {
                'telegram' => 'ارسال کد از طریق تلگرام ناموفق بود. دوباره تلاش کنید یا روش دیگری را انتخاب کنید.',
                'bale' => 'ارسال کد از طریق بله ناموفق بود. دوباره تلاش کنید یا روش دیگری را انتخاب کنید.',
                default => 'ارسال کد از طریق پیامک ناموفق بود. دوباره تلاش کنید یا روش دیگری را انتخاب کنید.',
            });
        }

        DB::transaction(function () use ($mobile, $purpose, $code) {
            LoginOtp::where('mobile', $mobile)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);
            LoginOtp::create([
                'mobile' => $mobile,
                'purpose' => $purpose,
                'code_hash' => hash_hmac('sha256', "{$mobile}|{$purpose}|{$code}", (string) config('app.key')),
                'attempts' => 0,
                'expires_at' => now()->addSeconds(120),
            ]);
        });

        return $channel;
    }

    /** Sends an alert through every channel selected by each active super-admin. */
    public function sendToSuperAdmins(string $message): bool
    {
        $admins = AdminUser::query()->where('is_super', true)->where('status', 'active')->with('baleConnection')->get();
        if ($admins->isEmpty()) return false;

        $preferences = app(NotificationChannelPreferences::class);
        $allSent = true;
        foreach ($admins as $admin) {
            $sent = $this->sendToAdminChannels($admin, $message, $preferences->channels($admin, 'admin_alert'));
            $allSent = $allSent && $sent;
        }
        return $allSent;
    }

    /** Sends a test alert only to the currently signed-in administrator. */
    public function sendTestToAdmin(AdminUser $admin): bool
    {
        $message = "صابخونه | اعلان آزمایشی\n\nاین پیام برای بررسی کانال‌های انتخاب‌شده حساب مدیریت ارسال شده است.\nزمان: ".now()->format('Y/m/d H:i:s');
        return $this->sendToAdminChannels(
            $admin->loadMissing('baleConnection'),
            $message,
            app(NotificationChannelPreferences::class)->channels($admin, 'admin_alert')
        );
    }

    /** @param list<string> $channels */
    private function sendToAdminChannels(AdminUser $admin, string $message, array $channels): bool
    {
        $sentAny = false;
        $smsSent = false;

        if (in_array('telegram', $channels, true) && $this->configured() && $admin->telegram_chat_id && $admin->telegram_verified_at) {
            try {
                $this->sendMessage((string) $admin->telegram_chat_id, $message);
                $sentAny = true;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if (in_array('sms', $channels, true) && $admin->mobile && $admin->mobile_verified_at) {
            try {
                $log = $this->sms->sendTemplate('admin_alert', $admin->mobile, ['message' => $message]);
                $smsSent = $log->status === 'sent';
                $sentAny = $sentAny || $smsSent;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        // If Bale is selected, always send it. Otherwise, use it as SMS failure fallback.
        $shouldSendBale = in_array('bale', $channels, true) || (in_array('sms', $channels, true) && ! $smsSent);
        if ($shouldSendBale && $admin->baleConnection?->chat_id) {
            try {
                app(BaleBotService::class)->sendMessage($admin->baleConnection->chat_id, $message);
                $sentAny = true;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $sentAny;
    }

    private function sendMessage(string $chatId, string $message): void
    {
        $this->api('sendMessage', ['chat_id' => $chatId, 'text' => $message, 'disable_web_page_preview' => true]);
    }

    private function api(string $method, array $payload = []): array
    {
        $token = (string) config('telegram.bot_token');
        if ($token === '') {
            throw new \RuntimeException('Telegram bot token is not configured.');
        }
        $response = Http::timeout((int) config('telegram.request_timeout', 8))
            ->asJson()->post("https://api.telegram.org/bot{$token}/{$method}", $payload);
        if (! $response->successful() || ! $response->json('ok')) {
            throw new \RuntimeException('Telegram API request failed: '.substr((string) $response->body(), 0, 300));
        }

        return (array) $response->json();
    }

    private function linkKey(string $token): string
    {
        return 'admin-telegram:link:'.hash('sha256', $token);
    }
}
