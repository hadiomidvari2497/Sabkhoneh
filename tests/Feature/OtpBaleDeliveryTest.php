<?php

namespace Tests\\Feature;

use App\\Models\\BaleConnection;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\Http;
use Tests\\TestCase;

class OtpBaleDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bale.bot_token' => 'test-bale-token',
            'bale.bot_username' => 'sabkhoneh_bot',
        ]);

        Http::fake([
            'https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);
    }

    public function test_user_can_request_login_code_through_linked_bale_account(): void
    {
        $user = User::create(['mobile' => '09123456789', 'status' => 'active']);
        BaleConnection::create([
            'connectable_type' => User::class,
            'connectable_id' => $user->id,
            'chat_id' => '123456789',
            'connected_at' => now(),
        ]);

        $this->post(route('login.otp'), [
            'mobile' => $user->mobile,
            'channel' => 'bale',
        ])->assertRedirect(route('login'));

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/sendMessage')
                && $request['chat_id'] === '123456789'
                && str_contains($request['text'], 'کد ورود شما به صابخونه');
        });

        $this->assertDatabaseHas('login_otps', [
            'mobile' => $user->mobile,
            'purpose' => 'login',
            'used_at' => null,
        ]);
        $this->assertDatabaseMissing('sms_logs', [
            'mobile' => $user->mobile,
            'template_key' => 'otp',
        ]);

        $this->withSession(['otp_mobile' => $user->mobile, 'otp_channel' => 'bale'])
            ->get(route('login'))
            ->assertOk()
            ->assertSee('از طریق')
            ->assertSee('بله');
    }

    public function test_unlinked_user_cannot_request_login_code_through_bale(): void
    {
        $user = User::create(['mobile' => '09123456789', 'status' => 'active']);

        $this->from(route('login'))->post(route('login.otp'), [
            'mobile' => $user->mobile,
            'channel' => 'bale',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('mobile');

        Http::assertNothingSent();
        $this->assertDatabaseMissing('login_otps', ['mobile' => $user->mobile, 'purpose' => 'login']);
        $this->assertDatabaseMissing('sms_logs', ['mobile' => $user->mobile, 'template_key' => 'otp']);
    }
}
