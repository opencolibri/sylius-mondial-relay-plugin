<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Client;

use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;

interface MondialRelayClientInterface
{
    /**
     * Returns the relay points nearest to a postal code, ordered by distance.
     *
     * @return list<RelayPoint>
     *
     * @throws MondialRelayException when the web service rejects the request or cannot be reached
     */
    public function searchRelayPoints(string $postalCode, string $countryCode, ?string $city = null, int $limit = 10): array;

    /**
     * Returns one relay point by its number, or null when the country has no such point.
     *
     * @throws MondialRelayException when the web service rejects the request or cannot be reached
     */
    public function findRelayPoint(string $id, string $countryCode): ?RelayPoint;
}
