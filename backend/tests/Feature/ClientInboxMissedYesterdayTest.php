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

it('hides missed-yesterday meals when program starts today', function () {
    $tz = config('services.clinic.timezone', 'Asia/Tehran');
    Carbon::setTestNow(Carbon::parse('2026-12-05 12:00:00', $tz));

    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $program = $client->activeProgram()->with('meals')->firstOrFail();
    $token = $client->createToken('client')->plainTextToken;

    $program->update([
        'starts_on' => '2026-12-05',
        'ends_on' => '2026-12-20',
    ]);

    expect($program->meals)->not->toBeEmpty();

    $this->withToken($token)->getJson('/client/v1/inbox')
        ->assertOk()
        ->assertJsonPath('yesterday', '2026-12-04')
        ->assertJsonPath('yesterday_date', '2026-12-04')
        ->assertJsonPath('yesterday_meals', []);

    Carbon::setTestNow();
});

it('includes missed-yesterday meals when yesterday is inside the program window', function () {
    $tz = config('services.clinic.timezone', 'Asia/Tehran');
    Carbon::setTestNow(Carbon::parse('2026-12-06 12:00:00', $tz));

    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $program = $client->activeProgram()->with('meals')->firstOrFail();
    $meal = $program->meals()->firstOrFail();
    $token = $client->createToken('client')->plainTextToken;

    $program->update([
        'starts_on' => '2026-12-05',
        'ends_on' => '2026-12-20',
    ]);

    // One meal logged yesterday; remaining slots should appear as missed.
    FoodLog::create([
        'client_id' => $client->id,
        'program_id' => $program->id,
        'program_meal_id' => $meal->id,
        'day' => '2026-12-05',
        'title' => 'وعدهٔ ثبت‌شده',
        'method' => 'text',
        'raw_input' => 'نان',
        'status' => 'confirmed',
        'total_kcal' => 100,
        'logged_at' => now($tz),
    ]);

    $res = $this->withToken($token)->getJson('/client/v1/inbox')
        ->assertOk()
        ->assertJsonPath('yesterday', '2026-12-05')
        ->assertJsonPath('yesterday_date', '2026-12-05');

    $meals = collect($res->json('yesterday_meals'));
    expect($meals)->not->toBeEmpty()
        ->and($meals->count())->toBe($program->meals->count())
        ->and($meals->firstWhere('id', $meal->id)['logged'])->toBeTrue()
        ->and($meals->where('logged', false)->count())->toBeGreaterThan(0);

    Carbon::setTestNow();
});
