<?php

namespace App\Services;

use App\Models\User;
use Throwable;

class BaleNotificationDelivery
{
    public function sendToUser(?int $userId, string $templateKey, string $message): bool
    {
        if (! $userId || $templateKey === 'otp') return false;
        $user = User::query()->with('baleConnection')->find($userId);
        if (! $user?->baleConnection?->chat_id) return false;

        try {
            app(BaleBotService::class)->sendMessage($user->baleConnection->chat_id, $message);
            return true;
        } catch (Throwable $exception) {
            report($exception);
            return false;
        }
    }
}
