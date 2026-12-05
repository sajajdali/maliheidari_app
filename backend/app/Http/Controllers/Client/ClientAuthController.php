<?php

namespace App\Http\Controllers\Client;

use App\Domain\Auth\Models\OtpCode;
use App\Domain\Billing\Models\Setting;
use App\Domain\Clients\Models\Client;
use App\Http\Controllers\Controller;
use App\Services\Sms\SmsManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ClientAuthController extends Controller
{
    public function requestOtp(Request $request, SmsManager $sms): JsonResponse
    {
        $data = $request->validate([
            'mobile' => ['required_without:phone', 'string', 'regex:/^09\d{9}$/'],
            'phone' => ['required_without:mobile', 'string', 'regex:/^09\d{9}$/'],
        ]);

        $mobile = $data['mobile'] ?? $data['phone'];
        $client = Client::where('mobile', $mobile)->first();

        if (! $client) {
            return response()->json([
                'known' => false,
                'clinic' => $this->clinicInfoPayload(),
            ]);
        }

        if ($client->status === 'blocked') {
            return response()->json([
                'known' => true,
                'blocked' => true,
                'message' => 'حساب کاربری شما غیرفعال شده است. لطفا با کلینیک تماس بگیرید.',
                'clinic' => $this->clinicInfoPayload(),
            ], 403);
        }

        $recent = OtpCode::where('mobile', $mobile)
            ->where('created_at', '>=', now()->subSeconds(30))
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if ($recent && app()->isProduction()) {
            return response()->json([
                'message' => 'کد تایید به تازگی ارسال شده است. لطفا کمی صبر کنید.',
                'retry_after' => 30,
            ], 429);
        }

        $isLocal = in_array(config('app.env'), ['local', 'testing'], true);
        $isStub = Setting::getValue('sms.provider', config('services.sms.driver', 'stub')) === 'stub'
            || ! app()->isProduction();

        $code = $isStub ? '1234' : (string) random_int(1000, 9999);

        OtpCode::create([
            'mobile' => $mobile,
            'code_hash' => Hash::make($code),
            // Encrypted staff-facing copy; never returned on client API (see LatestOtpPresenter).
            'code_display' => $code,
            'expires_at' => now()->addMinutes(2),
            'ip' => $request->ip(),
        ]);

        $sms->sendTemplate(
            mobile: $mobile,
            templateName: $sms->otpTemplateName(),
            variables: ['code' => $code],
            clientId: $client->id,
            bypassRestrictions: true,
        );

        return response()->json([
            'known' => true,
            'expires_in' => 120,
            'dev_code' => $isLocal ? $code : null,
        ]);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mobile' => ['required_without:phone', 'string', 'regex:/^09\d{9}$/'],
            'phone' => ['required_without:mobile', 'string', 'regex:/^09\d{9}$/'],
            'code' => ['required', 'string', 'size:4'],
        ]);

        $mobile = $data['mobile'] ?? $data['phone'];
        $otp = OtpCode::where('mobile', $mobile)
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if (! $otp || $otp->expires_at->isPast()) {
            return response()->json(['message' => 'کد تایید منقضی شده یا نامعتبر است.'], 422);
        }

        if ($otp->attempts >= 5) {
            return response()->json(['message' => 'تعداد تلاش‌های ناموفق بیش از حد مجاز است. مجددا درخواست کد دهید.'], 429);
        }

        if (! Hash::check($data['code'], $otp->code_hash)) {
            $otp->increment('attempts');

            return response()->json(['message' => 'کد تایید اشتباه است.'], 422);
        }

        $client = Client::where('mobile', $mobile)->first();
        if (! $client) {
            return response()->json(['message' => 'کاربر یافت نشد.'], 404);
        }

        $otp->update(['used_at' => now()]);
        $client->update(['last_seen_at' => now()]);

        $token = $client->createToken('client-pwa')->plainTextToken;

        return response()->json([
            'token' => $token,
            'client' => $this->serializeClient($client),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();

        return response()->json([
            'client' => $this->serializeClient($client),
            'clinic' => $this->clinicInfoPayload(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    public function clinicInfo(): JsonResponse
    {
        return response()->json($this->clinicInfoPayload());
    }

    private function serializeClient(Client $client): array
    {
        $active = $client->activeProgram()->first();
        $latest = $active ?? $client->latestProgram()->first();

        return [
            'id' => $client->id,
            'code' => $client->code,
            'first_name' => $client->first_name,
            'last_name' => $client->last_name,
            'full_name' => $client->full_name,
            'avatar_url' => $client->avatar_url,
            'mobile' => $client->mobile,
            'gender' => $client->gender,
            'status' => $client->status,
            'has_active_program' => $client->status === 'active' && (bool) $active,
            'height_cm' => $client->height_cm,
            'chat_enabled' => $client->chat_enabled,
            'program' => $latest ? [
                'id' => $latest->id,
                'status' => $latest->status,
                'goal' => $latest->goal,
                'starts_on' => $latest->starts_on->toDateString(),
                'ends_on' => $latest->ends_on->toDateString(),
                'daily_kcal' => $latest->daily_kcal,
                'protein_g' => $latest->protein_g,
                'carbs_g' => $latest->carbs_g,
                'fat_g' => $latest->fat_g,
                'fiber_g' => $latest->fiber_g,
            ] : null,
        ];
    }

    private function clinicInfoPayload(): array
    {
        $phones = \App\Support\ClinicPhones::list();

        return [
            'name' => Setting::getValue('clinic.name', config('services.clinic.name')),
            'phone' => Setting::getValue('clinic.phone', config('services.clinic.phone')),
            'phone_mobile' => Setting::getValue('clinic.phone_mobile', ''),
            'whatsapp' => Setting::getValue('clinic.whatsapp', ''),
            'phones' => $phones,
            'address' => Setting::getValue('clinic.address', config('services.clinic.address')),
            'instagram' => Setting::getValue('clinic.instagram', config('services.clinic.instagram')),
            'hours' => Setting::getValue('clinic.hours', 'شنبه تا چهارشنبه ۹ تا ۲۰'),
            'logo_url' => '/assets/heidari-diet-logo-leaf.webp?v=7',
            'manager_photo_url' => '/assets/ec0b5230fa33aa3af0511a1ea5aabcb8.jpg',
            'clinic_photo_url' => '/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg',
            'app_env' => config('app.env'),
        ];
    }
}
