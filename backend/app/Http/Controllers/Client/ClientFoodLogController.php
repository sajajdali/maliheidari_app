<?php

namespace App\Http\Controllers\Client;

use App\Domain\Clients\Models\Client;
use App\Domain\Logging\Models\FoodCatalog;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Models\FoodLogItem;
use App\Domain\Logging\Models\FoodPhoto;
use App\Domain\Logging\Services\DailySummaryService;
use App\Domain\Logging\Services\FoodAnalyzerService;
use App\Domain\Programs\Models\ProgramMeal;
use App\Http\Controllers\Controller;
use App\Services\Media\SignedMediaUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClientFoodLogController extends Controller
{
    public function storeText(Request $request, FoodAnalyzerService $analyzer, DailySummaryService $summaries): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $program = $client->activeProgram()->first();
        abort_unless($program, 402);

        $data = $request->validate([
            'program_meal_id' => ['required', 'integer'],
            'day' => ['nullable', 'date'],
            'raw_input' => ['nullable', 'string', 'max:1000'],
            'title' => ['nullable', 'string', 'max:200'],
            'items' => ['nullable', 'array'],
            'items.*.name' => ['required_with:items', 'string', 'max:140'],
            'items.*.amount' => ['required_with:items', 'numeric', 'min:0.1'],
            'items.*.unit' => ['nullable', 'string', 'max:40'],
            'items.*.grams' => ['nullable', 'numeric', 'min:0'],
            'items.*.kcal' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.protein_g' => ['nullable', 'numeric', 'min:0'],
            'items.*.carbs_g' => ['nullable', 'numeric', 'min:0'],
            'items.*.fat_g' => ['nullable', 'numeric', 'min:0'],
            'items.*.fiber_g' => ['nullable', 'numeric', 'min:0'],
            'auto_confirm' => ['nullable', 'boolean'],
            'mode' => ['nullable', 'in:suggest,eaten'],
        ]);

        $programMeal = ProgramMeal::where('id', $data['program_meal_id'])
            ->where('program_id', $program->id)
            ->firstOrFail();

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $day = $data['day'] ?? now($tz)->toDateString();
        $program->assertFoodLogDayAllowed($day);

        if (! empty($data['items'])) {
            $log = DB::transaction(function () use ($client, $program, $programMeal, $day, $data) {
                $totalKcal = 0.0;
                $totalP = 0.0;
                $totalC = 0.0;
                $totalF = 0.0;
                $totalFi = 0.0;

                $log = FoodLog::create([
                    'client_id' => $client->id,
                    'program_id' => $program->id,
                    'program_meal_id' => $programMeal->id,
                    'day' => $day,
                    'title' => $data['title'] ?? ($data['items'][0]['name'] ?? $programMeal->name),
                    'method' => 'text',
                    'raw_input' => $data['raw_input'] ?? null,
                    'status' => ($data['auto_confirm'] ?? true) ? 'confirmed' : 'ready',
                    'logged_at' => now(),
                ]);

                foreach ($data['items'] as $idx => $item) {
                    $kcal = (float) $item['kcal'];
                    $p = (float) ($item['protein_g'] ?? 0);
                    $c = (float) ($item['carbs_g'] ?? 0);
                    $f = (float) ($item['fat_g'] ?? 0);
                    $fi = (float) ($item['fiber_g'] ?? 0);

                    FoodLogItem::create([
                        'food_log_id' => $log->id,
                        'name' => $item['name'],
                        'amount' => $item['amount'],
                        'unit' => $item['unit'] ?? 'پرس',
                        'grams' => $item['grams'] ?? null,
                        'kcal' => round($kcal, 2),
                        'protein_g' => round($p, 2),
                        'carbs_g' => round($c, 2),
                        'fat_g' => round($f, 2),
                        'fiber_g' => round($fi, 2),
                        'position' => $idx + 1,
                    ]);

                    $totalKcal += $kcal;
                    $totalP += $p;
                    $totalC += $c;
                    $totalF += $f;
                    $totalFi += $fi;
                }

                $log->update([
                    'total_kcal' => (int) round($totalKcal),
                    'protein_g' => round($totalP, 2),
                    'carbs_g' => round($totalC, 2),
                    'fat_g' => round($totalF, 2),
                    'fiber_g' => round($totalFi, 2),
                ]);

                return $log->load('items', 'photos');
            });

            if ($log->status === 'confirmed') {
                $summaries->recalculate($client, $program, $day);
            }

            return response()->json(['log' => $this->serializeLog($log)], 201);
        }

        abort_if(empty($data['raw_input']), 422, 'متن غذا یا لیست اقلام الزامی است.');

        $log = FoodLog::create([
            'client_id' => $client->id,
            'program_id' => $program->id,
            'program_meal_id' => $programMeal->id,
            'day' => $day,
            'title' => $data['title'] ?? mb_substr($data['raw_input'], 0, 80),
            'method' => 'text',
            'raw_input' => $data['raw_input'],
            'status' => 'analyzing',
            'logged_at' => now(),
        ]);

        $existingKcal = (int) FoodLog::where('client_id', $client->id)
            ->whereDate('day', $day)
            ->where('status', 'confirmed')
            ->sum('total_kcal');

        $log = $analyzer->analyze($log, max(0, $program->daily_kcal - $existingKcal), $data['mode'] ?? 'suggest');

        return response()->json(['log' => $this->serializeLog($log)], 201);
    }

    public function storePhoto(Request $request, FoodAnalyzerService $analyzer): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $program = $client->activeProgram()->first();
        abort_unless($program, 402);

        $data = $request->validate([
            'program_meal_id' => ['required', 'integer'],
            'day' => ['nullable', 'date'],
            'caption' => ['nullable', 'string', 'max:500'],
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,bmp,avif', 'max:10240'],
        ]);

        $programMeal = ProgramMeal::where('id', $data['program_meal_id'])
            ->where('program_id', $program->id)
            ->firstOrFail();

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $day = $data['day'] ?? now($tz)->toDateString();
        $program->assertFoodLogDayAllowed($day);

        $file = $request->file('photo');
        $stored = app(\App\Services\Media\ImageOptimizer::class)->store($file, "food-photos/{$client->id}/{$day}", 'food');
        $path = $stored['path'];

        $log = FoodLog::create([
            'client_id' => $client->id,
            'program_id' => $program->id,
            'program_meal_id' => $programMeal->id,
            'day' => $day,
            'title' => ($data['caption'] ?? null) ?: ($programMeal->name.' (عکس)'),
            'method' => 'photo',
            'raw_input' => $data['caption'] ?? null,
            'status' => 'analyzing',
            'logged_at' => now(),
        ]);

        FoodPhoto::create([
            'food_log_id' => $log->id,
            'image_path' => $path,
            'size_bytes' => $stored['size_bytes'],
            'width' => $stored['width'],
            'height' => $stored['height'],
        ]);

        $existingKcal = (int) FoodLog::where('client_id', $client->id)
            ->whereDate('day', $day)
            ->where('status', 'confirmed')
            ->sum('total_kcal');

        $log = $analyzer->analyze($log, max(0, $program->daily_kcal - $existingKcal));

        return response()->json(['log' => $this->serializeLog($log)], 201);
    }

    public function show(Request $request, FoodLog $foodLog): JsonResponse
    {
        abort_unless($foodLog->client_id === $request->user()->id, 403);

        return response()->json(['log' => $this->serializeLog($foodLog->load('items', 'photos'))]);
    }

    public function confirm(Request $request, FoodLog $foodLog, DailySummaryService $summaries): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        abort_unless($foodLog->client_id === $client->id, 403);

        $program = $client->activeProgram()->first();
        abort_unless($program, 402, 'دوره فعالی یافت نشد.');
        $program->assertFoodLogDayAllowed($foodLog->day->toDateString());

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.name' => ['required_with:items', 'string', 'max:140'],
            'items.*.amount' => ['required_with:items', 'numeric', 'min:0.1'],
            'items.*.unit' => ['nullable', 'string', 'max:40'],
            'items.*.grams' => ['nullable', 'numeric', 'min:0'],
            'items.*.kcal' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.protein_g' => ['nullable', 'numeric', 'min:0'],
            'items.*.carbs_g' => ['nullable', 'numeric', 'min:0'],
            'items.*.fat_g' => ['nullable', 'numeric', 'min:0'],
            'items.*.fiber_g' => ['nullable', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($foodLog, $data) {
            if (! empty($data['items'])) {
                $foodLog->items()->delete();
                $totalKcal = 0.0;
                $totalP = 0.0;
                $totalC = 0.0;
                $totalF = 0.0;
                $totalFi = 0.0;

                foreach ($data['items'] as $idx => $item) {
                    $kcal = (float) $item['kcal'];
                    $p = (float) ($item['protein_g'] ?? 0);
                    $c = (float) ($item['carbs_g'] ?? 0);
                    $f = (float) ($item['fat_g'] ?? 0);
                    $fi = (float) ($item['fiber_g'] ?? 0);

                    FoodLogItem::create([
                        'food_log_id' => $foodLog->id,
                        'name' => $item['name'],
                        'amount' => $item['amount'],
                        'unit' => $item['unit'] ?? 'پرس',
                        'grams' => $item['grams'] ?? null,
                        'kcal' => round($kcal, 2),
                        'protein_g' => round($p, 2),
                        'carbs_g' => round($c, 2),
                        'fat_g' => round($f, 2),
                        'fiber_g' => round($fi, 2),
                        'user_edited' => true,
                        'position' => $idx + 1,
                    ]);

                    $totalKcal += $kcal;
                    $totalP += $p;
                    $totalC += $c;
                    $totalF += $f;
                    $totalFi += $fi;
                }

                $foodLog->update([
                    'title' => $data['title'] ?? $foodLog->title,
                    'total_kcal' => (int) round($totalKcal),
                    'protein_g' => round($totalP, 2),
                    'carbs_g' => round($totalC, 2),
                    'fat_g' => round($totalF, 2),
                    'fiber_g' => round($totalFi, 2),
                ]);
            }

            $foodLog->update(['status' => 'confirmed']);
        });

        $summary = $summaries->recalculate($client, $program, $foodLog->day->toDateString());

        return response()->json([
            'log' => $this->serializeLog($foodLog->fresh('items', 'photos')),
            'summary' => $summary,
        ]);
    }

    public function destroy(Request $request, FoodLog $foodLog, DailySummaryService $summaries): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        abort_unless($foodLog->client_id === $client->id, 403);

        $day = $foodLog->day->toDateString();
        $foodLog->delete();

        $program = $client->activeProgram()->first();
        $summary = $program ? $summaries->recalculate($client, $program, $day, false) : null;

        return response()->json(['ok' => true, 'summary' => $summary]);
    }

    public function searchCatalog(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $query = FoodCatalog::query();
        if ($q !== '') {
            $query->where('name', 'like', "%{$q}%");
        }

        $items = $query->orderBy('name')->limit(25)->get()->map(fn (FoodCatalog $f) => [
            'id' => $f->id,
            'name' => $f->name,
            'category' => $f->category,
            'default_unit' => $f->default_unit,
            'grams_per_unit' => (float) $f->grams_per_unit,
            'kcal_per_unit' => round(((float) $f->kcal_per_100g) * ((float) $f->grams_per_unit) / 100),
            'protein_per_unit' => round(((float) $f->protein_per_100g) * ((float) $f->grams_per_unit) / 100, 1),
            'carbs_per_unit' => round(((float) $f->carbs_per_100g) * ((float) $f->grams_per_unit) / 100, 1),
            'fat_per_unit' => round(((float) $f->fat_per_100g) * ((float) $f->grams_per_unit) / 100, 1),
            'fiber_per_unit' => round(((float) $f->fiber_per_100g) * ((float) $f->grams_per_unit) / 100, 1),
        ]);

        return response()->json(['items' => $items]);
    }

    private function serializeLog(FoodLog $log): array
    {
        $latestAi = \App\Domain\Logging\Models\AiRequest::query()
            ->where('subject_type', FoodLog::class)
            ->where('subject_id', $log->id)
            ->orderByDesc('id')
            ->first(['is_simulated']);

        return [
            'id' => $log->id,
            'program_meal_id' => $log->program_meal_id,
            'day' => $log->day->toDateString(),
            'title' => $log->title,
            'method' => $log->method,
            'raw_input' => $log->raw_input,
            'status' => $log->status,
            'total_kcal' => $log->total_kcal,
            'protein_g' => (float) $log->protein_g,
            'carbs_g' => (float) $log->carbs_g,
            'fat_g' => (float) $log->fat_g,
            'fiber_g' => (float) $log->fiber_g,
            'ai_recommendation' => $log->ai_recommendation,
            'is_simulated' => (bool) ($latestAi?->is_simulated ?? false),
            'logged_at' => $log->logged_at?->toIso8601String(),
            'items' => $log->items->map(fn ($it) => [
                'id' => $it->id,
                'name' => $it->name,
                'amount' => (float) $it->amount,
                'unit' => $it->unit,
                'grams' => $it->grams ? (float) $it->grams : null,
                'kcal' => (float) $it->kcal,
                'protein_g' => (float) $it->protein_g,
                'carbs_g' => (float) $it->carbs_g,
                'fat_g' => (float) $it->fat_g,
                'fiber_g' => (float) $it->fiber_g,
            ]),
            'photos' => $log->photos->map(fn ($p) => [
                'id' => $p->id,
                'url' => SignedMediaUrl::forPath($p->image_path),
            ]),
        ];
    }
}
