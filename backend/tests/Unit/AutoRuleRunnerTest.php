<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\AutoRule;
use App\Domain\Messaging\Models\AutoRuleRun;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Messaging\Services\AutoRuleRunner;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;

beforeEach(function () {
    $this->seed([
        PermissionsAndRolesSeeder::class,
        CoreCatalogSeeder::class,
        DemoClinicSeeder::class,
    ]);
});

it('triggers matching auto-rules and deduplicates via run_key on repeated evaluations', function () {
    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $program = $client->activeProgram()->firstOrFail();
    $program->update(['ends_on' => today()->addDays(3)]);

    $rule = AutoRule::where('condition_type', 'end_before')->firstOrFail();
    $rule->update([
        'is_active' => true,
        'condition_params' => ['n' => 3],
        'channel_app' => true,
        'channel_sms' => false,
    ]);

    $runner = app(AutoRuleRunner::class);
    $beforeInbox = InboxMessage::where('client_id', $client->id)->count();

    $firstSent = $runner->runRule($rule);
    expect($firstSent)->toBeGreaterThanOrEqual(1);
    expect(AutoRuleRun::where('auto_rule_id', $rule->id)->where('client_id', $client->id)->count())->toBe(1);
    expect(InboxMessage::where('client_id', $client->id)->count())->toBe($beforeInbox + 1);

    // Running again must NOT duplicate because of unique (auto_rule_id, client_id, run_key)
    $secondSent = $runner->runRule($rule);
    expect($secondSent)->toBe(0);
    expect(AutoRuleRun::where('auto_rule_id', $rule->id)->where('client_id', $client->id)->count())->toBe(1);
});
