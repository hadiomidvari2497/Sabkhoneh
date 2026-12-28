<?php

namespace App\Services;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;

class NotificationChannelPreferences
{
    public const CHANNELS = ['sms', 'bale', 'telegram'];

    public const TEMPLATES = [
        'expense_reminder' => 'یادآوری ثبت هزینه',
        'receipt_approved' => 'تأیید فیش پرداخت',
        'receipt_rejected' => 'رد فیش پرداخت',
        'rent_invoice_issued' => 'صدور صورت‌حساب اجاره',
        'invitation' => 'دعوت به ساختمان',
        'task_created' => 'ایجاد تسک',
        'task_assigned' => 'ارجاع تسک',
        'task_status_changed' => 'تغییر وضعیت تسک',
    ];

    public const ADMIN_TEMPLATES = ['admin_alert' => 'اعلان‌های مدیریتی'];

    public function templatesFor(Model $account): array
    {
        return $account instanceof AdminUser ? self::ADMIN_TEMPLATES : self::TEMPLATES;
    }

    /** @return array<string, list<string>> */
    public function for(Model $account): array
    {
        $saved = (array) ($account->notification_channels ?? []);
        $default = $account instanceof AdminUser ? ['telegram'] : ['sms'];
        $allowed = $account instanceof AdminUser ? self::CHANNELS : ['sms', 'bale'];
        $result = [];
        foreach ($this->templatesFor($account) as $key => $_label) {
            $value = $saved[$key] ?? $default;
            // Migrate the scalar values used by earlier versions without losing preferences.
            if (is_string($value)) {
                $value = match ($value) {
                    'both' => ['sms', 'bale'],
                    default => [$value],
                };
            }
            if (! is_array($value)) $value = $default;
            $channels = array_values(array_unique(array_filter($value, fn ($channel) => is_string($channel) && in_array($channel, $allowed, true))));
            $result[$key] = $channels ?: $default;
        }
        return $result;
    }

    public function save(Model $account, array $preferences): void
    {
        $clean = [];
        $allowed = $account instanceof AdminUser ? self::CHANNELS : ['sms', 'bale'];
        $default = $account instanceof AdminUser ? ['telegram'] : ['sms'];
        foreach ($this->templatesFor($account) as $key => $_label) {
            $value = $preferences[$key] ?? $default;
            if (is_string($value)) {
                $value = match ($value) {
                    'both' => ['sms', 'bale'],
                    default => [$value],
                };
            }
            if (! is_array($value)) $value = [];
            $channels = array_values(array_unique(array_filter($value, fn ($channel) => is_string($channel) && in_array($channel, $allowed, true))));
            $clean[$key] = $channels ?: $default;
        }
        $account->forceFill(['notification_channels' => $clean])->save();
    }

    /** @return list<string> */
    public function channels(Model $account, string $templateKey): array
    {
        return $this->for($account)[$templateKey] ?? ($account instanceof AdminUser ? ['telegram'] : ['sms']);
    }

    /** Backward-compatible single-channel accessor for older callers. */
    public function channel(Model $account, string $templateKey): string
    {
        $channels = $this->channels($account, $templateKey);
        if (count($channels) > 1 && in_array('sms', $channels, true) && in_array('bale', $channels, true)) return 'both';
        return $channels[0] ?? ($account instanceof AdminUser ? 'telegram' : 'sms');
    }

    public function usesBale(Model $account, string $templateKey): bool
    {
        return in_array('bale', $this->channels($account, $templateKey), true);
    }
}
