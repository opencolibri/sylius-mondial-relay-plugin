<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\ShippingExport;

use OpenColibri\SyliusMondialRelayPlugin\Provider\MondialRelayProvider;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentAddress;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentRequest;
use Setono\SyliusPickupPointPlugin\Model\PickupPointAwareInterface;
use Sylius\Component\Core\Model\ShipmentInterface;

/**
 * Describes a Sylius shipment to Mondial Relay: delivered to the relay point the customer chose at checkout (a
 * Mondial Relay pickup point of the Setono plugin), at home otherwise.
 */
final class ShipmentRequestFactory
{
    public const KILOGRAMS = 'kg';

    public const GRAMS = 'g';

    /**
     * @param array<array-key, mixed> $config the configuration of the shipping gateway
     *
     * @throws \InvalidArgumentException when the shipment cannot be shipped (no shipping address, no sender…)
     */
    public function create(ShipmentInterface $shipment, array $config): ShipmentRequest
    {
        $order = $shipment->getOrder();
        $address = $order?->getShippingAddress();
        if (null === $order || null === $address) {
            throw new \InvalidArgumentException('The shipment has no order or no shipping address.');
        }

        $countryCode = (string) $address->getCountryCode();
        $recipient = new ShipmentAddress(
            street: (string) $address->getStreet(),
            postalCode: (string) $address->getPostcode(),
            city: (string) $address->getCity(),
            countryCode: $countryCode,
            firstName: $address->getFirstName(),
            lastName: $address->getLastName(),
            company: $address->getCompany(),
            phoneNumber: $address->getPhoneNumber(),
            email: $order->getCustomer()?->getEmail(),
        );

        $relayPointId = null;
        $relayPointCountry = null;
        if ($shipment instanceof PickupPointAwareInterface) {
            $pickupPoint = $shipment->getPickupPoint();
            if (null !== $pickupPoint && MondialRelayProvider::CODE === $pickupPoint->provider && null !== $pickupPoint->id && '' !== $pickupPoint->id) {
                $relayPointId = $pickupPoint->id;
                $relayPointCountry = $pickupPoint->country;
            }
        }

        $locale = (string) $order->getLocaleCode();

        return new ShipmentRequest(
            sender: self::sender($config),
            recipient: $recipient,
            deliveryMode: null === $relayPointId ? ShipmentRequest::DELIVERY_HOME : ShipmentRequest::DELIVERY_RELAY_POINT,
            relayPointId: $relayPointId,
            weightGrams: self::weightGrams($shipment, $config),
            orderNumber: $order->getNumber(),
            culture: 1 === preg_match('/^([a-z]{2})[_-]([A-Z]{2})$/', $locale, $matches) ? $matches[1] . '-' . $matches[2] : 'fr-FR',
            labelFormat: \in_array($config['label_format'] ?? null, ShipmentRequest::LABEL_FORMATS, true) ? (string) $config['label_format'] : '10x15',
            relayPointCountryCode: $relayPointCountry,
        );
    }

    /**
     * @param array<array-key, mixed> $config
     */
    private static function sender(array $config): ShipmentAddress
    {
        $value = static fn (string $key): string => \is_scalar($config[$key] ?? null) ? trim((string) $config[$key]) : '';

        foreach (['sender_company', 'sender_street', 'sender_postal_code', 'sender_city', 'sender_country'] as $key) {
            if ('' === $value($key)) {
                throw new \InvalidArgumentException(\sprintf('Configure the sender of the Mondial Relay shipping gateway ("%s" is missing).', $key));
            }
        }

        return new ShipmentAddress(
            street: $value('sender_street'),
            postalCode: $value('sender_postal_code'),
            city: $value('sender_city'),
            countryCode: $value('sender_country'),
            company: $value('sender_company'),
            additionalAddress: $value('sender_additional_address'),
            phoneNumber: $value('sender_phone'),
            email: $value('sender_email'),
        );
    }

    /**
     * The weight of the products in the shipment (Sylius stores no unit: the gateway says which one it is), or the
     * default weight of the gateway when the products have none.
     *
     * @param array<array-key, mixed> $config
     */
    private static function weightGrams(ShipmentInterface $shipment, array $config): int
    {
        $weight = (float) $shipment->getShippingWeight();
        if ($weight > 0) {
            return (int) ceil(self::GRAMS === ($config['weight_unit'] ?? self::KILOGRAMS) ? $weight : $weight * 1000);
        }

        $default = $config['default_weight'] ?? null;

        return is_numeric($default) && (int) $default > 0 ? (int) $default : 1000;
    }
}
