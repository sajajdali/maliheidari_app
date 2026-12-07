<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Care\Models\BodyMeasurement;
use App\Domain\Care\Models\ClinicSession;
use App\Domain\Care\Models\DailyHabit;
use App\Domain\Care\Models\FollowUpRun;
use App\Domain\Care\Models\SessionRequest;
use App\Domain\Care\Services\CareService;
use App\Domain\Care\Services\CareSettings;
use App\Domain\Care\Services\FollowUpRunner;
use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\WeightEntry;
use App\Domain\Messaging\Models\InboxMessage;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Secretary/manager side of client follow-up: sessions, body sizes, follow-up timeline, settings. */
class PanelCareController extends Controller
{
    public function __construct(private readonly CareService $care) {}

    public function show(Request $request, Client $client): JsonResponse
    {
        $this->authorizeClient($request, $client, 'clients.view');
        $labels = CareSettings::areaLabels();
        $kindText = [
            'aftercare' => 'مراقبت بعد از دستگاه', 'checkin' => 'احوال‌پرسی', 'day40' => 'دعوت روز ۴۰',
            'session_reminder' => 'یادآوری جلسه', 'water' => 'یادآوری آب', 'walk' => 'یادآوری پیاده‌روی',
            'walk_ask' => 'پرسش پیاده‌روی', 'log_meals' => 'یادآوری ثبت غذا', 'day_report' => 'گزارش روز',
        ];

        $timeline = FollowUpRun::where('client_id', $client->id)
            ->whereIn('kind', array_keys($kindText))
            ->orderByDesc('id')->limit(60)->get()
            ->map(fn (FollowUpRun $r) => [
                'id' => $r->id,
                'kind' => $r->kind,
                'kind_text' => $kindText[$r->kind] ?? $r->kind,
                'title' => $r->title,
                'response' => $r->response,
                'response_note' => $r->response_note,
                'responded_at' => $r->responded_at?->toIso8601String(),
                'created_at' => $r->created_at?->toIso8601String(),
            ]);

        $habits = DailyHabit::where('client_id', $client->id)
            ->where('day', '>=', now($this->care->tz())->subDays(13)->toDateString())
            ->orderByDesc('day')->get()
            ->map(fn (DailyHabit $h) => [
                'day' => $h->day->toDateString(),
                'water_glasses' => (int) $h->water_glasses,
                'water_target' => (int) $h->water_target,
                'walked' => $h->walked,
                'report_text' => $h->report_text,
                'report_tone' => $h->report_tone,
            ]);

        $program = $client->activeProgram()->first();
        $dayNumber = $program ? $program->starts_on->diffInDays(Carbon::parse($this->care->today())) + 1 : null;

        return response()->json([
            'areas' => CareSettings::get('areas'),
            'area_labels' => $labels,
            'treatments' => CareSettings::get('treatments'),
            'sessions' => ClinicSession::where('client_id', $client->id)->orderByDesc('scheduled_at')->limit(80)->get()->map->toCard(),
            'requests' => SessionRequest::where('client_id', $client->id)->where('status', 'pending')->latest('id')->get()->map->toCard(),
            'measurements' => $this->care->measurementHistory($client),
            'progress' => $this->care->progress($client),
            'timeline' => $timeline,
            'habits' => $habits,
            'water_target' => $this->care->waterTarget($client),
            'water_target_custom' => $client->water_target,
            'day_number' => $dayNumber,
            'day40' => (int) CareSettings::get('day40.day', 40),
        ]);
    }

    public function storeSession(Request $request, Client $client): JsonResponse
    {
        $this->authorizeClient($request, $client, 'clients.edit');
        $data = $this->validateSession($request);
        $s = ClinicSession::create([
            'client_id' => $client->id,
            'treatment' => $data['treatment'],
            'area' => $data['area'] ?? null,
            'scheduled_at' => $this->at($data['date'], $data['time']),
            'status' => 'scheduled',
            'weight_kg' => $data['weight_kg'] ?? null,
            'note' => $data['note'] ?? null,
            'created_by_staff_id' => $request->user()->id,
        ]);
        // tell the client (inbox + push) when the session is still ahead
        if ($s->scheduled_at->isFuture()) {
            $card = $s->toCard();
            $fa = strtr($card['time'], ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
            InboxMessage::create([
                'client_id' => $client->id,
                'kind' => 'reminder',
                'title' => 'جلسهٔ بعدی‌ات تعیین شد 📅',
                'body' => "{$card['treatment']}".($card['area'] ? " – {$card['area']}" : '')." · {$this->care->jalali($card['date'])} ساعت {$fa}",
                'action_url' => '/sessions',
                'show_as_popup' => false,
            ]);
        }
        // the client's open request is now answered
        SessionRequest::where('client_id', $client->id)->where('status', 'pending')->update([
            'status' => 'scheduled', 'clinic_session_id' => $s->id,
            'handled_by_staff_id' => $request->user()->id, 'handled_at' => now(),
        ]);

        return response()->json(['session' => $s->toCard()], 201);
    }

    public function updateSession(Request $request, Client $client, ClinicSession $session, FollowUpRunner $runner): JsonResponse
    {
        $this->authorizeClient($request, $client, 'clients.edit');
        abort_unless($session->client_id === $client->id, 404);
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['scheduled', 'done', 'cancelled', 'missed'])],
            'treatment' => ['sometimes', 'string', 'max:80'],
            'area' => ['sometimes', 'nullable', 'string', 'max:80'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'time' => ['sometimes', 'date_format:H:i'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'weight_kg' => ['sometimes', 'nullable', 'numeric', 'min:25', 'max:250'],
        ]);
        $patch = collect($data)->only(['status', 'treatment', 'area', 'note', 'weight_kg'])->all();
        if (isset($data['date']) || isset($data['time'])) {
            $card = $session->toCard();
            $patch['scheduled_at'] = $this->at($data['date'] ?? $card['date'], $data['time'] ?? $card['time']);
            $patch['reminded_at'] = null;
        }
        $wasDone = $session->status === 'done';
        $session->update($patch);

        // a weigh-in at the clinic also goes on the client's weight chart (one entry per session day)
        if (array_key_exists('weight_kg', $data) && $data['weight_kg'] !== null) {
            $day = $session->toCard()['date'];
            WeightEntry::updateOrCreate(
                ['client_id' => $client->id, 'recorded_on' => $day, 'source' => 'clinic', 'note' => 'جلسه'],
                ['weight_kg' => $data['weight_kg']],
            );
        }

        $aftercare = false;
        if (! $wasDone && $session->status === 'done' && CareSettings::enabled('aftercare')) {
            $aftercare = $runner->sendAftercare($client, "aftercare:session:{$session->id}");
        }

        return response()->json(['session' => $session->fresh()->toCard(), 'aftercare_sent' => $aftercare]);
    }

    public function dismissRequest(Request $request, Client $client, SessionRequest $sessionRequest): JsonResponse
    {
        $this->authorizeClient($request, $client, 'clients.edit');
        abort_unless($sessionRequest->client_id === $client->id, 404);
        $sessionRequest->update(['status' => 'dismissed', 'handled_by_staff_id' => $request->user()->id, 'handled_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function destroySession(Request $request, Client $client, ClinicSession $session): JsonResponse
    {
        $this->authorizeClient($request, $client, 'clients.edit');
        abort_unless($session->client_id === $client->id, 404);
        $session->delete();

        return response()->json(['ok' => true]);
    }

    /** Upsert one measuring day: {date, values: {waist: 82.5, hips: null (=delete)}} */
    public function storeMeasurements(Request $request, Client $client): JsonResponse
    {
        $this->authorizeClient($request, $client, 'clients.edit');
        $areas = array_keys(CareSettings::areaLabels());
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now($this->care->tz())->addDay()->toDateString()],
            'values' => ['required', 'array'],
            'values.*' => ['nullable', 'numeric', 'between:5,250'],
        ]);
        $saved = 0;
        foreach ($data['values'] as $area => $value) {
            if (! in_array($area, $areas, true)) {
                continue;
            }
            if ($value === null || $value === '') {
                BodyMeasurement::where('client_id', $client->id)->whereDate('measured_on', $data['date'])->where('area', $area)->delete();

                continue;
            }
            BodyMeasurement::updateOrCreate(
                ['client_id' => $client->id, 'measured_on' => $data['date'], 'area' => $area],
                ['value_cm' => round((float) $value, 1), 'staff_id' => $request->user()->id],
            );
            $saved++;
        }
        abort_if($saved === 0 && ! collect($data['values'])->contains(fn ($v) => $v === null), 422, 'حداقل یک اندازه وارد کنید.');

        return response()->json(['ok' => true, 'saved' => $saved, 'measurements' => $this->care->measurementHistory($client)]);
    }

    public function destroyMeasurementDay(Request $request, Client $client, string $date): JsonResponse
    {
        $this->authorizeClient($request, $client, 'clients.edit');
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1, 404);
        BodyMeasurement::where('client_id', $client->id)->whereDate('measured_on', $date)->delete();

        return response()->json(['ok' => true, 'measurements' => $this->care->measurementHistory($client)]);
    }

    public function updateWaterTarget(Request $request, Client $client): JsonResponse
    {
        $this->authorizeClient($request, $client, 'clients.edit');
        $data = $request->validate(['water_target' => ['nullable', 'integer', 'between:2,20']]);
        $client->update(['water_target' => $data['water_target'] ?? null]);

        return response()->json(['water_target' => $this->care->waterTarget($client->fresh())]);
    }

    /** Send the aftercare text right now (e.g. secretary re-sends it). */
    public function sendAftercare(Request $request, Client $client, FollowUpRunner $runner): JsonResponse
    {
        $this->authorizeClient($request, $client, 'clients.edit');
        FollowUpRun::where('run_key', 'aftercare-day:'.$client->id.':'.$this->care->today())->delete();
        $ok = $runner->sendAftercare($client, 'aftercare:manual:'.$client->id.':'.now()->timestamp);

        return response()->json(['ok' => $ok]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['config' => CareSettings::all(), 'defaults' => CareSettings::defaults()]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'config' => ['required', 'array'],
            'config.enabled' => ['sometimes', 'array'],
            'config.enabled.*' => ['boolean'],
            'config.water.start' => ['sometimes', 'date_format:H:i'],
            'config.water.end' => ['sometimes', 'date_format:H:i'],
            'config.water.every_hours' => ['sometimes', 'integer', 'between:1,6'],
            'config.water.target' => ['sometimes', 'integer', 'between:2,20'],
            'config.walk.remind_at' => ['sometimes', 'date_format:H:i'],
            'config.walk.ask_at' => ['sometimes', 'date_format:H:i'],
            'config.walk.minutes' => ['sometimes', 'integer', 'between:5,180'],
            'config.log_meals_times' => ['sometimes', 'array', 'max:4'],
            'config.log_meals_times.*' => ['date_format:H:i'],
            'config.day_report_at' => ['sometimes', 'date_format:H:i'],
            'config.veg_target_g' => ['sometimes', 'integer', 'between:50,1000'],
            'config.checkin.every_days' => ['sometimes', 'integer', 'between:3,60'],
            'config.checkin.at' => ['sometimes', 'date_format:H:i'],
            'config.day40.day' => ['sometimes', 'integer', 'between:7,180'],
            'config.day40.window_days' => ['sometimes', 'integer', 'between:1,30'],
            'config.day40.at' => ['sometimes', 'date_format:H:i'],
            'config.session_reminder_at' => ['sometimes', 'date_format:H:i'],
            'config.areas' => ['sometimes', 'array', 'min:1', 'max:20'],
            'config.areas.*.key' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'config.areas.*.label' => ['required', 'string', 'max:40'],
            'config.treatments' => ['sometimes', 'array', 'max:30'],
            'config.treatments.*' => ['string', 'max:80'],
            'config.banner' => ['sometimes', 'array'],
            'config.banner.*' => ['nullable', 'string', 'max:200'],
            'config.texts' => ['sometimes', 'array'],
            'config.texts.*' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json(['config' => CareSettings::save($data['config'], $request->user()->id)]);
    }

    private function validateSession(Request $request): array
    {
        return $request->validate([
            'treatment' => ['required', 'string', 'max:80'],
            'area' => ['nullable', 'string', 'max:80'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:500'],
            'weight_kg' => ['nullable', 'numeric', 'min:25', 'max:250'],
        ]);
    }

    private function at(string $date, string $time): Carbon
    {
        return Carbon::parse("$date $time", $this->care->tz())->setTimezone(config('app.timezone'));
    }

    private function authorizeClient(Request $request, Client $client, string $perm): void
    {
        abort_unless($request->user()->canAccessClient($client, $perm), 403);
    }
}
