<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Shipment;

use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;

/**
 * Registers shipments with Mondial Relay and downloads their labels (API v2, "Connect").
 */
interface ShipmentClientInterface
{
    /**
     * @throws MondialRelayException when Mondial Relay cannot be reached or refuses the shipment
     */
    public function createShipment(ShipmentRequest $request): CreatedShipment;

    /**
     * @return string the PDF of the label
     *
     * @throws MondialRelayException when the label cannot be downloaded
     */
    public function downloadLabel(CreatedShipment $shipment): string;
}
