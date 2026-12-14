<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit\Client\Transport;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClient;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\MockTransport;
use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;
use PHPUnit\Framework\TestCase;

/**
 * Goes through the real client, so the mock answers stay readable by it.
 */
final class MockTransportTest extends TestCase
{
    public function testItAnswersFixedRelayPointsAroundTheSearchedPostalCode(): void
    {
        $relayPoints = self::client()->searchRelayPoints('75 010', 'fr', 'Paris');

        self::assertCount(5, $relayPoints);
        self::assertSame('750101', $relayPoints[0]->id);
        self::assertSame('RELAIS DU COLIBRI', $relayPoints[0]->name);
        self::assertSame('1 RUE DES COLIBRIS', $relayPoints[0]->street);
        self::assertSame('75010', $relayPoints[0]->postalCode);
        self::assertSame('PARIS', $relayPoints[0]->city);
        self::assertSame('FR', $relayPoints[0]->countryCode);
        self::assertNull($relayPoints[0]->latitude);
        self::assertSame(120, $relayPoints[0]->distanceMeters);
        self::assertSame('TABAC DE LA PLACE PRESSE', $relayPoints[1]->name);
        self::assertSame('750105', $relayPoints[4]->id);
    }

    public function testItHonoursTheLimit(): void
    {
        self::assertCount(2, self::client()->searchRelayPoints('75010', 'FR', null, 2));
    }

    public function testItFindsARelayPointByItsNumber(): void
    {
        $relayPoint = self::client()->findRelayPoint('750102', 'FR');

        self::assertNotNull($relayPoint);
        self::assertSame('750102', $relayPoint->id);
        self::assertSame('TABAC DE LA PLACE PRESSE', $relayPoint->name);
        self::assertSame('75010', $relayPoint->postalCode);
        self::assertSame('FR', $relayPoint->countryCode);
    }

    public function testItFindsNoRelayPointForAnUnknownNumber(): void
    {
        self::assertNull(self::client()->findRelayPoint('750109', 'FR'));
        self::assertNull(self::client()->findRelayPoint('1', 'FR'));
    }

    public function testItSimulatesAnUnreachableWebService(): void
    {
        try {
            self::client()->searchRelayPoints(MockTransport::OUTAGE_POSTAL_CODE, 'FR');
            self::fail('The outage postal code should fail.');
        } catch (MondialRelayException $e) {
            self::assertNull($e->status);
        }
    }

    public function testItOnlyAnswersTheRelayPointSearch(): void
    {
        $this->expectException(\BadMethodCallException::class);

        (new MockTransport())->call('WSI2_CreationEtiquette', []);
    }

    private static function client(): MondialRelayClient
    {
        return new MondialRelayClient(new MockTransport(), '', '');
    }
}
