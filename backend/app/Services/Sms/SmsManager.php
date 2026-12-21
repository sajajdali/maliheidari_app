<?php

namespace App\Services\Sms;

use App\Domain\Billing\Models\Setting;
use App\Domain\Messaging\Models\SmsLog;
use App\Domain\Messaging\Models\SmsTemplate;
use Carbon\Carbon;

class SmsManager
{
    /**
     * Configured SHSMS pattern key for client login OTP (panel: تنظیمات → پیامک).
     * Defaults to `app-otp`; staff can change without a code deploy.
     */
    public function otpTemplateName(): string
    {
        $configured = trim((string) (Setting::getValue('sms.otp_template') ?: ''));
        if ($configured !== '') {
            return $configured;
        }

        return (string) config('services.sms.otp_template', 'app-otp');
    }

    public function client(): SmsClientInterface
    {
        $provider = (string) (Setting::getValue('sms.provider') ?: config('services.sms.driver', 'shsms'));
        $dbKey = (string) (Setting::getValue('sms.api_key') ?? '');
        $apiToken = $dbKey !== '' ? $dbKey : (string) config('services.sms.api_key', '');
        $endpoint = (string) (Setting::getValue('sms.endpoint') ?: config('services.sms.endpoint', 'https://shsms.ir/api/v1/sendms'));

        $sandboxSetting = Setting::getValue('sms.sandbox');
        $sandbox = $sandboxSetting !== null
            ? filter_var($sandboxSetting, FILTER_VALIDATE_BOOLEAN)
            : (bool) config('services.sms.sandbox', true);

        if ($provider === 'shsms') {
            return new ShsmsClient($apiToken, $endpoint, $sandbox);
        }

        return new StubSmsClient;
    }

    /**
     * Send strictly via an approved SHSMS template.
     * Enforces daily cap & allowed send window unless $bypassRestrictions (OTP / activation / test).
     *
     * @param  array<string,string>|array<int,string>  $variables
     */
    public function sendTemplate(
        string $mobile,
        string $templateName,
        array $variables,
        ?int $clientId = null,
        bool $bypassRestrictions = false,
    ): SmsLog {
        $template = SmsTemplate::query()->where('provider_name', $templateName)->first();
        $positionalParams = $this->mapPositionalParams($template, $variables);
        $renderedText = $this->renderPreview($template, $positionalParams, $variables);
        $segments = ShsmsClient::estimateSegments($renderedText);
        $unitCost = (int) (Setting::getValue('sms.unit_cost_toman') ?: config('services.sms.unit_cost_toman', 120));
        $costToman = $segments * max(0, $unitCost);

        $normalized = ShsmsClient::normalizeMobile($mobile);
        $targetMobile = $normalized ?? $mobile;
        $provider = $this->client()->providerName();

        // Never send an SMS with blank placeholders (e.g. «عزیز،  روز است…»): log it as failed instead.
        if ($template && count($positionalParams) > 0 && in_array('', array_map('trim', $positionalParams), true)) {
            return SmsLog::create([
                'client_id' => $clientId,
                'mobile' => mb_substr($normalized ?? $mobile, 0, 15),
                'provider' => $provider,
                'sms_template_id' => $template->id,
                'template_name' => $templateName,
                'params' => $positionalParams,
                'segments' => $segments,
                'cost_toman' => 0,
                'status' => 'failed',
                'error' => 'missing_params',
            ]);
        }

        if ($normalized === null) {
            return SmsLog::create([
                'client_id' => $clientId,
                'mobile' => mb_substr($mobile, 0, 15),
                'provider' => $provider,
                'sms_template_id' => $template?->id,
                'template_name' => $templateName,
                'params' => $positionalParams,
                'segments' => $segments,
                'cost_toman' => 0,
                'status' => 'failed',
                'is_sandbox' => false,
                'error' => 'invalid_mobile_number',
            ]);
        }

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $nowLocal = now($tz);

        if (! $bypassRestrictions) {
            $dailyCap = (int) Setting::getValue('sms.daily_cap', 3);
            $otpTemplate = $this->otpTemplateName();
            $sentToday = SmsLog::query()
                ->where('mobile', $targetMobile)
                ->whereIn('status', ['sent', 'delivered', 'queued'])
                ->where('template_name', '!=', $otpTemplate)
                ->whereDate('created_at', $nowLocal->toDateString())
                ->count();

            if ($dailyCap > 0 && $sentToday >= $dailyCap) {
                return SmsLog::create([
                    'client_id' => $clientId,
                    'mobile' => $targetMobile,
                    'provider' => $provider,
                    'sms_template_id' => $template?->id,
                    'template_name' => $templateName,
                    'params' => $positionalParams,
                    'segments' => $segments,
                    'cost_toman' => 0,
                    'status' => 'failed',
                    'error' => 'daily_cap_exceeded',
                ]);
            }

            $windowFrom = (string) Setting::getValue('sms.window_from', '08:00');
            $windowTo = (string) Setting::getValue('sms.window_to', '22:00');
            $currentHm = $nowLocal->format('H:i');

            if ($currentHm < $windowFrom || $currentHm > $windowTo) {
                $heldUntil = $currentHm > $windowTo
                    ? $nowLocal->copy()->addDay()->setTimeFromTimeString($windowFrom)->utc()
                    : $nowLocal->copy()->setTimeFromTimeString($windowFrom)->utc();

                return SmsLog::create([
                    'client_id' => $clientId,
                    'mobile' => $targetMobile,
                    'provider' => $provider,
                    'sms_template_id' => $template?->id,
                    'template_name' => $templateName,
                    'params' => $positionalParams,
                    'segments' => $segments,
                    'cost_toman' => $costToman,
                    'status' => 'held',
                    'held_until' => $heldUntil,
                ]);
            }
        }

        $log = SmsLog::create([
            'client_id' => $clientId,
            'mobile' => $targetMobile,
            'provider' => $provider,
            'sms_template_id' => $template?->id,
            'template_name' => $templateName,
            'params' => $positionalParams,
            'segments' => $segments,
            'cost_toman' => $costToman,
            'status' => 'queued',
        ]);

        return $this->dispatchLog($log);
    }

    /**
     * Free-text fallback using SHSMS_TEXT_TEMPLATE with a single %param1% parameter.
     */
    public function sendText(string $mobile, string $message, ?int $clientId = null, bool $bypassRestrictions = false): SmsLog
    {
        $textTemplate = (string) (Setting::getValue('sms.text_template') ?: config('services.sms.text_template', 'generic-text'));

        return $this->sendTemplate(
            mobile: $mobile,
            templateName: $textTemplate,
            variables: ['message' => $message],
            clientId: $clientId,
            bypassRestrictions: $bypassRestrictions,
        );
    }

    public function dispatchLog(SmsLog $log): SmsLog
    {
        $params = is_array($log->params) ? array_values($log->params) : [];
        $result = $this->client()->sendPattern($log->mobile, $log->template_name, $params);

        $log->update([
            'provider' => $result['provider'],
            'status' => $result['ok'] ? 'sent' : 'failed',
            'is_sandbox' => $result['is_sandbox'],
            'provider_id' => $result['provider_id'],
            'http_status' => $result['http_status'],
            'request_payload' => $result['request_payload'],
            'cost_toman' => $result['ok'] ? $log->cost_toman : 0,
            'error' => $result['error'],
            'sent_at' => $result['ok'] ? Carbon::now() : null,
        ]);

        return $log->fresh();
    }

    /**
     * Map semantic variable values to 0-indexed positional array matching SHSMS %param1%, %param2%, ...
     * Preserves empty strings in place so positional indices never shift.
     *
     * @param  array<string|int, mixed>  $variables
     * @return array<int, string>
     */
    private function mapPositionalParams(?SmsTemplate $template, array $variables): array
    {
        if (array_is_list($variables)) {
            return array_map(fn ($v) => ShsmsClient::stripBidiIsolates((string) ($v ?? '')), $variables);
        }

        if ($template && is_array($template->params_map) && count($template->params_map) > 0) {
            $ordered = [];
            // params_map is either [{token, var}, …] (seeded) or ["name", "days"] (saved from the panel)
            $aliases = ['fullname' => ['fullname', 'full_name', 'name'], 'name' => ['name', 'first_name', 'fullname']];
            foreach ($template->params_map as $entry) {
                $var = is_array($entry) ? (string) ($entry['var'] ?? '') : (string) $entry;
                $val = '';
                foreach ($aliases[$var] ?? [$var] as $key) {
                    if ($key !== '' && isset($variables[$key]) && trim((string) $variables[$key]) !== '') {
                        $val = $variables[$key];
                        break;
                    }
                }
                $ordered[] = ShsmsClient::stripBidiIsolates((string) ($val ?? ''));
            }

            return $ordered;
        }

        return array_values(array_map(fn ($v) => ShsmsClient::stripBidiIsolates((string) ($v ?? '')), $variables));
    }

    /**
     * @param  array<int, string>  $positionalParams
     * @param  array<string|int, mixed>  $variables
     */
    private function renderPreview(?SmsTemplate $template, array $positionalParams, array $variables): string
    {
        if (! $template || trim((string) $template->preview_text) === '') {
            return implode(' ', $positionalParams);
        }

        $text = ShsmsClient::stripBidiIsolates((string) $template->preview_text);
        foreach ($positionalParams as $index => $val) {
            $n = $index + 1;
            $text = str_replace("%param{$n}%", $val, $text);
        }
        foreach ($variables as $k => $v) {
            if (is_string($k)) {
                $text = str_replace("{{$k}}", (string) ($v ?? ''), $text);
            }
        }

        return $text;
    }
}
