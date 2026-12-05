<?php

use App\Domain\Billing\Models\Setting;
use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\SmsLog;
use App\Domain\Staff\Models\Staff;
use App\Services\Sms\ShsmsClient;
use App\Services\Sms\SmsManager;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionsAndRolesSeeder::class);
    $this->seed(CoreCatalogSeeder::class);
    $this->seed(DemoClinicSeeder::class);
});

it('normalizes Iranian mobile numbers and rejects masked or invalid inputs', function () {
    expect(ShsmsClient::normalizeMobile('۰۹۱۲-۱۱۱-۲۲۳۳'))->toBe('09121112233')
        ->and(ShsmsClient::normalizeMobile('+98 912 111 2233'))->toBe('09121112233')
        ->and(ShsmsClient::normalizeMobile('00989121112233'))->toBe('09121112233')
        ->and(ShsmsClient::normalizeMobile('9121112233'))->toBe('09121112233')
        ->and(ShsmsClient::normalizeMobile('٠٩١٢١١١٢٢٣٣'))->toBe('09121112233')
        ->and(ShsmsClient::normalizeMobile('0912***2233'))->toBeNull()
        ->and(ShsmsClient::normalizeMobile('12345'))->toBeNull();
});

it('strips invisible Bidi isolate characters and calculates UCS-2 vs ASCII segments accurately', function () {
    $dirty = "\u{2066}%param1%\u{2069} عزیز خوش آمدید";
    expect(ShsmsClient::stripBidiIsolates($dirty))->toBe('%param1% عزیز خوش آمدید')
        ->and(ShsmsClient::estimateSegments('کد تایید: 1234'))->toBe(1)
        ->and(ShsmsClient::estimateSegments(str_repeat('ا', 71)))->toBe(2)
        ->and(ShsmsClient::estimateSegments(str_repeat('a', 160)))->toBe(1)
        ->and(ShsmsClient::estimateSegments(str_repeat('a', 161)))->toBe(2);
});

it('sends SHSMS strictly via HTTP GET with Bearer token, positional param[], empty-string preservation, and no sender param', function () {
    Setting::setValue('sms.provider', 'shsms');
    Setting::setValue('sms.endpoint', 'https://shsms.ir/api/v1/sendms');
    Setting::setValue('sms.api_key', 'shsms-live-token-xyz', true);
    Setting::setValue('sms.sandbox', false);
    Setting::setValue('sms.unit_cost_toman', 150);

    Http::fake([
        'https://shsms.ir/api/v1/sendms*' => Http::response([
            'status' => 'ok',
            'message_id' => 'shsms-msg-7788',
        ], 200),
    ]);

    SmsLog::query()->delete();
    $sara = Client::where('mobile', '09121112233')->firstOrFail();

    $log = app(SmsManager::class)->sendTemplate(
        mobile: '۰۹۱۲۱۱۱۲۲۳۳',
        templateName: 'program-activated',
        variables: ['name' => 'سارا', 'days' => '60'],
        clientId: $sara->id,
        bypassRestrictions: true,
    );

    expect($log->status)->toBe('sent')
        ->and($log->provider)->toBe('shsms')
        ->and($log->mobile)->toBe('09121112233')
        ->and($log->provider_id)->toBe('shsms-msg-7788')
        ->and($log->http_status)->toBe(200)
        ->and($log->is_sandbox)->toBeFalse()
        ->and($log->segments)->toBe(1)
        ->and($log->cost_toman)->toBe(150);

    // Also test empty positional param preservation directly on ShsmsClient
    $client = new ShsmsClient('shsms-live-token-xyz', 'https://shsms.ir/api/v1/sendms', false);
    $client->sendPattern('+989122223344', 'multi-param-tpl', ['سارا', '', '60']);

    Http::assertSentCount(2);

    Http::assertSent(function (HttpRequest $req) {
        $parsed = [];
        parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $parsed);

        return $req->method() === 'GET'
            && str_starts_with($req->url(), 'https://shsms.ir/api/v1/sendms')
            && $req->hasHeader('Authorization', 'Bearer shsms-live-token-xyz')
            && $req->hasHeader('Accept', 'application/json')
            && ! array_key_exists('sender', $parsed)
            && ($parsed['receptor'] ?? null) === '09121112233'
            && ($parsed['template'] ?? null) === 'program-activated'
            && ($parsed['param'] ?? null) === ['سارا', '60'];
    });

    Http::assertSent(function (HttpRequest $req) {
        $parsed = [];
        parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $parsed);

        return ($parsed['receptor'] ?? null) === '09122223344'
            && ($parsed['param'] ?? null) === ['سارا', '', '60'];
    });

    // Verify /panel/v1/usage/sms reports accurate per-client and total usage
    $owner = Staff::where('username', 'm.heidari')->firstOrFail();
    $res = $this->actingAs($owner, 'staff')
        ->getJson('/panel/v1/usage/sms')
        ->assertOk();

    expect($res->json('sms.totals.total_sent'))->toBe(1)
        ->and($res->json('sms.totals.total_segments'))->toBe(1)
        ->and($res->json('sms.totals.total_cost_toman'))->toBe(150)
        ->and($res->json('sms.by_client.0.client_id'))->toBe($sara->id)
        ->and($res->json('sms.by_client.0.sent_count'))->toBe(1);
});

it('honors SHSMS sandbox mode without network calls and records failures on HTTP error or invalid mobile', function () {
    Setting::setValue('sms.provider', 'shsms');
    Setting::setValue('sms.sandbox', true);
    Http::fake();

    $sara = Client::where('mobile', '09121112233')->firstOrFail();
    $sandboxLog = app(SmsManager::class)->sendText($sara->mobile, 'یادآوری آزمایشی', $sara->id, true);

    expect($sandboxLog->status)->toBe('sent')
        ->and($sandboxLog->is_sandbox)->toBeTrue()
        ->and($sandboxLog->template_name)->toBe('generic-text')
        ->and($sandboxLog->request_payload['param'] ?? null)->toBe(['یادآوری آزمایشی']);

    // Invalid masked mobile never hits network
    $otpKey = app(SmsManager::class)->otpTemplateName();
    $badLog = app(SmsManager::class)->sendTemplate('0912***9999', $otpKey, ['code' => '1234'], null, true);
    expect($badLog->status)->toBe('failed')
        ->and($badLog->error)->toBe('invalid_mobile_number');

    Http::assertNothingSent();
});

it('catches and logs SHSMS HTTP 500 errors cleanly with zero cost', function () {
    Setting::setValue('sms.provider', 'shsms');
    Setting::setValue('sms.sandbox', false);
    Setting::setValue('sms.api_key', 'shsms-live-token-xyz', true);
    Http::fake(['https://shsms.ir/api/v1/sendms*' => Http::response(['error' => 'template_not_approved'], 500)]);

    $sara = Client::where('mobile', '09121112233')->firstOrFail();
    $errLog = app(SmsManager::class)->sendTemplate($sara->mobile, 'unapproved-tpl', ['code' => '1234'], $sara->id, true);
    expect($errLog->status)->toBe('failed')
        ->and($errLog->http_status)->toBe(500)
        ->and($errLog->cost_toman)->toBe(0)
        ->and($errLog->error)->toContain('shsms_http_500');
});
