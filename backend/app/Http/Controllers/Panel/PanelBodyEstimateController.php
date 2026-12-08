<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientVisit;
use App\Domain\InBody\Models\WeightEntry;
use App\Domain\Programs\Services\BodyEstimator;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Visit without the InBody device: staff enters gender, birth date, height and wrist once;
 * later visits only need today's weight. `store` calculates, `confirm` saves the (optionally edited)
 * targets as a visit that activation then uses.
 */
class PanelBodyEstimateController extends Controller
{
    public function store(Request $request, Client $client, BodyEstimator $estimator): JsonResponse
    {
        $this->authorizeEdit($request, $client);

        $data = $request->validate([
            'gender' => ['nullable', 'in:male,female'],
            'birth_date' => ['nullable', 'date', 'before:-10 years', 'after:-100 years'],
            'age' => ['nullable', 'integer', 'between:12,95'],
            'height_cm' => ['nullable', 'numeric', 'between:120,230'],
            'wrist_cm' => ['nullable', 'numeric', 'between:10,30'],
            'weight_kg' => ['required', 'numeric', 'between:25,250'],
        ]);

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $patch = [];
        foreach (['gender', 'height_cm', 'wrist_cm', 'birth_date'] as $k) {
            if (isset($data[$k])) {
                $patch[$k] = $data[$k];
            }
        }
        if (! isset($data['birth_date']) && isset($data['age']) && (! $client->birth_date || $client->birth_date->age !== (int) $data['age'])) {
            $patch['birth_date'] = now($tz)->subYears((int) $data['age'])->startOfYear()->addMonths(6)->toDateString();
        }
        if ($patch) {
            $client->update($patch);
        }

        $missing = array_values(array_filter([
            ! $client->gender ? 'جنسیت' : null,
            ! $client->birth_date ? 'تاریخ تولد' : null,
            ! $client->height_cm ? 'قد' : null,
        ]));
        if ($missing) {
            return response()->json(['message' => 'این موارد لازم است: '.implode('، ', $missing)], 422);
        }

        return response()->json([
            'estimate' => $estimator->forClient($client->fresh(), (float) $data['weight_kg']),
            'profile' => self::profile($client->fresh()),
        ]);
    }

    /** Save today's visit without the device, with the targets the expert approved (maybe edited). */
    public function confirm(Request $request, Client $client, BodyEstimator $estimator): JsonResponse
    {
        $staff = $this->authorizeEdit($request, $client);

        $data = $request->validate([
            'weight_kg' => ['required', 'numeric', 'between:25,250'],
            'bmr_kcal' => ['required', 'integer', 'between:700,4500'],
            'maintenance_kcal' => ['nullable', 'integer', 'between:800,6000'],
            'daily_kcal' => ['required', 'integer', 'between:800,6000'],
            'protein_g' => ['required', 'integer', 'between:20,400'],
            'carbs_g' => ['required', 'integer', 'between:20,900'],
            'fat_g' => ['required', 'integer', 'between:10,300'],
            'fiber_g' => ['required', 'integer', 'between:5,120'],
            'edited' => ['nullable', 'boolean'],
        ]);

        $calc = $estimator->forClient($client, (float) $data['weight_kg']);
        if (! $calc) {
            return response()->json(['message' => 'اطلاعات بدنی مراجع کامل نیست.'], 422);
        }

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = Carbon::now($tz)->toDateString();

        WeightEntry::updateOrCreate(
            ['client_id' => $client->id, 'recorded_on' => $today, 'source' => 'clinic'],
            ['weight_kg' => $data['weight_kg'], 'note' => 'بدون InBody'],
        );

        $visit = ClientVisit::updateOrCreate(
            ['client_id' => $client->id, 'kind' => 'manual', 'visited_on' => $today],
            [
                'staff_id' => $staff->id,
                'weight_kg' => $data['weight_kg'],
                'bmr_kcal' => $data['bmr_kcal'],
                'maintenance_kcal' => $data['maintenance_kcal'] ?? $calc['maintenance_kcal'],
                'daily_kcal' => $data['daily_kcal'],
                'protein_g' => $data['protein_g'],
                'carbs_g' => $data['carbs_g'],
                'fat_g' => $data['fat_g'],
                'fiber_g' => $data['fiber_g'],
                'data' => [
                    'edited' => (bool) ($data['edited'] ?? false),
                    'calculated' => array_intersect_key($calc, array_flip(['bmr_kcal', 'maintenance_kcal', 'daily_kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g'])),
                    'bmi' => $calc['bmi'],
                    'frame' => $calc['frame'],
                    'ffm_kg' => $calc['ffm_kg'],
                    'target_weight_kg' => $calc['target_weight_kg'],
                ],
            ],
        );

        return response()->json(['visit' => $visit->toPayload(), 'estimate' => self::currentEstimate($client->fresh())]);
    }

    /** Estimate shown to activation: the latest no-device visit's approved values, else a fresh calculation. */
    public static function currentEstimate(Client $client): ?array
    {
        $calc = app(BodyEstimator::class)->forClient($client);
        $visit = $client->visits()->orderByDesc('visited_on')->orderByDesc('id')->first();
        if (! $visit || $visit->kind !== 'manual' || ! $visit->daily_kcal) {
            return $calc;
        }
        $fromVisit = array_filter([
            'weight_kg' => $visit->weight_kg,
            'bmr_kcal' => $visit->bmr_kcal,
            'maintenance_kcal' => $visit->maintenance_kcal,
            'daily_kcal' => $visit->daily_kcal,
            'protein_g' => $visit->protein_g,
            'carbs_g' => $visit->carbs_g,
            'fat_g' => $visit->fat_g,
            'fiber_g' => $visit->fiber_g,
        ], fn ($v) => $v !== null);

        return array_merge($calc ?? [], $fromVisit, [
            'visit_id' => $visit->id,
            'confirmed' => true,
            'edited' => (bool) ($visit->data['edited'] ?? false),
        ]);
    }

    /** @return array<string, mixed> */
    public static function profile(Client $client): array
    {
        return [
            'gender' => $client->gender,
            'birth_date' => $client->birth_date?->toDateString(),
            'age' => $client->birth_date?->age,
            'height_cm' => $client->height_cm ? (float) $client->height_cm : null,
            'wrist_cm' => $client->wrist_cm ? (float) $client->wrist_cm : null,
            'complete' => (bool) ($client->gender && $client->birth_date && $client->height_cm),
        ];
    }

    private function authorizeEdit(Request $request, Client $client): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.edit') || $staff->canAccessClient($client, 'clients.create'), 403);

        return $staff;
    }
}
