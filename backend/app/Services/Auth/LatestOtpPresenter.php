<?php

namespace App\Services\Auth;

use App\Domain\Auth\Models\OtpCode;

/**
 * Panel-only OTP visibility.
 *
 * Security approach:
 * - Verification still uses bcrypt `code_hash` (irreversible).
 * - Staff workflow needs the real digits, so we also store `code_display`
 *   encrypted at rest via Laravel's `encrypted` cast (APP_KEY).
 * - This presenter is only called from panel controllers under auth:staff.
 * - Client auth/API responses never include code_display (local env may still
 *   return the existing short-lived `dev_code` for developer convenience).
 */
class LatestOtpPresenter
{
    public static function forMobile(?string $mobile): ?array
    {
        if (! $mobile) {
            return null;
        }

        /** @var OtpCode|null $otp */
        $otp = OtpCode::where('mobile', $mobile)->latest('id')->first();
        if (! $otp) {
            return null;
        }

        $now = now();
        $expiresAt = $otp->expires_at;
        $remaining = $expiresAt ? max(0, (int) $now->diffInSeconds($expiresAt, false)) : 0;

        if ($otp->used_at) {
            $status = 'used';
        } elseif (! $expiresAt || $expiresAt->isPast()) {
            $status = 'expired';
        } else {
            $status = 'valid';
        }

        $code = null;
        try {
            $code = $otp->code_display ?: null;
        } catch (\Throwable) {
            $code = null;
        }

        return [
            'id' => $otp->id,
            'code' => $code,
            'status' => $status,
            'expires_at' => $expiresAt?->toIso8601String(),
            'expires_in_seconds' => $status === 'valid' ? $remaining : 0,
            'created_at' => $otp->created_at?->toIso8601String(),
            'used_at' => $otp->used_at?->toIso8601String(),
            'attempts' => (int) $otp->attempts,
        ];
    }
}
