<?php

namespace App\Http\Middleware;

use App\Domain\Clients\Models\Client;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof Client) {
            return response()->json(['message' => 'احراز هویت مراجع الزامی است.'], 401);
        }

        if ($user->status === 'blocked') {
            return response()->json([
                'message' => 'حساب کاربری شما غیرفعال شده است. لطفا با کلینیک تماس بگیرید.',
                'code' => 'account_blocked',
            ], 403);
        }

        $active = $user->activeProgram()->first();
        if ($user->status !== 'active' || ! $active) {
            return response()->json([
                'message' => 'دوره شما به پایان رسیده است. برای ادامه، دوره جدید را تمدید کنید.',
                'code' => 'subscription_expired',
                'status' => $user->status,
            ], 402);
        }

        return $next($request);
    }
}
