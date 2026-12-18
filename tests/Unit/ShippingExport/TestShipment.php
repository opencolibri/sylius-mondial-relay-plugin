<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit\ShippingExport;

use Setono\SyliusPickupPointPlugin\Model\PickupPointAwareInterface;
use Setono\SyliusPickupPointPlugin\Model\PickupPointAwareTrait;
use Sylius\Component\Core\Model\Shipment;

/**
 * A shipment with the pickup point of the Setono plugin, and a weight set directly instead of from its units.
 */
final class TestShipment extends Shipment implements PickupPointAwareInterface
{
    use PickupPointAwareTrait;

    public float $weight = 0.0;

    public function getShippingWeight(): float
    {
        return $this->weight;
    }
}
