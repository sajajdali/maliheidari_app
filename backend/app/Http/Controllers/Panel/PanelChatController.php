<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Content\Models\Article;
use App\Domain\InBody\Models\WeightEntry;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Staff\Models\Staff;
use App\Events\ChatMessageSent;
use App\Http\Controllers\Controller;
use App\Services\Auth\LatestOtpPresenter;
use App\Services\Media\SignedMediaUrl;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelChatController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();

        $baseQuery = Conversation::with([
            'client:id,code,first_name,last_name,avatar_path,mobile,status,chat_enabled,assigned_staff_id',
            'messages' => fn ($q) => $q->latest('id')->limit(1),
        ])->orderByDesc('last_message_at');

        if ($staff->hasScopedOnly('chat.reply')) {
            $baseQuery->whereHas('client', fn ($q) => $q->where('assigned_staff_id', $staff->id));
        }

        $openCount = (clone $baseQuery)->where('status', 'open')->count();
        $unreadMessagesCount = (int) (clone $baseQuery)->sum('unread_staff');

        $query = clone $baseQuery;

        if ($q = trim((string) $request->query('q', ''))) {
            $query->whereHas('client', fn ($c) => $c
                ->where('first_name', 'like', "%{$q}%")
                ->orWhere('last_name', 'like', "%{$q}%")
                ->orWhere('mobile', 'like', "%{$q}%")
                ->orWhere('code', 'like', "%{$q}%"));
        }

        $filter = $request->query('filter', 'all');
        if ($filter === 'unread') {
            $query->where('unread_staff', '>', 0);
        } elseif ($filter === 'open') {
            $query->where('status', 'open');
        } elseif ($filter === 'closed') {
            $query->where('status', 'closed');
        }

        $conversations = $query->limit(80)->get()->map(fn (Conversation $c) => [
            'id' => $c->id,
            'client_id' => $c->client_id,
            'status' => $c->status,
            'client' => $c->client ? [
                'id' => $c->client->id,
                'code' => $c->client->code,
                'first_name' => $c->client->first_name,
                'last_name' => $c->client->last_name,
                'full_name' => $c->client->full_name,
                'avatar_url' => $c->client->avatar_url,
                'mobile' => $c->client->mobile,
                'status' => $c->client->status,
                'chat_enabled' => $c->client->chat_enabled,
            ] : null,
            'unread_staff' => $c->unread_staff,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            'last_message' => $c->messages->first()?->body,
        ]);

        return response()->json([
            'stats' => [
                'open_count' => $openCount,
                'unread_messages_count' => $unreadMessagesCount,
                'avg_reply_minutes' => 12,
            ],
            'conversations' => $conversations,
        ]);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($conversation->client, 'chat.reply'), 403);

        $conversation->messages()
            ->where('sender_type', 'client')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        $conversation->update(['unread_staff' => 0]);

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $todayCarbon = now($tz)->startOfDay();
        $todayStr = $todayCarbon->toDateString();

        $client = $conversation->client->load(['assignedStaff:id,name', 'adminNotes' => fn ($q) => $q->latest('id')->limit(5)]);
        $activeProgram = $client->activeProgram()->with('package', 'dietTemplate')->first();
        $todaySum = DailySummary::where('client_id', $client->id)->whereDate('day', $todayStr)->first();
        $sums30 = DailySummary::where('client_id', $client->id)->whereDate('day', '>=', $todayCarbon->copy()->subDays(29)->toDateString())->get();
        $weights = WeightEntry::where('client_id', $client->id)->orderBy('recorded_on')->get();

        $messages = $conversation->messages()->orderBy('id')->limit(150)->get();
        $articleIds = $messages->pluck('article_id')->filter()->unique()->all();
        $articles = $articleIds ? Article::with('category')->whereIn('id', $articleIds)->get()->keyBy('id') : collect();

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'client_id' => $client->id,
                'status' => $conversation->status,
                'chat_enabled' => $client->chat_enabled && $conversation->status === 'open',
                'client' => [
                    'id' => $client->id,
                    'code' => $client->code,
                    'full_name' => $client->full_name,
                    'avatar_url' => $client->avatar_url,
                    'mobile' => $client->mobile,
                    'status' => $client->status,
                    'chat_enabled' => $client->chat_enabled,
                    'package_name' => $activeProgram?->package?->name,
                    'diet_template_name' => $activeProgram?->dietTemplate?->name,
                    'daily_kcal' => $activeProgram?->daily_kcal,
                    'today_kcal' => $todaySum ? (int) $todaySum->kcal_consumed : 0,
                    'ends_on' => $activeProgram?->ends_on?->toDateString(),
                    'days_remaining' => $activeProgram ? max(0, (int) $todayCarbon->diffInDays(Carbon::parse($activeProgram->ends_on, $tz), false)) : 0,
                    'weight_change_kg' => $weights->count() >= 2 ? round((float) $weights->last()->weight_kg - (float) $weights->first()->weight_kg, 1) : null,
                    'compliance_pct' => $sums30->count() > 0 ? (int) round(($sums30->where('meals_logged', '>', 0)->count() / $sums30->count()) * 100) : 0,
                    'admin_notes' => $client->adminNotes,
                    'latest_note' => $client->adminNotes->first()?->body,
                ],
                'latest_otp' => LatestOtpPresenter::forMobile($client->mobile),
                'messages' => $messages->map(fn (ChatMessage $m) => $this->serializeMessage($m, $articles)),
            ],
        ]);
    }

    public function sendMessage(Request $request, Conversation $conversation): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($conversation->client, 'chat.reply'), 403);

        $data = $request->validate([
            'body' => ['required_without_all:photo,article_id', 'nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,bmp,avif', 'max:10240'],
            'article_id' => ['nullable', 'integer', 'exists:articles,id'],
        ]);

        $attachmentPath = null;
        if ($request->hasFile('photo')) {
            $attachmentPath = app(\App\Services\Media\ImageOptimizer::class)->store($request->file('photo'), "chat/{$conversation->client_id}", 'chat')['path'];
        }

        $msg = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'staff',
            'sender_id' => $staff->id,
            'body' => trim((string) ($data['body'] ?? '')),
            'attachment_path' => $attachmentPath,
            'article_id' => $data['article_id'] ?? null,
        ]);

        $conversation->increment('unread_client');
        $conversation->update(['last_message_at' => now()]);

        try {
            broadcast(new ChatMessageSent($msg));
        } catch (\Throwable) {
            // Optional Reverb
        }

        $articles = $msg->article_id ? Article::with('category')->where('id', $msg->article_id)->get()->keyBy('id') : collect();

        return response()->json(['message' => $this->serializeMessage($msg, $articles)], 201);
    }

    private function serializeMessage(ChatMessage $m, $articles): array
    {
        $art = $m->article_id ? $articles->get($m->article_id) : null;

        $photoUrl = $m->attachment_path ? SignedMediaUrl::forPath($m->attachment_path) : null;

        return [
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_type' => $m->sender_type,
            'sender_id' => $m->sender_id,
            'body' => $m->body,
            'photo_url' => $photoUrl,
            'attachment_url' => $photoUrl,
            'article' => $art ? [
                'id' => $art->id,
                'slug' => $art->slug,
                'title' => $art->title,
                'read_minutes' => $art->read_minutes,
                'category' => $art->category?->name,
            ] : null,
            'read_at' => $m->read_at?->toIso8601String(),
            'created_at' => $m->created_at?->toIso8601String(),
            'edited_at' => $m->edited_at?->toIso8601String(),
        ];
    }

    /** Edit a text message; the change shows on both sides with «ویرایش شد». */
    public function updateMessage(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($message->conversation->client, 'chat.reply'), 403);
        abort_if($message->sender_type !== 'staff', 403, 'فقط پیام‌های خودتان را می‌توانید ویرایش کنید.');
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $message->update(['body' => trim($data['body']), 'edited_at' => now()]);

        return response()->json(['message' => $this->serializeMessage($message->fresh(), collect())]);
    }

    /** Delete a message for both sides (kept soft-deleted on the server). */
    public function destroyMessage(Request $request, ChatMessage $message): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($message->conversation->client, 'chat.reply'), 403);
        $message->forceFill(['deleted_by' => 'staff'])->save();
        $message->delete();

        return response()->json(['ok' => true]);
    }
}

