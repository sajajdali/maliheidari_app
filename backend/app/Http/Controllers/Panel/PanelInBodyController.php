<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\InBodyScan;
use App\Domain\InBody\Models\WeightEntry;
use App\Domain\InBody\Services\InBodyExtractorService;
use App\Domain\Staff\Models\AuditLog;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use App\Services\Media\SignedMediaUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelInBodyController extends Controller
{
    public function upload(Request $request, Client $client, InBodyExtractorService $extractor): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.edit') || $staff->canAccessPermission('inbody.upload'), 403);

        $data = $request->validate([
            'photo' => ['required_without_all:file,image', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,gif,bmp,avif', 'max:15360'],
            'file' => ['required_without_all:photo,image', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,gif,bmp,avif', 'max:15360'],
            'image' => ['required_without_all:photo,file', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,gif,bmp,avif', 'max:15360'],
            'scan_date' => ['nullable', 'date'],
        ]);

        $uploaded = $request->file('photo') ?? $request->file('file') ?? $request->file('image');
        $stored = app(\App\Services\Media\ImageOptimizer::class)->store($uploaded, "inbody/{$client->id}", 'inbody');
        $path = $stored['path'];
        $fileName = $uploaded->getClientOriginalName();
        $mimeType = $stored['converted'] ? 'image/webp' : ($uploaded->getClientMimeType() ?: $uploaded->getMimeType());

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $scan = InBodyScan::create([
            'client_id' => $client->id,
            'uploaded_by_staff_id' => $staff->id,
            'image_path' => $path,
            'file_name' => $fileName,
            'mime_type' => $mimeType,
            'scan_date' => $data['scan_date'] ?? now($tz)->toDateString(),
            'status' => 'uploaded',
        ]);

        try {
            $scan = $extractor->extract($scan);
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'PDF قابل تبدیل نیست')) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            throw $e;
        }

        AuditLog::record($staff, 'inbody.uploaded', $scan, null, ['client_id' => $client->id, 'file_name' => $fileName], $request->ip());

        return response()->json(['scan' => $this->serializeScan($scan)], 201);
    }

    public function reextract(Request $request, InBodyScan $scan, InBodyExtractorService $extractor): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($scan->client, 'clients.edit') || $staff->canAccessPermission('inbody.upload'), 403);

        try {
            $scan = $extractor->extract($scan);
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'PDF قابل تبدیل نیست')) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            throw $e;
        }

        return response()->json(['scan' => $this->serializeScan($scan)]);
    }

    public function show(Request $request, InBodyScan $scan): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($scan->client, 'clients.view'), 403);

        return response()->json(['scan' => $this->serializeScan($scan)]);
    }

    /** Delete an uploaded InBody sheet (file + its weight entry and visit). */
    public function destroy(Request $request, InBodyScan $scan): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($scan->client, 'inbody.upload') || $staff->canAccessClient($scan->client, 'clients.edit'), 403);

        $path = $scan->image_path;
        \Illuminate\Support\Facades\DB::transaction(function () use ($scan) {
            WeightEntry::where('inbody_scan_id', $scan->id)->delete();
            \App\Domain\Clients\Models\ClientVisit::where('inbody_scan_id', $scan->id)->delete();
            $scan->delete();
        });
        if ($path) {
            try {
                \Illuminate\Support\Facades\Storage::disk('private')->delete($path);
            } catch (\Throwable) {
                // file already gone: nothing to do
            }
        }
        AuditLog::record($staff, 'inbody.deleted', $scan, null, ['file' => $scan->file_name], $request->ip());

        return response()->json(['ok' => true]);
    }

    public function confirm(Request $request, InBodyScan $scan, InBodyExtractorService $extractor): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($scan->client, 'clients.edit') || $staff->canAccessPermission('inbody.upload'), 403);

        $data = $request->validate([
            'scan_date' => ['nullable', 'date'],
            'scan_time' => ['nullable', 'string', 'max:10'],
            'device_model' => ['nullable', 'string', 'max:80'],
            'name_on_sheet' => ['nullable', 'string', 'max:120'],
            'height_cm' => ['nullable', 'numeric', 'min:90', 'max:230'],
            'age' => ['nullable', 'integer', 'min:8', 'max:120'],
            'gender' => ['nullable', 'in:female,male'],
            'weight_kg' => ['required', 'numeric', 'min:25', 'max:250'],
            'tbw_l' => ['nullable', 'numeric', 'min:10', 'max:100'],
            'protein_kg' => ['nullable', 'numeric', 'min:2', 'max:40'],
            'minerals_kg' => ['nullable', 'numeric', 'min:0.5', 'max:15'],
            'ecw_ratio' => ['nullable', 'numeric', 'min:0.2', 'max:0.6'],
            'smm_kg' => ['nullable', 'numeric', 'min:5', 'max:100'],
            'bfm_kg' => ['nullable', 'numeric', 'min:0', 'max:150'],
            'pbf' => ['nullable', 'numeric', 'min:2', 'max:70'],
            'bmi' => ['nullable', 'numeric', 'min:10', 'max:70'],
            'ffm_kg' => ['nullable', 'numeric', 'min:15', 'max:150'],
            'bmr_kcal' => ['nullable', 'integer', 'min:700', 'max:4500'],
            'recommended_kcal' => ['nullable', 'integer', 'min:700', 'max:4500'],
            'visceral_level' => ['nullable', 'integer', 'min:1', 'max:30'],
            'inbody_score' => ['nullable', 'integer', 'min:1', 'max:100'],
            'whr' => ['nullable', 'numeric', 'min:0.5', 'max:1.5'],
            'obesity_degree' => ['nullable', 'numeric', 'min:40', 'max:300'],
            'smi' => ['nullable', 'numeric', 'min:2', 'max:20'],
            'target_weight_kg' => ['nullable', 'numeric', 'min:25', 'max:250'],
            'weight_control_kg' => ['nullable', 'numeric', 'min:-120', 'max:120'],
            'fat_control_kg' => ['nullable', 'numeric', 'min:-120', 'max:120'],
            'muscle_control_kg' => ['nullable', 'numeric', 'min:-60', 'max:60'],
            'seg_lean_ra_kg' => ['nullable', 'numeric'], 'seg_lean_ra_pct' => ['nullable', 'numeric'],
            'seg_lean_la_kg' => ['nullable', 'numeric'], 'seg_lean_la_pct' => ['nullable', 'numeric'],
            'seg_lean_tr_kg' => ['nullable', 'numeric'], 'seg_lean_tr_pct' => ['nullable', 'numeric'],
            'seg_lean_rl_kg' => ['nullable', 'numeric'], 'seg_lean_rl_pct' => ['nullable', 'numeric'],
            'seg_lean_ll_kg' => ['nullable', 'numeric'], 'seg_lean_ll_pct' => ['nullable', 'numeric'],
            'seg_fat_ra_kg' => ['nullable', 'numeric'], 'seg_fat_ra_pct' => ['nullable', 'numeric'],
            'seg_fat_la_kg' => ['nullable', 'numeric'], 'seg_fat_la_pct' => ['nullable', 'numeric'],
            'seg_fat_tr_kg' => ['nullable', 'numeric'], 'seg_fat_tr_pct' => ['nullable', 'numeric'],
            'seg_fat_rl_kg' => ['nullable', 'numeric'], 'seg_fat_rl_pct' => ['nullable', 'numeric'],
            'seg_fat_ll_kg' => ['nullable', 'numeric'], 'seg_fat_ll_pct' => ['nullable', 'numeric'],
        ]);

        $raw = $scan->raw_values ?? [];
        $editedFields = $scan->edited_fields ?? [];
        foreach ($data as $field => $val) {
            if (array_key_exists($field, $raw) && (string) $raw[$field] !== (string) $val && ! in_array($field, $editedFields, true)) {
                $editedFields[] = $field;
            }
        }

        $mergedValues = array_merge($scan->values ?? [], $data);
        $indexed = $extractor->indexedColumnsFromValues($mergedValues);

        $scan->update(array_merge($indexed, [
            'scan_date' => $data['scan_date'] ?? $scan->scan_date,
            'scan_time' => $data['scan_time'] ?? $scan->scan_time,
            'device_model' => $data['device_model'] ?? $scan->device_model,
            'name_on_sheet' => $data['name_on_sheet'] ?? $scan->name_on_sheet,
            'values' => $mergedValues,
            'edited_fields' => $editedFields,
            'status' => 'confirmed',
            'confirmed_by_staff_id' => $staff->id,
            'confirmed_at' => now(),
        ]));

        $clientPatch = [];
        if (! empty($data['height_cm'])) {
            $clientPatch['height_cm'] = (int) round((float) $data['height_cm']);
        }
        if (! empty($data['gender'])) {
            $clientPatch['gender'] = $data['gender'];
        }
        if (! empty($clientPatch)) {
            $scan->client->update($clientPatch);
        }

        WeightEntry::updateOrCreate(
            ['inbody_scan_id' => $scan->id],
            [
                'client_id' => $scan->client_id,
                'recorded_on' => $scan->scan_date ?? now(config('services.clinic.timezone', 'Asia/Tehran'))->toDateString(),
                'weight_kg' => $scan->weight_kg,
                'source' => 'inbody',
            ]
        );

        \App\Domain\Clients\Models\ClientVisit::updateOrCreate(
            ['inbody_scan_id' => $scan->id],
            [
                'client_id' => $scan->client_id,
                'kind' => 'inbody',
                'staff_id' => $staff->id,
                'visited_on' => $scan->scan_date ?? now(config('services.clinic.timezone', 'Asia/Tehran'))->toDateString(),
                'weight_kg' => $scan->weight_kg,
                'bmr_kcal' => $scan->bmr_kcal,
            ]
        );

        AuditLog::record($staff, 'inbody.confirmed', $scan, null, ['edited_fields' => $editedFields], $request->ip());

        return response()->json(['scan' => $this->serializeScan($scan->fresh())]);
    }

    private function serializeScan(InBodyScan $scan): array
    {
        $values = $scan->values ?? [];
        $confidence = $scan->confidence ?? [];
        $extractedCount = count(array_filter($values, fn ($v) => $v !== null && $v !== ''));
        $reviewCount = count(array_filter($confidence, fn ($c) => is_numeric($c) && (float) $c < 0.78));
        $latestAi = \App\Domain\Logging\Models\AiRequest::query()
            ->where('subject_type', InBodyScan::class)
            ->where('subject_id', $scan->id)
            ->orderByDesc('id')
            ->first(['is_simulated', 'status', 'error']);

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $scanDate = $scan->scan_date
            ? $scan->scan_date->timezone($tz)->format('Y-m-d')
            : null;
        $scanTime = $scan->scan_time
            ? (strlen((string) $scan->scan_time) >= 5 ? substr((string) $scan->scan_time, 0, 5) : (string) $scan->scan_time)
            : null;

        return array_merge($scan->toArray(), [
            'scan_date' => $scanDate,
            'scan_time' => $scanTime,
            'photo_url' => $scan->image_path ? SignedMediaUrl::forPath($scan->image_path) : null,
            'extracted_count' => $extractedCount,
            'review_count' => $reviewCount,
            'is_simulated' => (bool) ($latestAi?->is_simulated ?? false),
            'ai_status' => $latestAi?->status,
            'ai_error' => $latestAi?->error,
        ]);
    }
}
