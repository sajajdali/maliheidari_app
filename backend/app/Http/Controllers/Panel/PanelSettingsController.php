<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Billing\Models\Setting;
use App\Domain\Clients\Models\ClientFormField;
use App\Domain\Messaging\Models\SmsLog;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Programs\Models\MealType;
use App\Domain\Staff\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Services\AI\OpenAiPricing;
use App\Services\Sms\ShsmsClient;
use App\Services\Sms\SmsManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelSettingsController extends Controller
{
    public function index(): JsonResponse
    {
        $sandboxSetting = Setting::getValue('sms.sandbox');
        $sandbox = $sandboxSetting !== null
            ? filter_var($sandboxSetting, FILTER_VALIDATE_BOOLEAN)
            : (bool) config('services.sms.sandbox', true);

        $hasAiKey = Setting::hasSecret('ai.api_key') || trim((string) config('services.ai.api_key', '')) !== '';
        $hasSmsKey = Setting::hasSecret('sms.api_key') || trim((string) config('services.sms.api_key', '')) !== '';
        $socks = \App\Services\AI\AiSocksProxy::settingsSnapshot();

        return response()->json([
            'ai' => [
                'provider' => Setting::getValue('ai.provider', config('services.ai.driver', 'openai')),
                'base_url' => Setting::getValue('ai.base_url', config('services.ai.base_url', 'https://api.openai.com/v1')),
                'model_food' => Setting::getValue('ai.model_food', config('services.ai.model_food', 'gpt-4o-mini')),
                'model_inbody' => Setting::getValue('ai.model_inbody', config('services.ai.model_inbody', 'gpt-4o')),
                'has_api_key' => $hasAiKey,
                'models_catalog' => OpenAiPricing::catalog(),
                'socks_enabled' => $socks['enabled'],
                'socks_host' => $socks['host'],
                'socks_port' => $socks['port'],
                'socks_username' => $socks['username'],
                'has_socks_password' => $socks['has_password'],
            ],
            'sms' => [
                'provider' => Setting::getValue('sms.provider', config('services.sms.driver', 'shsms')),
                'endpoint' => Setting::getValue('sms.endpoint', config('services.sms.endpoint', 'https://shsms.ir/api/v1/sendms')),
                'text_template' => Setting::getValue('sms.text_template', config('services.sms.text_template', 'generic-text')),
                'otp_template' => Setting::getValue('sms.otp_template', config('services.sms.otp_template', 'app-otp')),
                'sandbox' => $sandbox,
                'unit_cost_toman' => (int) Setting::getValue('sms.unit_cost_toman', config('services.sms.unit_cost_toman', 120)),
                'has_api_key' => $hasSmsKey,
                'daily_cap' => (int) Setting::getValue('sms.daily_cap', 3),
                'window_from' => Setting::getValue('sms.window_from', '08:00'),
                'window_to' => Setting::getValue('sms.window_to', '22:00'),
            ],
            'clinic' => [
                'name' => Setting::getValue('clinic.name', config('services.clinic.name')),
                'phone' => Setting::getValue('clinic.phone', config('services.clinic.phone')),
                'phone_mobile' => Setting::getValue('clinic.phone_mobile', ''),
                'whatsapp' => Setting::getValue('clinic.whatsapp', ''),
                'phones' => \App\Support\ClinicPhones::list(),
                'address' => Setting::getValue('clinic.address', config('services.clinic.address')),
                'instagram' => Setting::getValue('clinic.instagram', config('services.clinic.instagram')),
                'hours' => Setting::getValue('clinic.hours', 'شنبه تا چهارشنبه ۹ تا ۲۰'),
            ],
            'sms_templates' => SmsTemplate::orderBy('id')->get(),
            'recent_sms_logs' => SmsLog::orderByDesc('id')->limit(20)->get(),
            'meal_types' => MealType::orderBy('position')->get(),
            'form_fields' => ClientFormField::orderBy('position')->get(),
        ]);
    }

    public function updateGroup(Request $request, string $group): JsonResponse
    {
        abort_unless(in_array($group, ['ai', 'sms', 'clinic', 'push'], true), 404);

        $staff = $request->user();
        $secretKeys = match ($group) {
            'ai' => ['api_key', 'socks_password'],
            'sms' => ['api_key'],
            default => [],
        };
        $ignoredKeys = ['models_catalog'];

        foreach ($request->all() as $key => $val) {
            if (! is_string($key) || str_starts_with($key, 'has_') || in_array($key, $ignoredKeys, true)) {
                continue;
            }
            if (in_array($key, $secretKeys, true)) {
                if (is_string($val) && trim($val) !== '') {
                    Setting::setValue("{$group}.{$key}", trim($val), true, $staff->id);
                }

                continue;
            }
            if ($group === 'ai' && $key === 'socks_enabled') {
                Setting::setValue('ai.socks_enabled', filter_var($val, FILTER_VALIDATE_BOOLEAN), false, $staff->id);

                continue;
            }
            if ($group === 'push') {
                if (in_array($key, ['enabled', 'use_proxy'], true)) {
                    Setting::setValue("push.{$key}", filter_var($val, FILTER_VALIDATE_BOOLEAN), false, $staff->id);
                }

                continue;
            }
            if ($group === 'ai' && $key === 'socks_port') {
                $port = is_numeric($val) ? (int) $val : 0;
                Setting::setValue('ai.socks_port', $port > 0 ? $port : null, false, $staff->id);

                continue;
            }
            if ($group === 'sms' && $key === 'otp_template') {
                $name = trim(ShsmsClient::stripBidiIsolates(is_string($val) ? $val : ''));
                Setting::setValue('sms.otp_template', $name !== '' ? $name : 'app-otp', false, $staff->id);

                continue;
            }
            Setting::setValue("{$group}.{$key}", $val, false, $staff->id);
        }

        AuditLog::record($staff, "settings.updated.{$group}", null, null, null, $request->ip());

        return response()->json(['ok' => true]);
    }

    public function storeSmsTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider_name' => ['required', 'string', 'max:80', 'unique:sms_templates,provider_name'],
            'title' => ['required', 'string', 'max:120'],
            'params_map' => ['required', 'array'],
            'preview_text' => ['required', 'string', 'max:500'],
            'status' => ['nullable', 'in:approved,pending'],
        ]);

        $data['provider_name'] = trim(ShsmsClient::stripBidiIsolates($data['provider_name']));
        $data['preview_text'] = ShsmsClient::stripBidiIsolates($data['preview_text']);

        $tpl = SmsTemplate::create($data);

        return response()->json(['template' => $tpl], 201);
    }

    public function updateSmsTemplate(Request $request, SmsTemplate $smsTemplate): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:120'],
            'provider_name' => ['sometimes', 'string', 'max:80'],
            'params_map' => ['sometimes', 'array'],
            'preview_text' => ['sometimes', 'string', 'max:500'],
            'status' => ['sometimes', 'in:approved,pending'],
        ]);

        if (isset($data['provider_name'])) {
            $data['provider_name'] = trim(ShsmsClient::stripBidiIsolates($data['provider_name']));
        }
        if (isset($data['preview_text'])) {
            $data['preview_text'] = ShsmsClient::stripBidiIsolates($data['preview_text']);
        }

        $smsTemplate->update($data);

        return response()->json(['template' => $smsTemplate->fresh()]);
    }

    public function testSms(Request $request, SmsManager $sms): JsonResponse
    {
        $data = $request->validate([
            'mobile' => ['required', 'string', 'max:30'],
            'template_id' => ['nullable', 'integer', 'exists:sms_templates,id'],
            'params' => ['nullable', 'array'],
        ]);

        $normalized = ShsmsClient::normalizeMobile($data['mobile']);
        if ($normalized === null) {
            return response()->json([
                'message' => 'شماره موبایل معتبر نیست. فرمت صحیح: 09123456789',
            ], 422);
        }

        $otpTemplateName = $sms->otpTemplateName();
        $tpl = ! empty($data['template_id'])
            ? SmsTemplate::find($data['template_id'])
            : SmsTemplate::where('provider_name', $otpTemplateName)->first();

        if (! $tpl) {
            return response()->json([
                'message' => ! empty($data['template_id'])
                    ? 'الگوی پیامک انتخاب‌شده پیدا نشد.'
                    : 'الگوی OTP ورود «'.$otpTemplateName.'» در سیستم ثبت نشده است. نام الگو را در تنظیمات پیامک یا فهرست الگوها بررسی کنید.',
            ], 404);
        }

        $log = $sms->sendTemplate(
            mobile: $normalized,
            templateName: $tpl->provider_name,
            variables: $data['params'] ?? [
                'name' => 'مراجع تست',
                'code' => '1234',
                'days' => '30',
                'meal' => 'ناهار',
                'percent' => '15',
                'message' => 'پیامک آزمایشی Heidari Diet',
            ],
            bypassRestrictions: true,
        );

        if ($log->status !== 'sent' && $log->status !== 'delivered' && $log->status !== 'queued') {
            return response()->json([
                'message' => $this->humanizeSmsFailure($log, $tpl->provider_name),
                'log' => $log,
            ], 422);
        }

        return response()->json([
            'message' => $log->is_sandbox
                ? 'پیامک آزمایشی در حالت Sandbox ثبت شد (ارسال واقعی انجام نشد).'
                : 'پیامک آزمایشی ارسال شد.',
            'log' => $log,
        ]);
    }

    private function humanizeSmsFailure(SmsLog $log, string $templateName): string
    {
        $error = (string) ($log->error ?? '');

        if ($error === 'missing_shsms_api_token' || str_contains($error, 'missing_shsms_api_token')) {
            return 'کلید API سرویس پیامک تنظیم نشده است. در تنظیمات → پیامک، کلید SHSMS را وارد کنید.';
        }

        if ($error === 'invalid_mobile_number') {
            return 'شماره موبایل معتبر نیست. فرمت صحیح: 09123456789';
        }

        if ($log->http_status === 401 || $log->http_status === 403) {
            return 'احراز هویت SHSMS ناموفق بود. کلید API را در پنل shsms.ir بررسی و دوباره در تنظیمات ذخیره کنید.';
        }

        if ($log->http_status === 409 || str_contains($error, 'تأییدشده پیدا نشد') || str_contains($error, 'تاییدشده پیدا نشد')) {
            return 'الگوی «'.$templateName.'» در پنل shsms.ir وجود ندارد یا هنوز تأیید نشده است. '
                .'نام الگو باید دقیقاً همین باشد؛ متن را با %param1% بسازید، منتظر تأیید اپراتور بمانید، سپس دوباره تست کنید.';
        }

        if ($error !== '') {
            return 'ارسال پیامک ناموفق بود: '.$error;
        }

        return 'ارسال پیامک ناموفق بود. وضعیت: '.(string) $log->status;
    }

    public function storeMealType(Request $request): JsonResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:40', 'unique:meal_types,slug'],
            'name' => ['required', 'string', 'max:80'],
            'window_start' => ['nullable', 'string', 'max:5'],
            'window_end' => ['nullable', 'string', 'max:5'],
            'remind_after_min' => ['nullable', 'integer', 'min:0', 'max:240'],
            'position' => ['nullable', 'integer'],
        ]);

        $mealType = MealType::create($data);

        return response()->json(['meal_type' => $mealType], 201);
    }

    public function updateMealType(Request $request, MealType $mealType): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'window_start' => ['nullable', 'string', 'max:5'],
            'window_end' => ['nullable', 'string', 'max:5'],
            'remind_after_min' => ['nullable', 'integer', 'min:0', 'max:240'],
            'position' => ['nullable', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $mealType->update($data);

        return response()->json(['meal_type' => $mealType->fresh()]);
    }

    public function storeFormField(Request $request): JsonResponse
    {
        $data = $request->validate([
            'field_key' => ['required', 'string', 'max:50', 'unique:client_form_fields,field_key'],
            'label' => ['required', 'string', 'max:80'],
            'is_visible' => ['sometimes', 'boolean'],
            'is_required' => ['sometimes', 'boolean'],
            'position' => ['nullable', 'integer'],
        ]);

        $field = ClientFormField::create($data);

        return response()->json(['field' => $field], 201);
    }

    public function updateFormField(Request $request, ClientFormField $field): JsonResponse
    {
        $data = $request->validate([
            'label' => ['sometimes', 'string', 'max:80'],
            'is_visible' => ['sometimes', 'boolean'],
            'is_required' => ['sometimes', 'boolean'],
            'position' => ['nullable', 'integer'],
        ]);

        $field->update($data);

        return response()->json(['field' => $field->fresh()]);
    }
}
