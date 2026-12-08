<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\WeightEntry;
use App\Domain\Programs\Services\BodyEstimator;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «تحلیل InBody ندارم»: the secretary enters gender, age, height, wrist and today's weight once;
 * later visits only need the weight. Returns BMR + suggested calories/macros for activation.
 */
class PanelBodyEstimateController extends Controller
{
    public function store(Request $request, Client $client, BodyEstimator $estimator): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.edit') || $staff->canAccessClient($client, 'clients.create'), 403);

        $data = $request->validate([
            'gender' => ['nullable', 'in:male,female'],
            'age' => ['nullable', 'integer', 'between:12,95'],
            'height_cm' => ['nullable', 'numeric', 'between:120,230'],
            'wrist_cm' => ['nullable', 'numeric', 'between:10,30'],
            'weight_kg' => ['required', 'numeric', 'between:25,250'],
        ]);

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $patch = [];
        foreach (['gender', 'height_cm', 'wrist_cm'] as $k) {
            if (isset($data[$k])) {
                $patch[$k] = $data[$k];
            }
        }
        if (isset($data['age']) && (! $client->birth_date || $client->birth_date->age !== (int) $data['age'])) {
            $patch['birth_date'] = now($tz)->subYears((int) $data['age'])->startOfYear()->addMonths(6)->toDateString();
        }
        if ($patch) {
            $client->update($patch);
        }

        $missing = array_values(array_filter([
            ! $client->gender ? 'جنسیت' : null,
            ! $client->birth_date ? 'سن' : null,
            ! $client->height_cm ? 'قد' : null,
        ]));
        if ($missing) {
            return response()->json(['message' => 'این موارد لازم است: '.implode('، ', $missing)], 422);
        }

        WeightEntry::updateOrCreate(
            ['client_id' => $client->id, 'recorded_on' => Carbon::now($tz)->toDateString(), 'source' => 'clinic'],
            ['weight_kg' => $data['weight_kg'], 'note' => 'بدون InBody'],
        );

        return response()->json([
            'estimate' => $estimator->forClient($client->fresh(), (float) $data['weight_kg']),
            'profile' => $this->profile($client->fresh()),
        ]);
    }

    /** @return array<string, mixed> */
    public static function profile(Client $client): array
    {
        return [
            'gender' => $client->gender,
            'age' => $client->birth_date?->age,
            'height_cm' => $client->height_cm ? (float) $client->height_cm : null,
            'wrist_cm' => $client->wrist_cm ? (float) $client->wrist_cm : null,
            'complete' => (bool) ($client->gender && $client->birth_date && $client->height_cm),
        ];
    }
}
