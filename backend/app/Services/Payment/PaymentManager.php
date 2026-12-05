<?php

namespace App\Services\Payment;

use App\Domain\Billing\Models\Setting;

class PaymentManager
{
    public function gateway(): PaymentGatewayInterface
    {
        $driver = (string) config('services.payment.driver', 'stub');
        $dbMerchant = (string) (Setting::getValue('payment.merchant_id') ?? '');
        $merchant = $dbMerchant !== '' ? $dbMerchant : (string) config('services.payment.merchant_id', '');
        $sandbox = (bool) config('services.payment.sandbox', true);

        if ($driver === 'zarinpal' && $merchant !== '') {
            return new ZarinpalPaymentGateway($merchant, $sandbox);
        }

        return new StubPaymentGateway;
    }
}
