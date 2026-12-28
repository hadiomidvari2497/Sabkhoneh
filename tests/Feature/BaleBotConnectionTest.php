<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BaleBotConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'bale.bot_token' => 'test-bale-token',
            'bale.bot_username' => 'sabkhoneh_bot',
            'bale.webhook_secret' => str_repeat('s', 40),
        ]);
    }

    public function test_user_can_connect_bale_account_through_a_single_use_start_link(): void
    {
        $user = User::create(['mobile' => '09123456789', 'status' => 'active']);
        $service = app(BaleBotService::class);
        $link = $service->createLink($user);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        $reply = $service->processUpdate([
            'update_id' => 100,
            'message' => ['text' => '/start '.$query['start'], 'chat' => ['id' => 123456789, 'type' => 'private']],
        ]);

        $this->assertSame('123456789', $reply['chat_id']);
        $this->assertStringContainsString('با موفقیت', $reply['text']);
        $this->assertSame('123456789', $user->fresh()->baleConnection->chat_id);
        $this->assertNull($service->processUpdate([
            'update_id' => 100,
            'message' => ['text' => '/start '.$query['start'], 'chat' => ['id' => 123456789, 'type' => 'private']],
        ]));
    }

    public function test_a_bale_chat_cannot_be_linked_to_two_accounts(): void
    {
        $first = User::create(['mobile' => '09123456781', 'status' => 'active']);
        $second = User::create(['mobile' => '09123456782', 'status' => 'active']);
        $service = app(BaleBotService::class);

        $firstLink = $service->createLink($first);
        parse_str((string) parse_url($firstLink, PHP_URL_QUERY), $firstQuery);
        $service->processUpdate(['update_id' => 201, 'message' => ['text' => '/start '.$firstQuery['start'], 'chat' => ['id' => 998877, 'type' => 'private']]]);

        $secondLink = $service->createLink($second);
        parse_str((string) parse_url($secondLink, PHP_URL_QUERY), $secondQuery);
        $reply = $service->processUpdate(['update_id' => 202, 'message' => ['text' => '/start '.$secondQuery['start'], 'chat' => ['id' => 998877, 'type' => 'private']]]);

        $this->assertStringContainsString('قبلاً', $reply['text']);
        $this->assertNull($second->fresh()->baleConnection);
    }

    public function test_admin_account_uses_the_same_secure_connection_flow(): void
    {
        $admin = AdminUser::create(['username' => 'bale-admin', 'password' => 'secret-pass-1', 'status' => 'active']);
        $service = app(BaleBotService::class);
        $link = $service->createLink($admin);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        $service->processUpdate(['update_id' => 301, 'message' => ['text' => '/start '.$query['start'], 'chat' => ['id' => 112233, 'type' => 'private']]]);

        $this->assertSame('112233', $admin->fresh()->baleConnection->chat_id);
    }

    public function test_webhook_checks_its_secret_and_replies_only_once(): void
    {
        Http::fake(['https://tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200)]);
        $user = User::create(['mobile' => '09123456780', 'status' => 'active']);
        $link = app(BaleBotService::class)->createLink($user);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $payload = ['update_id' => 501, 'message' => ['text' => '/start '.$query['start'], 'chat' => ['id' => 445566, 'type' => 'private']]];

        $this->postJson('/api/webhooks/bale/'.str_repeat('x', 40), $payload)->assertNotFound();
        $url = route('api.bale.webhook', ['secret' => str_repeat('s', 40)]);
        $this->postJson($url, $payload)->assertOk()->assertJson(['ok' => true]);
        $this->postJson($url, $payload)->assertOk()->assertJson(['ok' => true]);

        Http::assertSentCount(1);
        $this->assertSame('445566', $user->fresh()->baleConnection->chat_id);
    }
}
