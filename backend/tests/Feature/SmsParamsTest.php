<?php

use App\Domain\Messaging\Models\SmsTemplate;
use App\Services\Sms\SmsManager;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;

beforeEach(function () {
    $this->seed([PermissionsAndRolesSeeder::class, CoreCatalogSeeder::class]);
});

it('fills params when params_map is a plain list saved from the panel', function () {
    SmsTemplate::where('provider_name', 'we-miss-you')->update(['params_map' => json_encode(['name', 'days'])]);
    SmsTemplate::where('provider_name', 'renew-reminder')->update(['params_map' => json_encode(['fullname', 'days'])]);
    $sms = app(SmsManager::class);

    $a = $sms->sendTemplate('09120000000', 'we-miss-you', ['name' => 'سارا', 'days' => '2'], null, true);
    expect($a->params)->toBe(['سارا', '2']);

    // only first name known → used for "fullname"
    $b = $sms->sendTemplate('09120000000', 'renew-reminder', ['name' => 'سارا', 'days' => '3'], null, true);
    expect($b->params)->toBe(['سارا', '3']);
});

it('does not send an SMS with blank placeholders', function () {
    $log = app(SmsManager::class)->sendTemplate('09120000000', 'we-miss-you', ['name' => '', 'days' => '2'], null, true);
    expect($log->status)->toBe('failed')->and($log->error)->toBe('missing_params');
});
