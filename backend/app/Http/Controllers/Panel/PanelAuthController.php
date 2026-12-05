<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Staff\Models\AuditLog;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class PanelAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $staff = Staff::where('username', $data['username'])->first();

        if (! $staff) {
            return response()->json(['message' => 'نام کاربری یا رمز عبور اشتباه است.'], 422);
        }

        if (! $staff->is_active) {
            return response()->json(['message' => 'حساب کاربری غیرفعال است.'], 403);
        }

        if ($staff->locked_until && $staff->locked_until->isFuture()) {
            $minutes = max(1, (int) ceil(now()->diffInSeconds($staff->locked_until) / 60));

            return response()->json([
                'message' => "حساب شما به دلیل تلاش‌های ناموفق به مدت {$minutes} دقیقه قفل شده است.",
                'locked_until' => $staff->locked_until->toIso8601String(),
            ], 429);
        }

        if (! Hash::check($data['password'], $staff->password)) {
            $attempts = $staff->failed_logins + 1;
            $update = ['failed_logins' => $attempts];
            if ($attempts >= 5) {
                $update['locked_until'] = now()->addMinutes(15);
            }
            $staff->update($update);

            if ($attempts >= 5) {
                return response()->json([
                    'message' => 'پس از ۵ تلاش ناموفق، حساب شما به مدت ۱۵ دقیقه قفل شد.',
                ], 429);
            }

            return response()->json(['message' => 'نام کاربری یا رمز عبور اشتباه است.'], 422);
        }

        $staff->update([
            'failed_logins' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_seen_at' => now(),
        ]);

        AuditLog::record($staff, 'staff.login', $staff, null, null, $request->ip());

        $token = $staff->createToken('panel-web')->plainTextToken;

        return response()->json([
            'token' => $token,
            'staff' => $this->serializeStaff($staff),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();

        return response()->json(['staff' => $this->serializeStaff($staff)]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $staff->password)) {
            return response()->json(['message' => 'رمز عبور فعلی اشتباه است.'], 422);
        }

        $staff->update([
            'password' => Hash::make($data['new_password']),
            'must_change_password' => false,
        ]);

        AuditLog::record($staff, 'staff.change_password', $staff, null, null, $request->ip());

        return response()->json([
            'ok' => true,
            'staff' => $this->serializeStaff($staff->fresh()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    private function serializeStaff(Staff $staff): array
    {
        return [
            'id' => $staff->id,
            'name' => $staff->name,
            'username' => $staff->username,
            'mobile' => $staff->mobile,
            'is_owner' => $staff->is_owner,
            'is_active' => $staff->is_active,
            'must_change_password' => $staff->must_change_password,
            'roles' => $staff->getRoleNames()->values(),
            'permissions' => $staff->getAllPermissions()->pluck('name')->values(),
        ];
    }
}
