<?php

namespace App\Console\Commands;

use App\Domain\Billing\Models\Payment;
use App\Domain\Programs\Services\ProgramActivator;
use App\Services\Payment\PaymentManager;
use Illuminate\Console\Command;

class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Verify pending gateway payments older than 10 minutes';

    public function handle(PaymentManager $payments, ProgramActivator $activator): int
    {
        $gateway = $payments->gateway();
        $pending = Payment::with('order.client', 'order.package')
            ->where('status', 'init')
            ->where('created_at', '<=', now()->subMinutes(10))
            ->where('created_at', '>=', now()->subHours(24))
            ->get();

        $verified = 0;
        foreach ($pending as $payment) {
            $order = $payment->order;
            if (! $order || $order->status === 'paid') {
                continue;
            }
            $res = $gateway->verifyPayment($payment->authority, (int) $order->amount_toman);
            if ($res['ok']) {
                $payment->update([
                    'status' => 'verified',
                    'ref_id' => $res['ref_id'],
                    'card_pan' => $res['card_pan'],
                    'raw_callback' => $res['raw'],
                    'paid_at' => now(),
                ]);
                $order->update(['status' => 'paid']);
                if ($order->client && $order->package && ! $order->program_id) {
                    $prog = $activator->renewFromPackage($order->client, $order->package, $order->id);
                    $order->update(['program_id' => $prog->id]);
                }
                $verified++;
            }
        }

        $this->info("Reconciled {$verified} pending payments.");

        return self::SUCCESS;
    }
}
