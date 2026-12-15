<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Tests\Unit\Shipment;

use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ConnectShipmentClient;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\CreatedShipment;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentAddress;
use OpenColibri\SyliusMondialRelayPlugin\Shipment\ShipmentRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ConnectShipmentClientTest extends TestCase
{
    /**
     * The response example of the API documentation (shortened): declared "utf-16", written in UTF-8.
     */
    private const SUCCESS = <<<'XML'
        <?xml version="1.0" encoding="utf-16"?>
        <ShipmentCreationResponse xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns="http://www.example.org/Response">
          <ShipmentsList>
            <Shipment ShipmentNumber="96408887">
              <LabelList>
                <Label>
                  <RawContent><Parcel /></RawContent>
                  <Output>http://connect.mondialrelay.com//BDTEST/etiquette/GetStickersExpeditionsAnonyme?ens=BDTEST&amp;expedition=96408887&amp;lg=fr-FR&amp;format=10x15&amp;crc=XXXXXXXX</Output>
                </Label>
              </LabelList>
            </Shipment>
          </ShipmentsList>
          <StatusList>
            <Status Code="10014" Level="Warning" Message="Numéro de commande invalide." />
          </StatusList>
        </ShipmentCreationResponse>
        XML;

    public function testItSendsTheShipmentAndReturnsTheLabelUrl(): void
    {
        $requests = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options];

            return new MockResponse(self::SUCCESS);
        });

        $shipment = self::client($httpClient, ConnectShipmentClient::SANDBOX_URL)->createShipment(self::relayPointRequest());

        self::assertSame('96408887', $shipment->number);
        self::assertSame('http://connect.mondialrelay.com//BDTEST/etiquette/GetStickersExpeditionsAnonyme?ens=BDTEST&expedition=96408887&lg=fr-FR&format=10x15&crc=XXXXXXXX', $shipment->labelUrl);

        self::assertCount(1, $requests);
        [$method, $url, $options] = $requests[0];
        self::assertSame('POST', $method);
        self::assertSame(ConnectShipmentClient::SANDBOX_URL, $url);
        self::assertIsArray($options['headers']);
        self::assertContains('Content-Type: text/xml', $options['headers']);
        self::assertContains('Accept: application/xml', $options['headers']);
    }

    public function testItWritesTheRequestOfTheDocumentation(): void
    {
        $xml = self::client(new MockHttpClient())->requestXml(self::relayPointRequest());

        $document = new \DOMDocument();
        $document->loadXML($xml);
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('r', 'http://www.example.org/Request');
        $value = static function (string $path) use ($xpath): string {
            $value = $xpath->evaluate('string(' . $path . ')');
            self::assertIsString($value);

            return $value;
        };

        self::assertSame('ShipmentCreationRequest', $document->documentElement?->localName);
        self::assertSame('BDTEST@business-api.mondialrelay.com', $value('/r:ShipmentCreationRequest/r:Context/r:Login'));
        self::assertSame('S3cret', $value('/r:ShipmentCreationRequest/r:Context/r:Password'));
        self::assertSame('BDTEST', $value('/r:ShipmentCreationRequest/r:Context/r:CustomerId'));
        self::assertSame('fr-FR', $value('/r:ShipmentCreationRequest/r:Context/r:Culture'));
        self::assertSame('1.0', $value('/r:ShipmentCreationRequest/r:Context/r:VersionAPI'));
        self::assertSame('PdfUrl', $value('//r:OutputOptions/r:OutputType'));
        self::assertSame('10x15', $value('//r:OutputOptions/r:OutputFormat'));

        self::assertSame('000000042', $value('//r:Shipment/r:OrderNo'));
        self::assertSame('1', $value('//r:Shipment/r:ParcelCount'));
        self::assertSame('24R', $value('//r:DeliveryMode/@Mode'));
        self::assertSame('FR-066974', $value('//r:DeliveryMode/@Location'));
        self::assertSame('CCC', $value('//r:CollectionMode/@Mode'));
        self::assertSame('1250', $value('//r:Parcel/r:Weight/@Value'));
        self::assertSame('gr', $value('//r:Parcel/r:Weight/@Unit'));

        // The text fields are written in upper-case ASCII, as the API requires.
        self::assertSame('LA BOUTIQUE DU COLIBRI', $value('//r:Sender/r:Address/r:AddressAdd1'));
        self::assertSame('+33320202020', $value('//r:Sender/r:Address/r:PhoneNo'));
        self::assertSame('HELENE', $value('//r:Recipient/r:Address/r:Firstname'));
        self::assertSame('D\'ARC', $value('//r:Recipient/r:Address/r:Lastname'));
        self::assertSame('12 RUE DE L\'EGLISE', $value('//r:Recipient/r:Address/r:Streetname'));
        self::assertSame('', $value('//r:Recipient/r:Address/r:AddressAdd1'), 'The company is left out when the name of a person is set.');
        self::assertSame('+33612345678', $value('//r:Recipient/r:Address/r:PhoneNo'));
        self::assertSame('helene@example.com', $value('//r:Recipient/r:Address/r:Email'));
    }

    public function testAHomeDeliveryHasNoLocation(): void
    {
        $request = new ShipmentRequest(self::sender(), self::recipient(), ShipmentRequest::DELIVERY_HOME, null, 500);

        $xml = self::client(new MockHttpClient())->requestXml($request);

        self::assertStringContainsString('<DeliveryMode Mode="HOM" Location=""/>', $xml);
    }

    public function testItThrowsTheErrorsOfMondialRelay(): void
    {
        $response = <<<'XML'
            <?xml version="1.0" encoding="utf-16"?>
            <ShipmentCreationResponse xmlns="http://www.example.org/Response">
              <ShipmentsList />
              <StatusList>
                <Status Code="10001" Level="Critical Error" Message="Utilisateur ou mot de passe invalide." />
                <Status Code="10014" Level="Warning" Message="Numéro de commande invalide." />
              </StatusList>
            </ShipmentCreationResponse>
            XML;

        try {
            self::client(new MockHttpClient(new MockResponse($response, ['http_code' => 401])))->createShipment(self::relayPointRequest());
            self::fail('The errors of Mondial Relay should be thrown.');
        } catch (MondialRelayException $e) {
            self::assertSame('10001', $e->status);
            self::assertStringContainsString('Utilisateur ou mot de passe invalide. (10001)', $e->getMessage());
            self::assertStringNotContainsString('10014', $e->getMessage(), 'Warnings are not errors.');
            self::assertStringNotContainsString('S3cret', $e->getMessage());
        }
    }

    public function testItThrowsWhenMondialRelayCannotBeReached(): void
    {
        $this->expectException(MondialRelayException::class);

        self::client(new MockHttpClient(new MockResponse('', ['error' => 'Connection refused'])))->createShipment(self::relayPointRequest());
    }

    public function testItThrowsOnAnUnreadableResponse(): void
    {
        $this->expectException(MondialRelayException::class);

        self::client(new MockHttpClient(new MockResponse('<html>Bad gateway</html')))->createShipment(self::relayPointRequest());
    }

    public function testItDownloadsTheLabel(): void
    {
        $client = self::client(new MockHttpClient(new MockResponse("%PDF-1.4\n…")));

        self::assertStringStartsWith('%PDF', $client->downloadLabel(new CreatedShipment('96408887', 'https://connect.mondialrelay.com/label')));
    }

    public function testItRefusesALabelThatIsNotAPdf(): void
    {
        $this->expectException(MondialRelayException::class);

        self::client(new MockHttpClient(new MockResponse('<html>Session expired</html>')))
            ->downloadLabel(new CreatedShipment('96408887', 'https://connect.mondialrelay.com/label'));
    }

    public function testItWritesNationalPhoneNumbersInternationally(): void
    {
        self::assertSame('+33612345678', ConnectShipmentClient::phone('06 12 34 56 78', 'FR'));
        self::assertSame('+32471234567', ConnectShipmentClient::phone('0471/23.45.67', 'BE'));
        self::assertSame('+33612345678', ConnectShipmentClient::phone('0033 6 12 34 56 78', 'FR'));
        self::assertSame('+33612345678', ConnectShipmentClient::phone('+33 6 12 34 56 78', 'FR'));
        self::assertSame('', ConnectShipmentClient::phone(null, 'FR'));
    }

    public function testItTruncatesTheTextFields(): void
    {
        self::assertSame('CHATEAU', ConnectShipmentClient::text('Château de Versailles', 7));
        // Signs the API refuses ("&", "@"…) become spaces.
        self::assertSame('ZOE CIE', ConnectShipmentClient::text('Zoé & Cie', 30));
        self::assertSame('', ConnectShipmentClient::text(null, 30));
    }

    private static function client(MockHttpClient $httpClient, string $url = ConnectShipmentClient::PRODUCTION_URL): ConnectShipmentClient
    {
        return new ConnectShipmentClient('BDTEST@business-api.mondialrelay.com', 'S3cret', 'BDTEST', $url, 10, $httpClient);
    }

    private static function relayPointRequest(): ShipmentRequest
    {
        return new ShipmentRequest(
            sender: self::sender(),
            recipient: self::recipient(),
            deliveryMode: ShipmentRequest::DELIVERY_RELAY_POINT,
            relayPointId: '066974',
            weightGrams: 1250,
            orderNumber: '000000042',
        );
    }

    private static function sender(): ShipmentAddress
    {
        return new ShipmentAddress('4 avenue Antoine Pinay', '59510', 'Hem', 'FR', company: 'La boutique du Colibri', phoneNumber: '03 20 20 20 20');
    }

    private static function recipient(): ShipmentAddress
    {
        return new ShipmentAddress(
            street: '12 rue de l’Église',
            postalCode: '75001',
            city: 'Paris',
            countryCode: 'FR',
            firstName: 'Hélène',
            lastName: 'd’Arc',
            company: 'ACME',
            phoneNumber: '06 12 34 56 78',
            email: 'helene@example.com',
        );
    }
}
