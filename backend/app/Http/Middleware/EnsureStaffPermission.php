<?php

namespace App\Http\Middleware;

use App\Domain\Staff\Models\Staff;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaffPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $staff = $request->user();
        if (! $staff instanceof Staff || ! $staff->is_active) {
            return response()->json(['message' => 'دسترسی غیرمجاز است.'], 401);
        }

        if ($staff->is_owner) {
            return $next($request);
        }

        foreach ($permissions as $permission) {
            if ($staff->can($permission)) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => 'شما مجوز انجام این عملیات را ندارید.',
            'required_permissions' => $permissions,
        ], 403);
    }
}
