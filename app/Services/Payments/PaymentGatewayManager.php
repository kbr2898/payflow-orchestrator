<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use InvalidArgumentException;

class PaymentGatewayManager
{
    public function driver(string $gateway): PaymentGatewayInterface
    {
        return match (strtolower($gateway)) {
            'razorpay' => new RazorpayGateway(),
            'cashfree' => new CashfreeGateway(),
            'phonepe' => new PhonePeGateway(),
            'zaakpay' => new ZaakpayGateway(),
            default => throw new InvalidArgumentException("Unsupported payment gateway: {$gateway}"),
        };
    }

    /** @return list<string> */
    public function supported(): array
    {
        return ['razorpay', 'cashfree', 'phonepe', 'zaakpay'];
    }
}
