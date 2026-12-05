<?php

use App\Domain\Billing\Models\Setting;
use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\InBodyScan;
use App\Domain\InBody\Services\InBodyExtractorService;
use App\Domain\Logging\Models\AiRequest;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Models\FoodPhoto;
use App\Domain\Logging\Services\FoodAnalyzerService;
use App\Domain\Staff\Models\Staff;
use App\Services\AI\OpenAiPricing;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionsAndRolesSeeder::class);
    $this->seed(CoreCatalogSeeder::class);
    $this->seed(DemoClinicSeeder::class);
});

it('calculates exact OpenAI USD pricing including cached input tokens and dated snapshots', function () {
    // gpt-4o-mini: $0.15/1M input, $0.075/1M cached input, $0.60/1M output
    $mini = OpenAiPricing::calculate('gpt-4o-mini-2024-07-18', 2000, 500, 1000);
    // uncached 1000 * 0.15 / 1M = 0.00015; cached 1000 * 0.075 / 1M = 0.000075 => input 0.000225
    // output 500 * 0.60 / 1M = 0.000300 => total 0.000525
    expect($mini['input_cost_usd'])->toBe('0.00022500')
        ->and($mini['output_cost_usd'])->toBe('0.00030000')
        ->and($mini['cost_usd'])->toBe('0.00052500');

    // gpt-4o: $2.50/1M input, $10.00/1M output
    $fourO = OpenAiPricing::calculate('gpt-4o', 1000, 400, 0);
    // input 0.0025 + output 0.0040 = 0.0065
    expect($fourO['cost_usd'])->toBe('0.00650000');
});

it('connects to OpenAI API for food photo/text and InBody OCR and records exact per-client USD spend', function () {
    Storage::fake('private');
    Storage::disk('private')->put('food-photos/test.jpg', 'fake-jpeg-bytes');
    Storage::disk('private')->put('inbody/test-scan.jpg', 'fake-inbody-bytes');

    Setting::setValue('ai.provider', 'openai');
    Setting::setValue('ai.api_key', 'sk-test-openai-heidari-999', true);
    Setting::setValue('ai.model_food', 'gpt-4o-mini');
    Setting::setValue('ai.model_inbody', 'gpt-4o');

    Http::fake([
        'https://api.openai.com/v1/chat/completions' => Http::sequence()
            ->push([
                'id' => 'chatcmpl-food-1',
                'model' => 'gpt-4o-mini-2024-07-18',
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'title' => 'چلوکباب کوبیده',
                            'is_estimate' => false,
                            'recommendation' => 'پروتئین خوب؛ حجم برنج را کنترل کنید.',
                            'items' => [[
                                'name' => 'کباب کوبیده',
                                'amount' => 1,
                                'unit' => 'سیخ',
                                'grams' => 100,
                                'kcal' => 275,
                                'carbs_g' => 2.5,
                                'protein_g' => 19,
                                'fat_g' => 21,
                                'fiber_g' => 0,
                            ]],
                        ], JSON_UNESCAPED_UNICODE),
                    ],
                ]],
                'usage' => [
                    'prompt_tokens' => 1500,
                    'completion_tokens' => 300,
                    'prompt_tokens_details' => ['cached_tokens' => 500],
                ],
            ], 200)
            ->push([
                'id' => 'chatcmpl-inbody-1',
                'model' => 'gpt-4o-2024-08-06',
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'device_model' => 'InBody 570',
                            'name_on_sheet' => null,
                            'scan_date' => '2026-12-04',
                            'values' => [
                                'weight_kg' => 70.5,
                                'smm_kg' => 25.1,
                                'bfm_kg' => 23.0,
                                'pbf' => 32.6,
                                'bmi' => 25.9,
                                'ffm_kg' => 47.5,
                                'bmr_kcal' => 1396,
                                'recommended_kcal' => 1880,
                            ],
                            'confidence' => ['weight_kg' => 0.99],
                        ], JSON_UNESCAPED_UNICODE),
                    ],
                ]],
                'usage' => [
                    'prompt_tokens' => 2000,
                    'completion_tokens' => 500,
                ],
            ], 200),
    ]);

    // Clear seeded AI rows so totals are 100% deterministic for this assertion
    AiRequest::query()->delete();

    $sara = Client::where('mobile', '09121112233')->firstOrFail();
    $reza = Client::where('mobile', '09122223344')->firstOrFail();
    $saraProgram = $sara->activeProgram()->with('meals')->firstOrFail();

    // 1) Food photo analysis for Sara
    $foodLog = FoodLog::create([
        'client_id' => $sara->id,
        'program_id' => $saraProgram->id,
        'program_meal_id' => $saraProgram->meals->first()->id,
        'day' => now('Asia/Tehran')->toDateString(),
        'title' => 'ناهار کباب',
        'method' => 'photo',
        'status' => 'analyzing',
        'raw_input' => 'یک سیخ کباب کوبیده',
    ]);
    FoodPhoto::create(['food_log_id' => $foodLog->id, 'image_path' => 'food-photos/test.jpg']);

    $analyzed = app(FoodAnalyzerService::class)->analyze($foodLog, 600);
    expect($analyzed->status)->toBe('ready')
        ->and($analyzed->total_kcal)->toBe(275);

    // 2) InBody OCR for Reza
    $scan = InBodyScan::create([
        'client_id' => $reza->id,
        'image_path' => 'inbody/test-scan.jpg',
        'status' => 'pending',
    ]);
    $extracted = app(InBodyExtractorService::class)->extract($scan);
    expect($extracted->status)->toBe('needs_review')
        ->and((float) $extracted->weight_kg)->toBe(70.5);

    // Verify exact HTTP calls to OpenAI (Bearer auth, JSON mode, base64 vision, no PII)
    Http::assertSentCount(2);
    Http::assertSent(function (HttpRequest $req) {
        $body = $req->data();
        $serialized = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $req->url() === 'https://api.openai.com/v1/chat/completions'
            && $req->hasHeader('Authorization', 'Bearer sk-test-openai-heidari-999')
            && ($body['response_format']['type'] ?? null) === 'json_object'
            && str_contains((string) $serialized, 'data:image/jpeg;base64,')
            && ! str_contains((string) $serialized, '09121112233')
            && ! str_contains((string) $serialized, 'سارا');
    });

    // Verify exact USD costs saved per client:
    // Sara (gpt-4o-mini): (1000*0.15 + 500*0.075 + 300*0.60) / 1M = (150 + 37.5 + 180) / 1M = $0.0003675
    // Reza (gpt-4o):      (2000*2.50 + 500*10.00) / 1M = (5000 + 5000) / 1M = $0.010000
    // Total:              $0.0103675 -> rounded 6 dec = 0.010368
    $owner = Staff::where('username', 'm.heidari')->firstOrFail();

    $usageRes = $this->actingAs($owner, 'staff')
        ->getJson('/panel/v1/usage/overview')
        ->assertOk();

    $ai = $usageRes->json('ai');
    expect($ai['totals']['total_requests'])->toBe(2)
        ->and($ai['totals']['total_tokens_in'])->toBe(3500)
        ->and($ai['totals']['total_tokens_out'])->toBe(800)
        ->and((float) $ai['totals']['total_cost_usd'])->toBe(0.010368)
        ->and((float) $ai['totals']['live_cost_usd'])->toBe(0.010368);

    // Per-client USD spend sorted descending (Reza $0.01 first, Sara $0.000368 second)
    $byClient = collect($ai['by_client']);
    expect($byClient->count())->toBe(2)
        ->and($byClient->first()['client_id'])->toBe($reza->id)
        ->and((float) $byClient->first()['cost_usd'])->toBe(0.01)
        ->and($byClient->last()['client_id'])->toBe($sara->id)
        ->and((float) $byClient->last()['cost_usd'])->toBe(0.000368);

    // Client profile also exposes exact client AI USD spend
    $profileRes = $this->actingAs($owner, 'staff')
        ->getJson("/panel/v1/clients/{$reza->id}")
        ->assertOk();
    expect((float) $profileRes->json('usage_summary.ai.cost_usd'))->toBe(0.01);

    // Receptionist cannot access usage endpoint
    $reception = Staff::where('username', 'reception')->firstOrFail();
    $this->actingAs($reception, 'staff')
        ->getJson('/panel/v1/usage/overview')
        ->assertStatus(403);
});
