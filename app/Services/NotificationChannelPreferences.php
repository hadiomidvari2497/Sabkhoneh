<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

class NotificationChannelPreferences
{
    public const CHANNELS = ['sms', 'bale', 'both'];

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

    public function for(Model $account): array
    {
        $saved = (array) ($account->notification_channels ?? []);
        $result = [];
        foreach (self::TEMPLATES as $key => $_label) {
            $value = $saved[$key] ?? 'sms';
            $result[$key] = in_array($value, self::CHANNELS, true) ? $value : 'sms';
        }
        return $result;
    }

    public function save(Model $account, array $preferences): void
    {
        $clean = [];
        foreach (self::TEMPLATES as $key => $_label) {
            $value = $preferences[$key] ?? 'sms';
            $clean[$key] = in_array($value, self::CHANNELS, true) ? $value : 'sms';
        }
        $account->forceFill(['notification_channels' => $clean])->save();
    }

    public function channel(Model $account, string $templateKey): string
    {
        return $this->for($account)[$templateKey] ?? 'sms';
    }

    public function usesBale(Model $account, string $templateKey): bool
    {
        return in_array($this->channel($account, $templateKey), ['bale', 'both'], true);
    }
}
