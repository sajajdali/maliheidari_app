<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Programs\Models\DietTemplate;
use App\Domain\Programs\Models\Package;
use App\Domain\Staff\Models\Staff;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([
        PermissionsAndRolesSeeder::class,
        CoreCatalogSeeder::class,
        DemoClinicSeeder::class,
    ]);
});

it('completes full clinical workflow: create client -> InBody -> activate program -> log & delete food -> chat lock', function () {
    Storage::fake('local');

    $owner = Staff::where('username', 'm.heidari')->firstOrFail();
    $staffToken = $owner->createToken('panel')->plainTextToken;

    // 1. Create a new client
    $createRes = $this->withToken($staffToken)->postJson('/panel/v1/clients', [
        'first_name' => 'زهرا',
        'last_name' => 'کریمی',
        'mobile' => '09126667788',
        'gender' => 'female',
        'height_cm' => 164,
        'city' => 'تهران',
    ])->assertStatus(201);

    $clientId = $createRes->json('client.id');
    expect($createRes->json('client.status'))->toBe('no_program');

    // 2. Upload InBody image (sync queue runs ExtractInBodyJob immediately)
    $scanRes = $this->withToken($staffToken)->post('/panel/v1/clients/'.$clientId.'/inbody', [
        'image' => UploadedFile::fake()->image('inbody.jpg', 800, 1000),
    ])->assertStatus(201);

    $scanId = $scanRes->json('scan.id');
    expect($scanRes->json('scan.status'))->toBeIn(['extracted', 'needs_review']);

    // Confirm InBody with an edited weight
    $this->withToken($staffToken)->postJson("/panel/v1/inbody/{$scanId}/confirm", [
        'weight_kg' => 76.5,
        'smm_kg' => 24.5,
        'bfm_kg' => 27.5,
        'pbf' => 35.9,
        'bmi' => 28.4,
        'ffm_kg' => 49.0,
        'bmr_kcal' => 1420,
        'recommended_kcal' => 2100,
        'visceral_level' => 9,
        'inbody_score' => 68,
    ])->assertOk()->assertJsonPath('scan.status', 'confirmed');

    // 3. Get nutrition suggestion and test below-BMR guard
    $template = DietTemplate::firstOrFail();
    $package = Package::firstOrFail();

    $this->withToken($staffToken)->postJson("/panel/v1/clients/{$clientId}/programs/suggest", [
        'goal' => 'lose',
        'pace' => 'medium',
        'diet_template_id' => $template->id,
    ])->assertOk()
        ->assertJsonStructure(['suggestion' => ['daily_kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g']]);

    // Below BMR without confirmation -> 422
    $this->withToken($staffToken)->postJson("/panel/v1/clients/{$clientId}/programs/activate", [
        'diet_template_id' => $template->id,
        'package_id' => $package->id,
        'goal' => 'lose',
        'pace' => 'fast',
        'daily_kcal' => 1100, // below BMR 1420
        'carbs_g' => 110,
        'protein_g' => 80,
        'fat_g' => 35,
        'fiber_g' => 18,
    ])->assertStatus(422)
        ->assertJsonPath('code', 'below_bmr_confirmation_required');

    // Activate valid program
    $this->withToken($staffToken)->postJson("/panel/v1/clients/{$clientId}/programs/activate", [
        'diet_template_id' => $template->id,
        'package_id' => $package->id,
        'goal' => 'lose',
        'pace' => 'medium',
        'daily_kcal' => 1450,
        'carbs_g' => 155,
        'protein_g' => 85,
        'fat_g' => 45,
        'fiber_g' => 20,
    ])->assertStatus(201);

    $client = Client::findOrFail($clientId);
    expect($client->status)->toBe('active');
    $firstMeal = $client->activeProgram()->firstOrFail()->meals()->firstOrFail();
    $clientToken = $client->createToken('client')->plainTextToken;

    // 4. Client logs food via text -> AI stub analyzes -> confirm -> Home reflects calories
    $logRes = $this->withToken($clientToken)->postJson('/client/v1/food-logs', [
        'program_meal_id' => $firstMeal->id,
        'raw_input' => '۲ تخم‌مرغ آب‌پز با ۱ کف دست نان سنگک',
    ])->assertStatus(201);

    $logId = $logRes->json('log.id');
    expect($logRes->json('log.total_kcal'))->toBeGreaterThan(0);

    $this->withToken($clientToken)->postJson("/client/v1/food-logs/{$logId}/confirm", [
        'items' => [
            [
                'name' => 'تخم‌مرغ آب‌پز',
                'amount' => 2,
                'unit' => 'عدد',
                'grams' => 100,
                'kcal' => 155,
                'carbs_g' => 1,
                'protein_g' => 13,
                'fat_g' => 11,
                'fiber_g' => 0,
            ],
            [
                'name' => 'نان سنگک',
                'amount' => 1,
                'unit' => 'کف دست',
                'grams' => 50,
                'kcal' => 130,
                'carbs_g' => 27,
                'protein_g' => 4,
                'fat_g' => 1,
                'fiber_g' => 3,
            ],
        ],
    ])->assertOk()->assertJsonPath('log.total_kcal', 285);

    $this->withToken($clientToken)->getJson('/client/v1/home/today')
        ->assertOk()
        ->assertJsonPath('summary.kcal_consumed', 285);

    // Delete food log -> consumed calories revert to 0
    $this->withToken($clientToken)->deleteJson("/client/v1/food-logs/{$logId}")
        ->assertOk();

    $this->withToken($clientToken)->getJson('/client/v1/home/today')
        ->assertOk()
        ->assertJsonPath('summary.kcal_consumed', 0);

    // 5. Chat lock: client sends message when open, then staff closes chat -> client gets 403
    $this->withToken($clientToken)->postJson('/client/v1/chat/messages', [
        'body' => 'سلام خانم حیدری، سوال داشتم',
    ])->assertStatus(201);

    $this->withToken($staffToken)->postJson("/panel/v1/clients/{$clientId}/chat-toggle", [
        'chat_enabled' => false,
    ])->assertOk();

    $this->app['auth']->forgetGuards();

    $this->withToken($clientToken)->postJson('/client/v1/chat/messages', [
        'body' => 'پیام بعد از بسته شدن چت',
    ])->assertStatus(403)
        ->assertJsonPath('code', 'chat_closed');
});
