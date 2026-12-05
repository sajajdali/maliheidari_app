<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Logging\Models\FoodLog;
use Carbon\Carbon;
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

it('rejects food log create for days before program start, after end, and future days', function () {
    $tz = config('services.clinic.timezone', 'Asia/Tehran');
    Carbon::setTestNow(Carbon::parse('2026-12-05 12:00:00', $tz));

    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $program = $client->activeProgram()->firstOrFail();
    $meal = $program->meals()->firstOrFail();
    $token = $client->createToken('client')->plainTextToken;

    $program->update([
        'starts_on' => '2026-12-05',
        'ends_on' => '2026-12-20',
    ]);

    // Before start
    $this->withToken($token)->postJson('/client/v1/food-logs', [
        'program_meal_id' => $meal->id,
        'day' => '2026-12-04',
        'raw_input' => 'یک سیب',
    ])->assertStatus(422)
        ->assertJsonPath('code', 'food_log_day_blocked')
        ->assertJsonPath('reason', 'before_start');

    // After end
    $this->withToken($token)->postJson('/client/v1/food-logs', [
        'program_meal_id' => $meal->id,
        'day' => '2026-12-21',
        'raw_input' => 'یک سیب',
    ])->assertStatus(422)
        ->assertJsonPath('code', 'food_log_day_blocked')
        ->assertJsonPath('reason', 'after_end');

    // Future (inside window but after today)
    $this->withToken($token)->postJson('/client/v1/food-logs', [
        'program_meal_id' => $meal->id,
        'day' => '2026-12-07',
        'raw_input' => 'یک سیب',
    ])->assertStatus(422)
        ->assertJsonPath('code', 'food_log_day_blocked')
        ->assertJsonPath('reason', 'future');

    // Today within window is allowed
    $this->withToken($token)->postJson('/client/v1/food-logs', [
        'program_meal_id' => $meal->id,
        'day' => '2026-12-05',
        'raw_input' => 'یک سیب',
        'items' => [[
            'name' => 'سیب',
            'amount' => 1,
            'unit' => 'عدد',
            'kcal' => 80,
            'protein_g' => 0,
            'carbs_g' => 20,
            'fat_g' => 0,
            'fiber_g' => 3,
        ]],
        'auto_confirm' => true,
    ])->assertStatus(201);

    Carbon::setTestNow();
});

it('allows food log create for a past day inside the active program window', function () {
    $tz = config('services.clinic.timezone', 'Asia/Tehran');
    Carbon::setTestNow(Carbon::parse('2026-12-07 12:00:00', $tz));

    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $program = $client->activeProgram()->firstOrFail();
    $meal = $program->meals()->firstOrFail();
    $token = $client->createToken('client')->plainTextToken;

    $program->update([
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-20',
    ]);

    // Past day inside [starts_on..ends_on] must be allowed (backfill).
    $this->withToken($token)->postJson('/client/v1/food-logs', [
        'program_meal_id' => $meal->id,
        'day' => '2026-12-03',
        'raw_input' => 'یک سیب',
        'items' => [[
            'name' => 'سیب',
            'amount' => 1,
            'unit' => 'عدد',
            'kcal' => 80,
            'protein_g' => 0,
            'carbs_g' => 20,
            'fat_g' => 0,
            'fiber_g' => 3,
        ]],
        'auto_confirm' => true,
    ])->assertStatus(201)
        ->assertJsonPath('log.day', '2026-12-03');

    Carbon::setTestNow();
});

it('rejects confirm for food logs outside the active program window', function () {
    $tz = config('services.clinic.timezone', 'Asia/Tehran');
    Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', $tz));

    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $program = $client->activeProgram()->firstOrFail();
    $meal = $program->meals()->firstOrFail();
    $token = $client->createToken('client')->plainTextToken;

    $program->update([
        'starts_on' => '2026-12-08',
        'ends_on' => '2026-12-20',
    ]);

    $log = FoodLog::create([
        'client_id' => $client->id,
        'program_id' => $program->id,
        'program_meal_id' => $meal->id,
        'day' => '2026-12-07',
        'title' => 'وعدهٔ آزمایشی',
        'method' => 'text',
        'raw_input' => 'نان',
        'status' => 'ready',
        'total_kcal' => 100,
        'logged_at' => now(),
    ]);

    $this->withToken($token)->postJson("/client/v1/food-logs/{$log->id}/confirm", [
        'items' => [[
            'name' => 'نان',
            'amount' => 1,
            'unit' => 'برش',
            'kcal' => 100,
            'protein_g' => 3,
            'carbs_g' => 20,
            'fat_g' => 1,
            'fiber_g' => 1,
        ]],
    ])->assertStatus(422)
        ->assertJsonPath('code', 'food_log_day_blocked')
        ->assertJsonPath('reason', 'before_start');

    Carbon::setTestNow();
});

it('exposes can_log flags on home and calendar for out-of-window days', function () {
    $tz = config('services.clinic.timezone', 'Asia/Tehran');
    Carbon::setTestNow(Carbon::parse('2026-12-05 12:00:00', $tz));

    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $program = $client->activeProgram()->firstOrFail();
    $token = $client->createToken('client')->plainTextToken;

    $program->update([
        'starts_on' => '2026-12-05',
        'ends_on' => '2026-12-20',
    ]);

    $this->withToken($token)->getJson('/client/v1/home/today?day=2026-12-04')
        ->assertOk()
        ->assertJsonPath('can_log', false)
        ->assertJsonPath('log_block_reason', 'before_start')
        ->assertJsonPath('today', '2026-12-05');

    $this->withToken($token)->getJson('/client/v1/home/today?day=2026-12-07')
        ->assertOk()
        ->assertJsonPath('can_log', false)
        ->assertJsonPath('log_block_reason', 'future');

    $cal = $this->withToken($token)->getJson('/client/v1/calendar/month?from=2026-12-01&to=2026-12-10')
        ->assertOk()
        ->assertJsonPath('program.starts_on', '2026-12-05')
        ->assertJsonPath('program.ends_on', '2026-12-20');

    $days = collect($cal->json('days'))->keyBy('day');
    expect($days['2026-12-04']['can_log'])->toBeFalse();
    expect($days['2026-12-05']['can_log'])->toBeTrue();
    expect($days['2026-12-07']['can_log'])->toBeFalse();

    Carbon::setTestNow();
});
