<?php

namespace App\Console\Commands;

use App\Jobs\SendSmsJob;
use App\Models\SmsBroadcast;
use App\Models\SmsLog;
use App\Models\SmsProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class DispatchScheduledSmsBroadcasts extends Command
{
    protected $signature = 'sms:broadcasts:dispatch';

    protected $description = 'Dispatch due scheduled bulk SMS broadcasts';

    public function handle(): int
    {
        $ids = SmsBroadcast::query()
            ->where('status', 'pending')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->limit(20)
            ->pluck('id');

        foreach ($ids as $id) {
            $this->dispatchBroadcast((int) $id);
        }

        $this->info($ids->count().' scheduled SMS broadcasts checked.');

        return self::SUCCESS;
    }

    private function dispatchBroadcast(int $id): void
    {
        $broadcast = DB::transaction(function () use ($id) {
            $item = SmsBroadcast::query()->lockForUpdate()->find($id);
            if (! $item || $item->status !== 'pending' || $item->scheduled_at->isFuture()) {
                return null;
            }

            $item->update(['status' => 'processing']);

            return $item->fresh();
        });

        if (! $broadcast) {
            return;
        }

        $provider = SmsProvider::current();
        if (! $provider || $provider->last_test_ok !== true) {
            $broadcast->update([
                'status' => 'failed',
                'failed_count' => $broadcast->recipient_count,
                'processed_at' => now(),
                'error' => 'اتصال پیامکی پیش‌فرض در زمان اجرای برنامه آماده ارسال نبود.',
            ]);

            return;
        }

        $sent = 0;
        $queued = 0;
        $failed = 0;

        foreach ($broadcast->recipients ?? [] as $recipient) {
            $mobile = (string) ($recipient['mobile'] ?? '');
            if ($mobile === '') {
                $failed++;
                continue;
            }

            $log = SmsLog::create([
                'user_id' => $recipient['user_id'] ?? null,
                'mobile' => $mobile,
                'template_key' => 'admin_broadcast',
                'body' => $broadcast->message,
                'status' => 'queued',
            ]);

            try {
                SendSmsJob::dispatch($log->id, $mobile, $broadcast->message, 'admin_broadcast');
                $log->refresh();

                match ($log->status) {
                    'sent' => $sent++,
                    'failed' => $failed++,
                    default => $queued++,
                };
            } catch (Throwable $exception) {
                $log->refresh();
                if ($log->status === 'queued') {
                    $log->update([
                        'status' => 'failed',
                        'gateway' => $provider->name,
                        'error' => 'ارسال در صف قرار نگرفت: '.Str::limit($exception->getMessage(), 180, '…'),
                    ]);
                }
                $failed++;
            }
        }

        $broadcast->update([
            'status' => 'completed',
            'sent_count' => $sent,
            'queued_count' => $queued,
            'failed_count' => $failed,
            'processed_at' => now(),
        ]);
    }
}
