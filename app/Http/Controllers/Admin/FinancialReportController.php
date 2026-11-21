<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\JalaliDate;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class FinancialReportController extends Controller
{
    private const SOURCES = [
        'subscription_payments' => ['label' => 'اشتراک ساختمان‌ها', 'table' => 'subscription_payments'],
        'property_listing_package_orders' => ['label' => 'خرید اعتبار آگهی', 'table' => 'property_listing_package_orders'],
        'property_listing_subscription_orders' => ['label' => 'اشتراک ویژه بازار املاک', 'table' => 'property_listing_subscription_orders'],
    ];

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $sources = $this->availableSources();
        $summary = ['revenue' => 0, 'paid_count' => 0, 'pending_count' => 0, 'failed_count' => 0, 'pending_amount' => 0];
        $breakdown = [];
        $buckets = [];

        foreach ($sources as $key => $source) {
            if ($filters['source'] !== 'all' && $filters['source'] !== $key) continue;
            $table = $source['table'];
            $paid = $this->query($table, $filters, 'paid');
            $created = $this->query($table, [...$filters, 'status' => 'all'], null);
            $amount = (int) (clone $paid)->sum('amount');
            $paidCount = (int) (clone $paid)->count();
            $pending = (clone $created)->where('status', 'pending');
            $failed = (clone $created)->where('status', 'failed');
            $pendingCount = (int) (clone $pending)->count();
            $failedCount = (int) (clone $failed)->count();
            $pendingAmount = (int) (clone $pending)->sum('amount');

            $breakdown[] = [
                'key' => $key, 'label' => $source['label'], 'revenue' => $amount,
                'paid_count' => $paidCount, 'pending_count' => $pendingCount,
                'failed_count' => $failedCount, 'pending_amount' => $pendingAmount,
            ];
            $summary['revenue'] += $amount;
            $summary['paid_count'] += $paidCount;
            $summary['pending_count'] += $pendingCount;
            $summary['failed_count'] += $failedCount;
            $summary['pending_amount'] += $pendingAmount;

            $dateColumn = 'paid_at';
            $dateExpr = $filters['group'] === 'yearly'
                ? "DATE_FORMAT({$dateColumn}, '%Y')"
                : "DATE_FORMAT({$dateColumn}, '%Y-%m')";
            $grouped = (clone $paid)->whereNotNull($dateColumn)
                ->selectRaw("{$dateExpr} as period_key, SUM(amount) as revenue, COUNT(*) as transactions")
                ->groupBy('period_key')->get();
            foreach ($grouped as $item) {
                $buckets[$item->period_key] ??= ['period_key' => $item->period_key, 'revenue' => 0, 'transactions' => 0];
                $buckets[$item->period_key]['revenue'] += (int) $item->revenue;
                $buckets[$item->period_key]['transactions'] += (int) $item->transactions;
            }
        }

        ksort($buckets);
        $buckets = array_values(array_map(function (array $bucket) use ($filters) {
            $date = $filters['group'] === 'yearly'
                ? \Illuminate\Support\Carbon::parse($bucket['period_key'].'-01-01')
                : \Illuminate\Support\Carbon::parse($bucket['period_key'].'-01');
            $bucket['label'] = \Morilog\Jalali\Jalalian::fromCarbon($date)->format($filters['group'] === 'yearly' ? 'Y' : 'Y/m');
            return $bucket;
        }, $buckets));
        $payments = $this->recentPayments($sources, $filters);

        return view('admin.financial-reports.index', compact('filters', 'summary', 'breakdown', 'buckets', 'payments'));
    }


    public function cleanup(Request $request)
    {
        $request->validate([
            'confirm_cleanup' => ['required', 'accepted'],
        ], [
            'confirm_cleanup.accepted' => 'برای پاک‌سازی باید تأیید نهایی را فعال کنید.',
        ]);

        $deleted = DB::transaction(function () {
            $counts = [];

            // Keep the credit ledger and users' current balances intact.
            // Detach historical credit ledger rows from purchase orders so the
            // order records can be removed without deleting the ledger itself.
            if (Schema::hasTable('property_listing_credit_transactions')
                && Schema::hasColumn('property_listing_credit_transactions', 'package_order_id')) {
                DB::table('property_listing_credit_transactions')
                    ->whereNotNull('package_order_id')
                    ->update(['package_order_id' => null]);
            }

            foreach (self::SOURCES as $key => $source) {
                $table = $source['table'];
                if (! Schema::hasTable($table)) {
                    $counts[$key] = 0;
                    continue;
                }

                $counts[$key] = DB::table($table)->count();
                DB::table($table)->delete();
            }

            return $counts;
        });

        $total = array_sum($deleted);
        return redirect()->route('admin.financial-reports.index')
            ->with('success', 'پاک‌سازی گزارش‌های مالی انجام شد. '.$total.' رکورد مالی حذف شد؛ اعتبار کاربران، سوابق دفتر اعتبار و اشتراک‌های فعال حفظ شدند.');
    }

    public function export(Request $request)
    {
        $filters = $this->filters($request);
        $sources = $this->availableSources();
        $filename = 'sabkhoneh-financial-report-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($filters, $sources) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['منبع درآمد', 'شناسه', 'تاریخ ثبت', 'تاریخ پرداخت', 'مبلغ (تومان)', 'درگاه', 'وضعیت', 'شماره پیگیری']);
            foreach ($sources as $source) {
                $query = $this->query($source['table'], $filters, null)->orderByDesc('id')->limit(50000);
                foreach ($query->lazyById(500) as $row) {
                    $values = [
                        $source['label'], (string) $row->id,
                        $row->created_at ?? '', $row->paid_at ?? '',
                        (string) $row->amount, $row->gateway ?? '',
                        $this->statusLabel((string) ($row->status ?? '')),
                        $row->ref_id ?? '',
                    ];
                    fputcsv($out, array_map([self::class, 'csvSafe'], $values));
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function csvSafe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    private function availableSources(): array
    {
        return array_filter(self::SOURCES, fn (array $source) =>
            Schema::hasTable($source['table'])
            && Schema::hasColumn($source['table'], 'amount')
            && Schema::hasColumn($source['table'], 'status')
            && Schema::hasColumn($source['table'], 'paid_at')
            && Schema::hasColumn($source['table'], 'created_at')
        );
    }

    private function filters(Request $request): array
    {
        $request->validate([
            'from' => ['nullable', 'string', 'max:20'],
            'to' => ['nullable', 'string', 'max:20'],
            'group' => ['nullable', 'in:monthly,yearly'],
            'source' => ['nullable', 'in:all,subscription_payments,property_listing_package_orders,property_listing_subscription_orders'],
            'status' => ['nullable', 'in:all,paid,pending,failed'],
        ]);

        $from = JalaliDate::parse($request->query('from'));
        $to = JalaliDate::parse($request->query('to'));
        if ($request->filled('from') && ! $from) {
            throw ValidationException::withMessages(['from' => 'تاریخ شروع شمسی معتبر نیست.']);
        }
        if ($request->filled('to') && ! $to) {
            throw ValidationException::withMessages(['to' => 'تاریخ پایان شمسی معتبر نیست.']);
        }
        if ($from && $to && $from->gt($to)) {
            throw ValidationException::withMessages(['to' => 'تاریخ پایان نباید قبل از تاریخ شروع باشد.']);
        }

        return [
            'from' => $from?->copy()->startOfDay(),
            'to' => $to?->copy()->endOfDay(),
            'from_input' => (string) $request->query('from', ''),
            'to_input' => (string) $request->query('to', ''),
            'group' => (string) $request->query('group', 'monthly'),
            'source' => (string) $request->query('source', 'all'),
            'status' => (string) $request->query('status', 'all'),
        ];
    }

    private function query(string $table, array $filters, ?string $forceStatus): Builder
    {
        return DB::table($table)
            ->when($filters['from'], fn (Builder $q) => $q->where('created_at', '>=', $filters['from']))
            ->when($filters['to'], fn (Builder $q) => $q->where('created_at', '<=', $filters['to']))
            ->when($forceStatus !== null, fn (Builder $q) => $q->where('status', $forceStatus))
            ->when($forceStatus === null && $filters['status'] !== 'all', fn (Builder $q) => $q->where('status', $filters['status']));
    }

    private function recentPayments(array $sources, array $filters): array
    {
        $rows = [];
        foreach ($sources as $key => $source) {
            if ($filters['source'] !== 'all' && $filters['source'] !== $key) continue;
            foreach ($this->query($source['table'], $filters, null)->orderByDesc('id')->limit(20)->get() as $row) {
                $rows[] = [
                    'source' => $source['label'], 'id' => $row->id,
                    'created_at' => $row->created_at, 'paid_at' => $row->paid_at,
                    'amount' => (int) $row->amount, 'gateway' => $row->gateway ?? '—',
                    'status' => $this->statusLabel((string) $row->status), 'ref_id' => $row->ref_id ?? '—',
                    'sort' => (string) ($row->paid_at ?? $row->created_at ?? ''),
                ];
            }
        }
        usort($rows, fn ($a, $b) => strcmp($b['sort'], $a['sort']));
        return array_slice($rows, 0, 50);
    }

    private function statusLabel(string $status): string
    {
        return ['paid' => 'موفق', 'pending' => 'در انتظار', 'failed' => 'ناموفق'][$status] ?? ($status ?: 'نامشخص');
    }
}
