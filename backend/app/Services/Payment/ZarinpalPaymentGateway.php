<?php

namespace App\Services\Payment;

use Illuminate\Support\Facades\Http;

class ZarinpalPaymentGateway implements PaymentGatewayInterface
{
    public function __construct(
        private readonly string $merchantId,
        private readonly bool $sandbox = true,
    ) {}

    public function requestPayment(int $amountToman, string $description, string $callbackUrl, ?string $mobile = null): array
    {
        $base = $this->sandbox ? 'https://sandbox.zarinpal.com' : 'https://payment.zarinpal.com';
        $res = Http::timeout(20)->post("{$base}/pg/v4/payment/request.json", [
            'merchant_id' => $this->merchantId,
            'amount' => $amountToman * 10, // Rials
            'description' => $description,
            'callback_url' => $callbackUrl,
            'metadata' => array_filter(['mobile' => $mobile]),
        ]);

        $data = $res->json('data') ?? [];
        if (($data['code'] ?? 0) === 100 && ! empty($data['authority'])) {
            return [
                'ok' => true,
                'authority' => (string) $data['authority'],
                'redirect_url' => "{$base}/pg/StartPay/{$data['authority']}",
                'error' => null,
            ];
        }

        return ['ok' => false, 'authority' => null, 'redirect_url' => null, 'error' => $res->body()];
    }

    public function verifyPayment(string $authority, int $amountToman): array
    {
        $base = $this->sandbox ? 'https://sandbox.zarinpal.com' : 'https://payment.zarinpal.com';
        $res = Http::timeout(20)->post("{$base}/pg/v4/payment/verify.json", [
            'merchant_id' => $this->merchantId,
            'amount' => $amountToman * 10,
            'authority' => $authority,
        ]);

        $data = $res->json('data') ?? [];
        $code = (int) ($data['code'] ?? 0);

        if ($code === 100 || $code === 101) {
            return [
                'ok' => true,
                'ref_id' => (string) ($data['ref_id'] ?? ''),
                'card_pan' => $data['card_pan'] ?? null,
                'raw' => $res->json() ?? [],
                'error' => null,
            ];
        }

        return ['ok' => false, 'ref_id' => null, 'card_pan' => null, 'raw' => $res->json() ?? [], 'error' => 'verify_failed'];
    }

    public function gatewayName(): string
    {
        return 'zarinpal';
    }
}
