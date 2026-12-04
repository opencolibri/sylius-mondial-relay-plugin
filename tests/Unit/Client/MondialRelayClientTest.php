<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit\Client;

use OpenColibri\SyliusMondialRelayPlugin\Client\MondialRelayClient;
use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\TransportInterface;
use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;
use PHPUnit\Framework\TestCase;

final class MondialRelayClientTest extends TestCase
{
    public function testItSearchesTheRelayPointsOfAPostalCode(): void
    {
        $transport = new RecordingTransport(self::response('0', [
            self::detail('020101', 'TABAC DE LA GARE', 'LIBRAIRIE', '12 RUE DE LA PAIX', '75011', 'PARIS', '48,8566000', '02,3522000', '350'),
            self::detail('020102', 'PRESSING DU MARCHE', '', '3 AVENUE PARMENTIER', '75011', 'PARIS', '48,8600000', '02,3800000', '780'),
        ]));
        $client = new MondialRelayClient($transport, 'BDTEST13', 'PrivateK');

        $relayPoints = $client->searchRelayPoints('75 011', 'fr', 'Paris', 2);

        self::assertCount(2, $relayPoints);
        self::assertSame('020101', $relayPoints[0]->id);
        self::assertSame('TABAC DE LA GARE LIBRAIRIE', $relayPoints[0]->name);
        self::assertSame('12 RUE DE LA PAIX', $relayPoints[0]->street);
        self::assertSame('75011', $relayPoints[0]->postalCode);
        self::assertSame('PARIS', $relayPoints[0]->city);
        self::assertSame('FR', $relayPoints[0]->countryCode);
        self::assertSame('48.8566000', $relayPoints[0]->latitude);
        self::assertSame('02.3522000', $relayPoints[0]->longitude);
        self::assertSame(350, $relayPoints[0]->distanceMeters);
        self::assertSame('PRESSING DU MARCHE', $relayPoints[1]->name);

        self::assertSame('WSI4_PointRelais_Recherche', $transport->method);
        self::assertSame('FR', $transport->parameters['Pays']);
        self::assertSame('75011', $transport->parameters['CP']);
        self::assertSame('Paris', $transport->parameters['Ville']);
        self::assertSame('2', $transport->parameters['NombreResultats']);
    }

    public function testItSignsTheParametersInOrderWithThePrivateKey(): void
    {
        $transport = new RecordingTransport(self::response('0', []));
        $client = new MondialRelayClient($transport, 'BDTEST13', 'PrivateK');

        $client->searchRelayPoints('75011', 'FR');

        $parameters = $transport->parameters;
        $security = $parameters['Security'];
        unset($parameters['Security']);

        self::assertSame([
            'Enseigne', 'Pays', 'NumPointRelais', 'Ville', 'CP', 'Latitude', 'Longitude', 'Taille', 'Poids', 'Action',
            'DelaiEnvoi', 'RayonRecherche', 'TypeActivite', 'NACE', 'NombreResultats',
        ], array_keys($parameters));
        self::assertSame(strtoupper(md5('BDTEST13FR' . '' . '' . '75011' . '0' . '10' . 'PrivateK')), $security);
    }

    public function testItReadsASingleRelayPointThatSoapDidNotWrapInAList(): void
    {
        $result = self::response('0', []);
        $result->PointsRelais = (object) ['PointRelais_Details' => self::detail('020101', 'TABAC', '', '1 RUE', '75011', 'PARIS', '48,85', '02,35', '10')];
        $client = new MondialRelayClient(new RecordingTransport($result), 'BDTEST13', 'PrivateK');

        self::assertCount(1, $client->searchRelayPoints('75011', 'FR'));
    }

    public function testItReturnsNoRelayPointWhenTheResponseHasNone(): void
    {
        $result = (object) ['STAT' => '0'];
        $client = new MondialRelayClient(new RecordingTransport($result), 'BDTEST13', 'PrivateK');

        self::assertSame([], $client->searchRelayPoints('75011', 'FR'));
    }

    public function testItKeepsUnreadableCoordinatesAndDistanceEmpty(): void
    {
        $client = new MondialRelayClient(new RecordingTransport(self::response('0', [
            self::detail('020101', 'TABAC', '', '1 RUE', '75011', 'PARIS', '', 'n/a', ''),
        ])), 'BDTEST13', 'PrivateK');

        $relayPoint = $client->searchRelayPoints('75011', 'FR')[0];

        self::assertNull($relayPoint->latitude);
        self::assertNull($relayPoint->longitude);
        self::assertNull($relayPoint->distanceMeters);
    }

    public function testItThrowsWhenTheWebServiceAnswersAnErrorStatus(): void
    {
        $client = new MondialRelayClient(new RecordingTransport(self::response('97', [])), 'BDTEST13', 'PrivateK');

        try {
            $client->searchRelayPoints('75011', 'FR');
            self::fail('An exception should have been thrown.');
        } catch (MondialRelayException $e) {
            self::assertSame('97', $e->status);
        }
    }

    public function testItThrowsWhenTheWebServiceCannotBeReached(): void
    {
        $transport = new RecordingTransport(new \SoapFault('HTTP', 'Could not connect to host'));
        $client = new MondialRelayClient($transport, 'BDTEST13', 'PrivateK');

        try {
            $client->searchRelayPoints('75011', 'FR');
            self::fail('An exception should have been thrown.');
        } catch (MondialRelayException $e) {
            self::assertNull($e->status);
            self::assertInstanceOf(\SoapFault::class, $e->getPrevious());
        }
    }

    public function testItFindsARelayPointByItsNumber(): void
    {
        $transport = new RecordingTransport(self::response('0', [
            self::detail('020101', 'TABAC', '', '1 RUE', '75011', 'PARIS', '48,85', '02,35', ''),
        ]));
        $client = new MondialRelayClient($transport, 'BDTEST13', 'PrivateK');

        $relayPoint = $client->findRelayPoint('020101', 'fr');

        self::assertNotNull($relayPoint);
        self::assertSame('020101', $relayPoint->id);
        self::assertSame('020101', $transport->parameters['NumPointRelais']);
        self::assertSame('FR', $transport->parameters['Pays']);
        self::assertSame('', $transport->parameters['CP']);
    }

    public function testItFindsNoRelayPointWhenTheNumberIsUnknown(): void
    {
        $client = new MondialRelayClient(new RecordingTransport(self::response('0', [
            self::detail('020999', 'OTHER', '', '1 RUE', '75011', 'PARIS', '', '', ''),
        ])), 'BDTEST13', 'PrivateK');

        self::assertNull($client->findRelayPoint('020101', 'FR'));
    }

    /**
     * @param list<object> $details
     */
    private static function response(string $status, array $details): \stdClass
    {
        return (object) [
            'STAT' => $status,
            'PointsRelais' => (object) ['PointRelais_Details' => $details],
        ];
    }

    /**
     * Mirrors a "PointRelais_Details" of the web service, whose fields are padded with spaces.
     */
    private static function detail(
        string $number,
        string $name,
        string $nameComplement,
        string $street,
        string $postalCode,
        string $city,
        string $latitude,
        string $longitude,
        string $distance,
    ): \stdClass {
        return (object) [
            'STAT' => '0',
            'Num' => $number,
            'LgAdr1' => str_pad($name, 32),
            'LgAdr2' => str_pad($nameComplement, 32),
            'LgAdr3' => str_pad($street, 32),
            'LgAdr4' => str_pad('', 32),
            'CP' => $postalCode,
            'Ville' => str_pad($city, 26),
            'Pays' => 'FR',
            'Latitude' => $latitude,
            'Longitude' => $longitude,
            'Distance' => $distance,
        ];
    }
}

final class RecordingTransport implements TransportInterface
{
    public ?string $method = null;

    /** @var array<string, string> */
    public array $parameters = [];

    public function __construct(private readonly object $resultOrError)
    {
    }

    public function call(string $method, array $parameters): object
    {
        $this->method = $method;
        $this->parameters = $parameters;

        if ($this->resultOrError instanceof \Throwable) {
            throw $this->resultOrError;
        }

        return $this->resultOrError;
    }
}
