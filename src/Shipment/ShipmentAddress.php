<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Shipment;

/**
 * The sender or the recipient of a shipment. Give either a first and last name (a person) or a company name: Mondial
 * Relay ignores the company name when both are set.
 */
final readonly class ShipmentAddress
{
    public function __construct(
        public string $street,
        public string $postalCode,
        public string $city,
        public string $countryCode,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $company = null,
        public ?string $houseNumber = null,
        public ?string $additionalAddress = null,
        public ?string $phoneNumber = null,
        public ?string $email = null,
    ) {
    }
}
