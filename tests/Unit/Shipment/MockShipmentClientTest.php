<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit\Shipment;

use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\CreatedShipment;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\MockShipmentClient;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentAddress;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentRequest;
use PHPUnit\Framework\TestCase;

final class MockShipmentClientTest extends TestCase
{
    public function testTheSameOrderGetsTheSameShipmentNumber(): void
    {
        $client = new MockShipmentClient();

        $first = $client->createShipment(self::request('000000042'));

        self::assertMatchesRegularExpression('/^\d{8}$/', $first->number);
        self::assertSame($first->number, (new MockShipmentClient())->createShipment(self::request('000000042'))->number);
        self::assertNotSame($first->number, $client->createShipment(self::request('000000043'))->number);
    }

    public function testTheLabelIsAPdfWithTheShipment(): void
    {
        $client = new MockShipmentClient();
        $shipment = $client->createShipment(self::request('000000042'));

        $pdf = $client->downloadLabel($shipment);

        self::assertStringStartsWith('%PDF-1.4', $pdf);
        self::assertStringEndsWith("%%EOF\n", $pdf);
        self::assertStringContainsString('(SHIPMENT ' . $shipment->number . ')', $pdf);
        self::assertStringContainsString('(RELAY POINT 066974)', $pdf);
    }

    public function testItRefusesTheRefusedPostalCode(): void
    {
        $this->expectException(MondialRelayException::class);

        (new MockShipmentClient())->createShipment(self::request('000000042', MockShipmentClient::REFUSED_POSTAL_CODE));
    }

    public function testItHasNoLabelOutsideTheMock(): void
    {
        $this->expectException(MondialRelayException::class);

        (new MockShipmentClient())->downloadLabel(new CreatedShipment('12345678', 'https://connect.mondialrelay.com/label'));
    }

    private static function request(string $orderNumber, string $postalCode = '75001'): ShipmentRequest
    {
        return new ShipmentRequest(
            new ShipmentAddress('1 rue du Colibri', '59510', 'Hem', 'FR', company: 'Colibri'),
            new ShipmentAddress('12 rue de la Paix', $postalCode, 'Paris', 'FR', 'Jeanne', 'Martin'),
            ShipmentRequest::DELIVERY_RELAY_POINT,
            '066974',
            800,
            $orderNumber,
        );
    }
}
