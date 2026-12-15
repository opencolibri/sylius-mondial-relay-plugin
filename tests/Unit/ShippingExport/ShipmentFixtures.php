<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit\ShippingExport;

use Setono\SyliusPickupPointPlugin\DTO\PickupPoint;
use Sylius\Component\Core\Model\Address;
use Sylius\Component\Core\Model\Customer;
use Sylius\Component\Core\Model\Order;

trait ShipmentFixtures
{
    /** @var array<string, string> */
    private const CONFIG = [
        'sender_company' => 'La boutique du Colibri',
        'sender_street' => '4 avenue Antoine Pinay',
        'sender_postal_code' => '59510',
        'sender_city' => 'Hem',
        'sender_country' => 'FR',
        'sender_phone' => '03 20 20 20 20',
        'label_format' => 'A4',
        'weight_unit' => 'kg',
        'default_weight' => '750',
    ];

    private static function shipment(?string $relayPointId = '066974', string $provider = 'mondial_relay'): TestShipment
    {
        $address = new Address();
        $address->setFirstName('Jeanne');
        $address->setLastName('Martin');
        $address->setStreet('12 rue de la Paix');
        $address->setPostcode('75002');
        $address->setCity('Paris');
        $address->setCountryCode('FR');
        $address->setPhoneNumber('06 12 34 56 78');

        $customer = new Customer();
        $customer->setEmail('jeanne@example.com');

        $order = new Order();
        $order->setNumber('000000042');
        $order->setLocaleCode('en_US');
        $order->setShippingAddress($address);
        $order->setCustomer($customer);

        $shipment = new TestShipment();
        $order->addShipment($shipment);

        if (null !== $relayPointId) {
            $pickupPoint = new PickupPoint();
            $pickupPoint->provider = $provider;
            $pickupPoint->id = $relayPointId;
            $pickupPoint->country = 'BE';
            $shipment->setPickupPoint($pickupPoint);
        }

        return $shipment;
    }
}
