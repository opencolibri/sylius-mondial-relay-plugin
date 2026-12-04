<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit\Provider;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClientInterface;
use OpenColibri\SyliusMondialRelayPlugin\Client\RelayPoint;
use OpenColibri\SyliusMondialRelayPlugin\Provider\MondialRelayProvider;
use PHPUnit\Framework\TestCase;
use Setono\SyliusPickupPointPlugin\DTO\Address;

final class MondialRelayProviderTest extends TestCase
{
    public function testItTurnsTheRelayPointsNearTheAddressIntoPickupPoints(): void
    {
        $client = $this->createMock(MondialRelayClientInterface::class);
        $client->expects(self::once())
            ->method('searchRelayPoints')
            ->with('75011', 'FR', 'Paris', 5)
            ->willReturn([self::relayPoint()]);

        $provider = new MondialRelayProvider($client, 5);
        $provider->setCode('mondial_relay');

        $pickupPoints = $provider->findPickupPoints(new Address('1 rue de la Roquette', '75011', 'Paris', 'FR'));

        self::assertCount(1, $pickupPoints);
        self::assertSame('mondial_relay', $pickupPoints[0]->provider);
        self::assertSame('020101', $pickupPoints[0]->id);
        self::assertSame('TABAC DE LA GARE', $pickupPoints[0]->name);
        self::assertSame('12 RUE DE LA PAIX', $pickupPoints[0]->address);
        self::assertSame('75011', $pickupPoints[0]->zipCode);
        self::assertSame('PARIS', $pickupPoints[0]->city);
        self::assertSame('FR', $pickupPoints[0]->country);
        self::assertSame('48.8566', $pickupPoints[0]->latitude);
        self::assertSame('2.3522', $pickupPoints[0]->longitude);
    }

    public function testItAsksNothingWithoutAPostalCodeOrACountry(): void
    {
        $client = $this->createMock(MondialRelayClientInterface::class);
        $client->expects(self::never())->method('searchRelayPoints');

        $provider = new MondialRelayProvider($client);
        $provider->setCode('mondial_relay');

        self::assertSame([], $provider->findPickupPoints(new Address(countryCode: 'FR')));
        self::assertSame([], $provider->findPickupPoints(new Address(postalCode: ' ', countryCode: 'FR')));
        self::assertSame([], $provider->findPickupPoints(new Address(postalCode: '75011')));
    }

    public function testItFindsAPickupPointByItsNumberInTheCountryOfTheMetadata(): void
    {
        $client = $this->createMock(MondialRelayClientInterface::class);
        $client->expects(self::once())
            ->method('findRelayPoint')
            ->with('020101', 'FR')
            ->willReturn(self::relayPoint());

        $provider = new MondialRelayProvider($client);
        $provider->setCode('mondial_relay');

        $pickupPoint = $provider->findPickupPoint('020101', ['country' => 'FR']);

        self::assertNotNull($pickupPoint);
        self::assertSame('020101', $pickupPoint->id);
    }

    public function testItFindsNoPickupPointWithoutACountry(): void
    {
        $client = $this->createMock(MondialRelayClientInterface::class);
        $client->expects(self::never())->method('findRelayPoint');

        $provider = new MondialRelayProvider($client);
        $provider->setCode('mondial_relay');

        self::assertNull($provider->findPickupPoint('020101'));
    }

    public function testItFindsNoPickupPointWhenTheNumberIsUnknown(): void
    {
        $client = $this->createMock(MondialRelayClientInterface::class);
        $client->method('findRelayPoint')->willReturn(null);

        $provider = new MondialRelayProvider($client);
        $provider->setCode('mondial_relay');

        self::assertNull($provider->findPickupPoint('020101', ['country' => 'FR']));
    }

    private static function relayPoint(): RelayPoint
    {
        return new RelayPoint('020101', 'TABAC DE LA GARE', '12 RUE DE LA PAIX', '75011', 'PARIS', 'FR', '48.8566', '2.3522', 350);
    }
}
