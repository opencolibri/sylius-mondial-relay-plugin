<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Provider;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\Client\RelayPoint;
use Setono\SyliusPickupPointPlugin\DTO\Address;
use Setono\SyliusPickupPointPlugin\DTO\PickupPoint;
use Setono\SyliusPickupPointPlugin\Provider\Provider;

/**
 * Mondial Relay pickup points for the Setono pickup point plugin. Registered under the "mondial_relay" code by
 * this plugin's extension (tag "setono_sylius_pickup_point.provider"), so a shipping method only has to select it
 * as its pickup point provider.
 */
final class MondialRelayProvider extends Provider
{
    public const CODE = 'mondial_relay';

    public const NAME = 'Mondial Relay';

    public function __construct(
        private readonly MondialRelayClientInterface $client,
        private readonly int $limit = 10,
    ) {
    }

    public function findPickupPoints(Address $address): array
    {
        if (null === $address->postalCode || '' === trim($address->postalCode)
            || null === $address->countryCode || '' === $address->countryCode) {
            return [];
        }

        $pickupPoints = [];
        foreach ($this->client->searchRelayPoints($address->postalCode, $address->countryCode, $address->city, $this->limit) as $relayPoint) {
            $pickupPoints[] = $this->transform($relayPoint);
        }

        return $pickupPoints;
    }

    public function findPickupPoint(string $id, array $metadata = []): ?PickupPoint
    {
        $country = $metadata['country'] ?? null;
        if (!\is_string($country) || '' === $country) {
            // A relay point number is only unique within a country.
            return null;
        }

        $relayPoint = $this->client->findRelayPoint($id, $country);

        return null === $relayPoint ? null : $this->transform($relayPoint);
    }

    private function transform(RelayPoint $relayPoint): PickupPoint
    {
        $pickupPoint = new PickupPoint();
        $pickupPoint->provider = $this->getCode();
        $pickupPoint->id = $relayPoint->id;
        $pickupPoint->name = $relayPoint->name;
        $pickupPoint->address = $relayPoint->street;
        $pickupPoint->zipCode = $relayPoint->postalCode;
        $pickupPoint->city = $relayPoint->city;
        $pickupPoint->country = $relayPoint->countryCode;
        $pickupPoint->latitude = $relayPoint->latitude;
        $pickupPoint->longitude = $relayPoint->longitude;

        return $pickupPoint;
    }
}
