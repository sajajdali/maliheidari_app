<?php

namespace App\Services\Payment;

interface PaymentGatewayInterface
{
    /**
     * @return array{ok:bool, authority:?string, redirect_url:?string, error:?string}
     */
    public function requestPayment(int $amountToman, string $description, string $callbackUrl, ?string $mobile = null): array;

    /**
     * @return array{ok:bool, ref_id:?string, card_pan:?string, raw:array<string,mixed>, error:?string}
     */
    public function verifyPayment(string $authority, int $amountToman): array;

    public function gatewayName(): string;
}
