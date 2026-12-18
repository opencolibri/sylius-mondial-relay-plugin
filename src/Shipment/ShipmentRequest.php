<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Shipment;

/**
 * One parcel to ship with Mondial Relay, dropped off by the merchant ("CCC" collection).
 */
final readonly class ShipmentRequest
{
    /** Delivery to a relay point ("Point Relais"): needs the number of the point. */
    public const DELIVERY_RELAY_POINT = '24R';

    /** Home delivery: needs the phone number of the recipient. */
    public const DELIVERY_HOME = 'HOM';

    public const LABEL_FORMATS = ['10x15', 'A4', 'A5'];

    /**
     * @param string      $deliveryMode one of the DELIVERY_* constants
     * @param string|null $relayPointId the number of the relay point ("066974"), for a relay point delivery
     * @param int         $weightGrams  the weight of the parcel, at least 10 grams
     * @param string      $culture      the language of the label and of the error messages ("fr-FR")
     * @param string      $labelFormat  one of LABEL_FORMATS
     * @param string|null $relayPointCountryCode the country of the relay point, when it is not the recipient's
     */
    public function __construct(
        public ShipmentAddress $sender,
        public ShipmentAddress $recipient,
        public string $deliveryMode,
        public ?string $relayPointId,
        public int $weightGrams,
        public ?string $orderNumber = null,
        public ?string $content = null,
        public string $culture = 'fr-FR',
        public string $labelFormat = '10x15',
        public ?string $relayPointCountryCode = null,
    ) {
        if (self::DELIVERY_RELAY_POINT === $deliveryMode && (null === $relayPointId || '' === $relayPointId)) {
            throw new \InvalidArgumentException('A relay point delivery needs the number of the relay point.');
        }

        if (!\in_array($labelFormat, self::LABEL_FORMATS, true)) {
            throw new \InvalidArgumentException(\sprintf('The label format "%s" is not one of %s.', $labelFormat, implode(', ', self::LABEL_FORMATS)));
        }
    }
}
