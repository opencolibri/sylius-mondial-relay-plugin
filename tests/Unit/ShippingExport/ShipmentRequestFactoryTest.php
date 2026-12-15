<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit\ShippingExport;

use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentRequest;
use OpenColibri\SyliusMondialRelayPlugin\ShippingExport\ShipmentRequestFactory;
use PHPUnit\Framework\TestCase;

final class ShipmentRequestFactoryTest extends TestCase
{
    use ShipmentFixtures;

    public function testItDeliversToTheMondialRelayPointOfTheCheckout(): void
    {
        $request = (new ShipmentRequestFactory())->create(self::shipment(), self::CONFIG);

        self::assertSame(ShipmentRequest::DELIVERY_RELAY_POINT, $request->deliveryMode);
        self::assertSame('066974', $request->relayPointId);
        self::assertSame('BE', $request->relayPointCountryCode);
        self::assertSame('000000042', $request->orderNumber);
        self::assertSame('en-US', $request->culture);
        self::assertSame('A4', $request->labelFormat);

        self::assertSame('Jeanne', $request->recipient->firstName);
        self::assertSame('75002', $request->recipient->postalCode);
        self::assertSame('jeanne@example.com', $request->recipient->email);
        self::assertSame('La boutique du Colibri', $request->sender->company);
        self::assertSame('03 20 20 20 20', $request->sender->phoneNumber);
    }

    public function testItDeliversAtHomeWithoutAMondialRelayPoint(): void
    {
        $factory = new ShipmentRequestFactory();

        self::assertSame(ShipmentRequest::DELIVERY_HOME, $factory->create(self::shipment(null), self::CONFIG)->deliveryMode);
        self::assertSame(ShipmentRequest::DELIVERY_HOME, $factory->create(self::shipment('1234', 'gls'), self::CONFIG)->deliveryMode);
    }

    public function testItWeighsTheShipment(): void
    {
        $factory = new ShipmentRequestFactory();
        $shipment = self::shipment();

        self::assertSame(750, $factory->create($shipment, self::CONFIG)->weightGrams, 'The default weight, without product weights.');

        $shipment->weight = 1.2;
        self::assertSame(1200, $factory->create($shipment, self::CONFIG)->weightGrams);

        $shipment->weight = 350;
        self::assertSame(350, $factory->create($shipment, ['weight_unit' => 'g'] + self::CONFIG)->weightGrams);
    }

    public function testItNeedsTheSender(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('sender_street');

        (new ShipmentRequestFactory())->create(self::shipment(), ['sender_street' => ''] + self::CONFIG);
    }
}
