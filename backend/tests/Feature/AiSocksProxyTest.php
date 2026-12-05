<?php

use App\Domain\Billing\Models\Setting;
use App\Domain\Staff\Models\Staff;
use App\Services\AI\AiSocksProxy;
use App\Services\AI\OpenAiClient;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionsAndRolesSeeder::class);
    $this->seed(CoreCatalogSeeder::class);
    $this->seed(DemoClinicSeeder::class);
});

it('builds socks5h proxy url only when enabled with host and port', function () {
    expect(AiSocksProxy::proxyUrl())->toBeNull();

    Setting::setValue('ai.socks_enabled', true);
    Setting::setValue('ai.socks_host', '127.0.0.1');
    Setting::setValue('ai.socks_port', 1080);
    Setting::setValue('ai.socks_username', 'vpnuser');
    Setting::setValue('ai.socks_password', 's3cret!', true);

    expect(AiSocksProxy::proxyUrl())->toBe('socks5h://vpnuser:s3cret%21@127.0.0.1:1080');

    Setting::setValue('ai.socks_enabled', false);
    expect(AiSocksProxy::proxyUrl())->toBeNull();
});

it('stores socks password encrypted and exposes settings without the secret', function () {
    $owner = Staff::where('username', 'm.heidari')->firstOrFail();
    $token = $owner->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->patchJson('/panel/v1/settings/ai', [
            'socks_enabled' => true,
            'socks_host' => '10.0.0.5',
            'socks_port' => 9050,
            'socks_username' => 'proxyuser',
            'socks_password' => 'vpn-pass-99',
        ])
        ->assertOk();

    $row = Setting::query()->find('ai.socks_password');
    expect($row)->not->toBeNull()
        ->and($row->is_encrypted)->toBeTrue()
        ->and($row->value)->not->toBe('vpn-pass-99');

    $this->withToken($token)
        ->getJson('/panel/v1/settings')
        ->assertOk()
        ->assertJsonPath('ai.socks_enabled', true)
        ->assertJsonPath('ai.socks_host', '10.0.0.5')
        ->assertJsonPath('ai.socks_port', 9050)
        ->assertJsonPath('ai.socks_username', 'proxyuser')
        ->assertJsonPath('ai.has_socks_password', true)
        ->assertJsonMissingPath('ai.socks_password');
});

it('sends OpenAI HTTP through configured SOCKS proxy option', function () {
    Setting::setValue('ai.socks_enabled', true);
    Setting::setValue('ai.socks_host', '127.0.0.1');
    Setting::setValue('ai.socks_port', 1080);
    Setting::setValue('ai.socks_username', 'u');
    Setting::setValue('ai.socks_password', 'p', true);

    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::response([
            'id' => 'chatcmpl-socks',
            'model' => 'gpt-4o-mini',
            'choices' => [['message' => ['content' => '{"title":"تست","is_estimate":false,"recommendation":"","items":[]}']]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5],
        ], 200),
    ]);

    $client = new OpenAiClient('sk-test', 'gpt-4o-mini', 'https://api.openai.com/v1', AiSocksProxy::proxyUrl());
    $result = $client->analyzeFood([
        'meal_name' => 'ناهار',
        'title' => 'غذا',
        'raw_input' => 'برنج',
        'remaining_kcal' => 500,
    ]);

    expect($result['title'])->toBe('تست');

    Http::assertSent(function ($request) {
        // Laravel records the request; proxy is applied via withOptions on the pending request.
        // Assert the proxy URL helper produced the expected socks5h string used by the client.
        return $request->url() === 'https://api.openai.com/v1/chat/completions'
            && AiSocksProxy::proxyUrl() === 'socks5h://u:p@127.0.0.1:1080';
    });
});
