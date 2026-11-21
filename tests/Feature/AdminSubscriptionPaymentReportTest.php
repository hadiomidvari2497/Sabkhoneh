<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SiteSetting;
use App\Models\SubscriptionPlan;
use App\Support\JalaliDate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSubscriptionPaymentReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_payment_metrics_and_subscription_history(): void
    {
        $admin = AdminUser::create([
            'username' => 'payment-report-admin',
            'password' => 'secret-pass-1',
            'status' => 'active',
            'is_super' => true,
        ]);

        $user = User::create([
            'first_name' => 'آزمایش',
            'last_name' => 'کاربر',
            'mobile' => '09120000001',
            'status' => 'active',
        ]);
        $plan = SubscriptionPlan::create([
            'name' => 'پلن آزمایشی',
            'units_limit' => 20,
            'duration_months' => 12,
            'price' => 250000,
            'is_active' => true,
        ]);
        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'units_limit' => $plan->units_limit,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addMonths(12),
            'status' => 'active',
        ]);
        SubscriptionPayment::create([
            'subscription_id' => $subscription->id,
            'user_id' => $user->id,
            'amount' => 250000,
            'gateway' => 'zarinpal',
            'ref_id' => 'REF-REPORT-123',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.subscription-payments.index'))
            ->assertOk()
            ->assertSee('گزارش پرداخت و تاریخچه اشتراک‌ها')
            ->assertSee('۲۵۰٬۰۰۰ تومان')
            ->assertSee('REF-REPORT-123')
            ->assertSee('پلن آزمایشی')
            ->assertSee('تاریخچه فعال‌سازی پلن‌ها');
    }

    public function test_payment_report_can_filter_by_status_and_export_csv(): void
    {
        $admin = AdminUser::create([
            'username' => 'payment-report-export-admin',
            'password' => 'secret-pass-1',
            'status' => 'active',
            'is_super' => true,
        ]);
        $user = User::create(['first_name' => 'گزارش', 'last_name' => 'تست', 'mobile' => '09120000002', 'status' => 'active']);
        $plan = SubscriptionPlan::create(['name' => 'پلن CSV', 'units_limit' => 5, 'duration_months' => 1, 'price' => 10000, 'is_active' => true]);
        $subscription = Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'units_limit' => 5, 'starts_at' => now(), 'expires_at' => now()->addMonth(), 'status' => 'active']);
        SubscriptionPayment::create(['subscription_id' => $subscription->id, 'user_id' => $user->id, 'amount' => 10000, 'gateway' => 'zarinpal', 'ref_id' => 'REF-CSV-456', 'status' => 'paid', 'paid_at' => now()]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.subscription-payments.index', ['status' => 'failed']))
            ->assertOk()
            ->assertSee('برای این بازه تراکنشی ثبت نشده است.');

        $this->get(route('admin.subscription-payments.export'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }
    public function test_financial_report_starts_at_reset_date_but_keeps_older_history_accessible(): void
    {
        $admin = AdminUser::create([
            'username' => 'payment-report-reset-admin',
            'password' => 'secret-pass-1',
            'status' => 'active',
            'is_super' => true,
        ]);
        $user = User::create(['first_name' => 'قدیمی', 'last_name' => 'تست', 'mobile' => '09120000003', 'status' => 'active']);
        $plan = SubscriptionPlan::create(['name' => 'پلن سابقه', 'units_limit' => 3, 'duration_months' => 1, 'price' => 50000, 'is_active' => true]);
        $subscription = Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'units_limit' => 3, 'starts_at' => now()->subDays(5), 'expires_at' => now()->addMonth(), 'status' => 'active']);
        $oldPayment = SubscriptionPayment::create([
            'subscription_id' => $subscription->id,
            'user_id' => $user->id,
            'amount' => 50000,
            'gateway' => 'zarinpal',
            'ref_id' => 'REF-BEFORE-RESET',
            'status' => 'paid',
            'paid_at' => now()->subDays(3),
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        SiteSetting::set('financial.statistics_since', now()->subDay()->toIso8601String());

        $this->actingAs($admin, 'admin')
            ->get(route('admin.subscription-payments.index'))
            ->assertOk()
            ->assertDontSee('REF-BEFORE-RESET')
            ->assertSee('پلن سابقه');

        $this->get(route('admin.subscription-payments.index', ['from' => JalaliDate::format(now()->subDays(4))]))
            ->assertOk()
            ->assertSee('REF-BEFORE-RESET');

        $this->assertDatabaseHas('subscription_payments', ['id' => $oldPayment->id, 'ref_id' => 'REF-BEFORE-RESET']);
    }

}
