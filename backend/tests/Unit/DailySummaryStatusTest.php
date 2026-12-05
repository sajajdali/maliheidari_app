<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Logging\Enums\DayStatus;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Services\DailySummaryService;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed([
        PermissionsAndRolesSeeder::class,
        CoreCatalogSeeder::class,
        DemoClinicSeeder::class,
    ]);
    $this->service = app(DailySummaryService::class);
});

it('computes none, partial, ok, near, and over statuses accurately', function () {
    expect($this->service->computeDayStatus(0, 1500, 0, 5, 85))->toBe(DayStatus::None);
    expect($this->service->computeDayStatus(600, 1500, 2, 5, 85))->toBe(DayStatus::Partial);
    expect($this->service->computeDayStatus(1200, 1500, 5, 5, 85))->toBe(DayStatus::Ok);
    expect($this->service->computeDayStatus(1350, 1500, 4, 5, 85))->toBe(DayStatus::Near);
    expect($this->service->computeDayStatus(1600, 1500, 5, 5, 85))->toBe(DayStatus::Over);
});

it('recalculates daily summary from confirmed food logs and updates status', function () {
    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $program = $client->activeProgram()->firstOrFail();
    $program->update(['daily_kcal' => 1500]);
    $targetDay = Carbon::today()->subDays(5)->toDateString();

    $summary = $this->service->recalculate($client, $program, $targetDay, false);
    expect($summary->status)->toBe('none');

    $meal = $program->meals()->firstOrFail();
    $log = FoodLog::create([
        'client_id' => $client->id,
        'program_id' => $program->id,
        'program_meal_id' => $meal->id,
        'day' => $targetDay,
        'title' => 'صبحانه',
        'method' => 'manual',
        'status' => 'confirmed',
        'total_kcal' => 600,
        'carbs_g' => 70,
        'protein_g' => 30,
        'fat_g' => 20,
        'fiber_g' => 8,
        'logged_at' => now(),
    ]);

    expect($this->service->recalculate($client, $program, $targetDay, false)->status)->toBe('partial');

    $log->update(['total_kcal' => 1350]);
    expect($this->service->recalculate($client, $program, $targetDay, false)->status)->toBe('near');

    $log->update(['total_kcal' => 1700]);
    expect($this->service->recalculate($client, $program, $targetDay, false)->status)->toBe('over');
});
