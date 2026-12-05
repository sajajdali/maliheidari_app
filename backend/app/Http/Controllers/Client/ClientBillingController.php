<?php

namespace App\Http\Controllers\Client;

use App\Domain\Billing\Models\Order;
use App\Domain\Billing\Models\Payment;
use App\Domain\Clients\Models\Client;
use App\Domain\Programs\Models\Package;
use App\Domain\Programs\Services\ProgramActivator;
use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClientBillingController extends Controller
{
    public function packages(): JsonResponse
    {
        $packages = Package::where('is_active', true)
            ->where('show_in_renew', true)
            ->orderBy('position')
            ->get();

        return response()->json(['packages' => $packages]);
    }

    public function createOrder(Request $request, PaymentManager $payments): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $data = $request->validate([
            'package_id' => ['required', 'integer', 'exists:packages,id'],
            'gateway' => ['nullable', 'in:zarinpal,stub'],
        ]);

        $package = Package::where('id', $data['package_id'])->where('is_active', true)->firstOrFail();
        $payable = (int) ($package->discount_price_toman ?? $package->price_toman);

        $order = Order::create([
            'client_id' => $client->id,
            'package_id' => $package->id,
            'amount_toman' => $payable,
            'discount_toman' => max(0, (int) $package->price_toman - $payable),
            'kind' => 'renew',
            'status' => 'pending',
        ]);

        $gateway = $payments->gateway();
        $callbackUrl = url('/client/v1/payments/callback/'.$gateway->gatewayName().'?order_id='.$order->id);
        $init = $gateway->requestPayment(
            amountToman: (int) $order->amount_toman,
            description: 'تمدید دوره کلینیک لاغری حیدری — '.$package->name,
            callbackUrl: $callbackUrl,
            mobile: $client->mobile
        );

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => $gateway->gatewayName(),
            'authority' => $init['authority'],
            'status' => 'init',
        ]);

        return response()->json([
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'authority' => $init['authority'],
            'gateway' => $gateway->gatewayName(),
            'redirect_url' => $init['redirect_url'],
            'amount_toman' => $order->amount_toman,
        ], 201);
    }

    public function callback(Request $request, string $gateway, PaymentManager $payments, ProgramActivator $activator): JsonResponse
    {
        $authority = (string) ($request->query('Authority') ?: $request->input('authority', ''));
        $statusParam = (string) ($request->query('Status') ?: $request->input('status', 'OK'));

        $payment = Payment::with('order.client', 'order.package')
            ->where('authority', $authority)
            ->firstOrFail();

        $order = $payment->order;

        if ($order->status === 'paid' && $payment->status === 'verified') {
            return response()->json([
                'ok' => true,
                'paid' => true,
                'idempotent' => true,
                'order_id' => $order->id,
                'program_id' => $order->program_id,
                'ref_id' => $payment->ref_id,
            ]);
        }

        if (strtoupper($statusParam) !== 'OK') {
            $payment->update(['status' => 'failed', 'raw_callback' => $request->all()]);
            $order->update(['status' => 'failed']);

            return response()->json(['ok' => false, 'message' => 'پرداخت توسط کاربر لغو شد.'], 422);
        }

        $gw = $payments->gateway($payment->gateway);
        $result = $gw->verifyPayment($authority, (int) $order->amount_toman);

        if (! $result['ok']) {
            $payment->update(['status' => 'failed', 'raw_callback' => $result['raw']]);
            $order->update(['status' => 'failed']);

            return response()->json(['ok' => false, 'message' => 'تایید پرداخت ناموفق بود.'], 422);
        }

        $program = DB::transaction(function () use ($order, $payment, $result, $activator) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();
            if ($lockedOrder->status === 'paid' && $lockedOrder->program_id) {
                return $lockedOrder->program;
            }

            $payment->update([
                'status' => 'verified',
                'ref_id' => $result['ref_id'],
                'card_pan' => $result['card_pan'],
                'raw_callback' => $result['raw'],
                'paid_at' => now(),
            ]);

            $lockedOrder->update(['status' => 'paid']);

            $prog = $activator->renewFromPackage($lockedOrder->client, $lockedOrder->package, $lockedOrder->id);
            $lockedOrder->update(['program_id' => $prog->id]);

            return $prog;
        });

        return response()->json([
            'ok' => true,
            'paid' => true,
            'order_id' => $order->id,
            'program_id' => $program->id,
            'starts_on' => $program->starts_on->toDateString(),
            'ends_on' => $program->ends_on->toDateString(),
            'ref_id' => $payment->fresh()->ref_id,
        ]);
    }
}
