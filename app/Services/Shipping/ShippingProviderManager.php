<?php

namespace App\Services\Shipping;

use App\Contracts\ShippingProviderInterface;
use InvalidArgumentException;

class ShippingProviderManager
{
    public function driver(string $provider): ShippingProviderInterface
    {
        return match (strtolower($provider)) {
            'shiprocket' => new ShiprocketProvider(),
            'ekart' => new EkartProvider(),
            default => throw new InvalidArgumentException("Unsupported shipping provider: {$provider}"),
        };
    }

    /** @return list<string> */
    public function supported(): array
    {
        return ['shiprocket', 'ekart'];
    }
}
