<?php

namespace App\Services\Payment;

use Illuminate\Support\Str;

class StubPaymentGateway implements PaymentGatewayInterface
{
    public function requestPayment(int $amountToman, string $description, string $callbackUrl, ?string $mobile = null): array
    {
        $authority = 'STUB_'.strtoupper(Str::random(18));
        $sep = str_contains($callbackUrl, '?') ? '&' : '?';

        return [
            'ok' => true,
            'authority' => $authority,
            'redirect_url' => "{$callbackUrl}{$sep}Authority={$authority}&Status=OK",
            'error' => null,
        ];
    }

    public function verifyPayment(string $authority, int $amountToman): array
    {
        return [
            'ok' => true,
            'ref_id' => (string) random_int(10000000, 99999999),
            'card_pan' => '6037-99**-****-1234',
            'raw' => ['mode' => 'stub', 'authority' => $authority, 'amount_toman' => $amountToman],
            'error' => null,
        ];
    }

    public function gatewayName(): string
    {
        return 'stub';
    }
}
