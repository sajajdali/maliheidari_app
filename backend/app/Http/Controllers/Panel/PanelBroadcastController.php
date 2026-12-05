<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\Content\Models\FeaturedArticle;
use App\Domain\Messaging\Models\Broadcast;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Staff\Models\AuditLog;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use App\Services\Sms\SmsManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelBroadcastController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'broadcasts' => Broadcast::with('staff:id,name')->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function store(Request $request, SmsManager $sms): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();

        $data = $request->validate([
            'channel' => ['required', 'in:app,sms,both'],
            'all_active' => ['sometimes', 'boolean'],
            'client_ids' => ['required_without:all_active', 'array'],
            'client_ids.*' => ['integer', 'exists:clients,id'],
            'title' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:1500'],
            'show_as_popup' => ['nullable', 'boolean'],
            'featured_article_id' => ['nullable', 'integer', 'exists:articles,id'],
            'sms_template_id' => ['nullable', 'integer', 'exists:sms_templates,id'],
        ]);

        if (! empty($data['all_active'])) {
            $clients = Client::where('status', 'active')->get();
        } else {
            $clients = Client::whereIn('id', $data['client_ids'] ?? [])->get();
        }

        if ($clients->isEmpty()) {
            return response()->json(['message' => 'هیچ مراجعی برای ارسال انتخاب نشده است.'], 422);
        }

        if (! empty($data['featured_article_id'])) {
            $today = now(config('services.clinic.timezone', 'Asia/Tehran'))->toDateString();
            FeaturedArticle::updateOrCreate(
                ['day' => $today],
                ['article_id' => $data['featured_article_id'], 'set_by_staff_id' => $staff->id]
            );
        }

        $broadcast = Broadcast::create([
            'staff_id' => $staff->id,
            'channel' => $data['channel'],
            'title' => $data['title'] ?? 'پیام روزانه کلینیک',
            'body' => $data['body'] ?? '',
            'sms_template_id' => $data['sms_template_id'] ?? null,
            'filters' => ! empty($data['all_active']) ? ['all_active' => true] : ['client_ids' => $data['client_ids']],
            'recipients_count' => $clients->count(),
        ]);

        $template = ! empty($data['sms_template_id']) ? SmsTemplate::find($data['sms_template_id']) : null;

        foreach ($clients as $client) {
            if (in_array($data['channel'], ['app', 'both'], true)) {
                InboxMessage::create([
                    'client_id' => $client->id,
                    'kind' => 'broadcast',
                    'broadcast_id' => $broadcast->id,
                    'sent_by_staff_id' => $staff->id,
                    'title' => $data['title'] ?? 'پیام روزانه کلینیک',
                    'body' => $data['body'] ?? '',
                    'show_as_popup' => (bool) ($data['show_as_popup'] ?? false),
                ]);
            }

            if (in_array($data['channel'], ['sms', 'both'], true) && $template) {
                $sms->sendTemplate(
                    mobile: $client->mobile,
                    templateName: $template->provider_name,
                    variables: ['name' => $client->first_name, 'fullname' => $client->full_name],
                    clientId: $client->id,
                );
            }
        }

        AuditLog::record($staff, 'broadcast.sent', $broadcast, null, ['count' => $clients->count()], $request->ip());

        return response()->json(['broadcast' => $broadcast], 201);
    }
}
