<?php

namespace App\Services;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;

class NotificationChannelPreferences
{
    public const CHANNELS = ['sms', 'bale', 'both', 'telegram'];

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

    public function for(Model $account): array
    {
        $saved = (array) ($account->notification_channels ?? []);
        $default = $account instanceof AdminUser ? 'telegram' : 'sms';
        $result = [];
        foreach ($this->templatesFor($account) as $key => $_label) {
            $value = $saved[$key] ?? $default;
            $allowed = $account instanceof AdminUser ? self::CHANNELS : ['sms', 'bale', 'both'];
            $result[$key] = in_array($value, $allowed, true) ? $value : $default;
        }
        return $result;
    }

    public function save(Model $account, array $preferences): void
    {
        $clean = [];
        $allowed = $account instanceof AdminUser ? self::CHANNELS : ['sms', 'bale', 'both'];
        $default = $account instanceof AdminUser ? 'telegram' : 'sms';
        foreach ($this->templatesFor($account) as $key => $_label) {
            $value = $preferences[$key] ?? $default;
            $clean[$key] = in_array($value, $allowed, true) ? $value : $default;
        }
        $account->forceFill(['notification_channels' => $clean])->save();
    }

    public function channel(Model $account, string $templateKey): string
    {
        return $this->for($account)[$templateKey] ?? ($account instanceof AdminUser ? 'telegram' : 'sms');
    }

    public function usesBale(Model $account, string $templateKey): bool
    {
        return in_array($this->channel($account, $templateKey), ['bale', 'both'], true);
    }
}
