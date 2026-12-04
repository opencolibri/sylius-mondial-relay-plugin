<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Client;

/**
 * A Mondial Relay pickup point ("Point Relais") as the web service returns it, trimmed of the space padding the
 * service adds to its fixed-width fields.
 */
final readonly class RelayPoint
{
    /**
     * @param string      $id             the relay point number ("Num"), unique within a country
     * @param string      $countryCode    ISO 3166-1 alpha-2
     * @param int|null    $distanceMeters distance from the searched location, null when looked up by id
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $street,
        public string $postalCode,
        public string $city,
        public string $countryCode,
        public ?string $latitude = null,
        public ?string $longitude = null,
        public ?int $distanceMeters = null,
    ) {
    }
}
