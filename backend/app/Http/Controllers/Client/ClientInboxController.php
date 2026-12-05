<?php

namespace App\Http\Controllers\Client;

use App\Domain\Clients\Models\Client;
use App\Domain\Content\Models\FeaturedArticle;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Messaging\Models\InboxMessage;
use App\Http\Controllers\Controller;
use App\Services\Media\SignedMediaUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientInboxController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->toDateString();
        $yesterday = now($tz)->subDay()->toDateString();

        $messages = InboxMessage::where('client_id', $client->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        // Yesterday meal statuses for the important manager card in Messages.dc.html.
        // Only surface missed-yesterday when yesterday is inside the active program
        // window [starts_on..ends_on] (same Asia/Tehran calendar gate as food logging).
        // Clients whose program starts today (or later) must not see the card.
        $yesterdayMeals = [];
        $program = $client->activeProgram()->with('meals')->first();
        if ($program && $program->coversDay($yesterday)) {
            $yLogs = FoodLog::where('client_id', $client->id)
                ->whereDate('day', $yesterday)
                ->where('status', 'confirmed')
                ->get()
                ->groupBy('program_meal_id');

            $yesterdayMeals = $program->meals->map(function ($pm) use ($yLogs) {
                $slotLogs = $yLogs->get($pm->id, collect());

                return [
                    'id' => $pm->id,
                    'name' => $pm->name,
                    'logged' => $slotLogs->isNotEmpty(),
                    'kcal' => (int) $slotLogs->sum('total_kcal'),
                ];
            })->values()->all();
        }

        $featured = FeaturedArticle::with('article.category')
            ->whereDate('day', $today)
            ->first()
            ?? FeaturedArticle::with('article.category')->orderByDesc('day')->first();

        $mustRead = $featured?->article ? [
            'id' => $featured->article->id,
            'slug' => $featured->article->slug,
            'title' => $featured->article->title,
            'summary' => $featured->article->summary,
            'kind' => $featured->article->kind,
            'read_minutes' => $featured->article->read_minutes,
            'category' => $featured->article->category?->name,
            'cover_url' => $featured->article->cover_path ? SignedMediaUrl::forPath($featured->article->cover_path) : null,
        ] : null;

        return response()->json([
            'messages' => $messages,
            'yesterday' => $yesterday,
            'yesterday_date' => $yesterday,
            'yesterday_meals' => $yesterdayMeals,
            'must_read_article' => $mustRead,
        ]);
    }

    public function popups(Request $request): JsonResponse
    {
        $popups = InboxMessage::where('client_id', $request->user()->id)
            ->where('show_as_popup', true)
            ->whereNull('popup_seen_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return response()->json(['popups' => $popups]);
    }

    public function markRead(Request $request, InboxMessage $message): JsonResponse
    {
        abort_unless($message->client_id === $request->user()->id, 403);
        $message->update([
            'read_at' => $message->read_at ?? now(),
            'popup_seen_at' => $message->popup_seen_at ?? now(),
        ]);

        return response()->json(['message' => $message->fresh()]);
    }
}
