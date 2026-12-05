<?php

namespace App\Http\Controllers\Client;

use App\Domain\Clients\Models\Client;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->startOfDay();
        $active = $client->activeProgram()->with('package', 'dietTemplate')->first();
        $latestInBody = $client->latestConfirmedInBody()->first();
        $weights = $client->weightEntries()->orderBy('recorded_on')->limit(60)->get(['recorded_on', 'weight_kg', 'source']);
        $programs = $client->programs()->with('package')->orderByDesc('starts_on')->get()->map(fn ($p) => [
            'id' => $p->id,
            'package_name' => $p->package?->name,
            'status' => $p->status,
            'starts_on' => $p->starts_on->toDateString(),
            'ends_on' => $p->ends_on->toDateString(),
            'daily_kcal' => $p->daily_kcal,
        ]);

        $daysRemaining = $active ? max(0, $today->diffInDays(Carbon::parse($active->ends_on, $tz), false)) : 0;
        $daysTotal = $active ? max(1, $active->starts_on->diffInDays($active->ends_on) + 1) : 30;

        // NEVER include admin_notes in any client response!
        return response()->json([
            'client' => [
                'id' => $client->id,
                'code' => $client->code,
                'first_name' => $client->first_name,
                'last_name' => $client->last_name,
                'full_name' => $client->full_name,
                'avatar_url' => $client->avatar_url,
                'mobile' => $client->mobile,
                'gender' => $client->gender,
                'height_cm' => $client->height_cm,
                'city' => $client->city,
                'status' => $client->status,
                'chat_enabled' => $client->chat_enabled,
            ],
            'active_program' => $active ? [
                'id' => $active->id,
                'goal' => $active->goal,
                'package_name' => $active->package?->name,
                'diet_template_name' => $active->dietTemplate?->name,
                'starts_on' => $active->starts_on->toDateString(),
                'ends_on' => $active->ends_on->toDateString(),
                'days_remaining' => $daysRemaining,
                'days_total' => $daysTotal,
                'daily_kcal' => (int) $active->daily_kcal,
                'protein_g' => (int) $active->protein_g,
                'carbs_g' => (int) $active->carbs_g,
                'fat_g' => (int) $active->fat_g,
                'fiber_g' => (int) $active->fiber_g,
            ] : null,
            'latest_inbody' => $latestInBody ? [
                'scan_date' => $latestInBody->scan_date?->toDateString(),
                'scanned_at' => $latestInBody->scan_date?->toDateString(),
                'weight_kg' => $latestInBody->weight_kg !== null ? (float) $latestInBody->weight_kg : null,
                'height_cm' => $latestInBody->height_cm !== null ? (float) $latestInBody->height_cm : ($client->height_cm ? (float) $client->height_cm : null),
                'pbf' => $latestInBody->pbf !== null ? (float) $latestInBody->pbf : null,
                'bfm_kg' => $latestInBody->bfm_kg !== null ? (float) $latestInBody->bfm_kg : null,
                'smm_kg' => $latestInBody->smm_kg !== null ? (float) $latestInBody->smm_kg : null,
                'ffm_kg' => $latestInBody->ffm_kg !== null ? (float) $latestInBody->ffm_kg : null,
                'bmi' => $latestInBody->bmi !== null ? (float) $latestInBody->bmi : null,
                'bmr_kcal' => $latestInBody->bmr_kcal,
                'tbw_l' => $latestInBody->tbw_l !== null ? (float) $latestInBody->tbw_l : null,
                'visceral_level' => $latestInBody->visceral_level,
                'target_weight_kg' => $latestInBody->target_weight_kg !== null ? (float) $latestInBody->target_weight_kg : null,
                'weight_control_kg' => $latestInBody->weight_control_kg !== null ? (float) $latestInBody->weight_control_kg : null,
                'inbody_score' => $latestInBody->inbody_score,
            ] : null,
            'weights' => $weights,
            'programs' => $programs,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
        ]);

        $client->update([
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
        ]);

        return response()->json([
            'client' => [
                'id' => $client->id,
                'code' => $client->code,
                'first_name' => $client->first_name,
                'last_name' => $client->last_name,
                'full_name' => $client->full_name,
                'avatar_url' => $client->avatar_url,
                'mobile' => $client->mobile,
            ],
        ]);
    }
}
