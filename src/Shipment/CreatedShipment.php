<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Shipment;

/**
 * A shipment Mondial Relay registered: its number tracks the parcel, its label is a PDF to download.
 */
final readonly class CreatedShipment
{
    public function __construct(
        public string $number,
        public string $labelUrl,
    ) {
    }
}
