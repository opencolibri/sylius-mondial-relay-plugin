<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Shipment;

use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\String\u;

/**
 * Client of the shipment API of Mondial Relay (API v2, "Connect"): one XML request registers the shipment and
 * answers with the URL of its PDF label. Its credentials (login, password, customer id) are not the brand code and
 * private key of the relay point search: generate them in Connect, under "Configuration des API", for "API V2.0".
 *
 * @see https://storage.mondialrelay.fr/web-service-dual-carrier-v-271.pdf
 */
final class ConnectShipmentClient implements ShipmentClientInterface
{
    public const PRODUCTION_URL = 'https://connect-api.mondialrelay.com/api/shipment';

    public const SANDBOX_URL = 'https://connect-api-sandbox.mondialrelay.com/api/shipment';

    private const OPERATION = 'shipment creation';

    /** The namespace of the request schema, as the API documents it. */
    private const REQUEST_NAMESPACE = 'http://www.example.org/Request';

    /** Calling codes of the countries Mondial Relay delivers, to write the national phone numbers internationally. */
    private const CALLING_CODES = [
        'FR' => '33', 'BE' => '32', 'LU' => '352', 'NL' => '31', 'ES' => '34', 'PT' => '351', 'IT' => '39',
        'DE' => '49', 'AT' => '43', 'PL' => '48', 'IE' => '353', 'CH' => '41', 'MC' => '377', 'GB' => '44',
    ];

    private readonly HttpClientInterface $httpClient;

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly string $login,
        #[\SensitiveParameter]
        private readonly string $password,
        private readonly string $customerId,
        private readonly string $url = self::PRODUCTION_URL,
        private readonly int $timeout = 10,
        ?HttpClientInterface $httpClient = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->httpClient = $httpClient ?? HttpClient::create();
        $this->logger = $logger ?? new NullLogger();
    }

    public function createShipment(ShipmentRequest $request): CreatedShipment
    {
        try {
            $response = $this->httpClient->request('POST', $this->url, [
                'headers' => ['Accept' => 'application/xml', 'Content-Type' => 'text/xml'],
                'body' => $this->requestXml($request),
                'timeout' => $this->timeout,
            ]);
            // The API answers its errors in the XML body, sometimes with an HTTP error status: read it anyway.
            $body = $response->getContent(false);
        } catch (\Throwable $e) {
            $this->logger->error('Mondial Relay could not be reached', ['operation' => self::OPERATION, 'exception' => $e]);

            throw MondialRelayException::fromTransport(self::OPERATION, $e);
        }

        return $this->parseResponse($body, $request);
    }

    public function downloadLabel(CreatedShipment $shipment): string
    {
        try {
            $pdf = $this->httpClient->request('GET', $shipment->labelUrl, ['timeout' => $this->timeout])->getContent();
        } catch (\Throwable $e) {
            $this->logger->error('The Mondial Relay label could not be downloaded', ['shipment' => $shipment->number, 'exception' => $e]);

            throw MondialRelayException::fromTransport('label download', $e);
        }

        if (!str_starts_with($pdf, '%PDF')) {
            throw new MondialRelayException(\sprintf('The label of the Mondial Relay shipment %s is not a PDF.', $shipment->number));
        }

        return $pdf;
    }

    /**
     * The request, in the element order of the API schema.
     */
    public function requestXml(ShipmentRequest $request): string
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $root = $document->appendChild($document->createElementNS(self::REQUEST_NAMESPACE, 'ShipmentCreationRequest'));
        \assert($root instanceof \DOMElement);

        $context = self::append($root, 'Context');
        self::append($context, 'Login', $this->login);
        self::append($context, 'Password', $this->password);
        self::append($context, 'CustomerId', $this->customerId);
        self::append($context, 'Culture', $request->culture);
        self::append($context, 'VersionAPI', '1.0');

        $outputOptions = self::append($root, 'OutputOptions');
        self::append($outputOptions, 'OutputFormat', $request->labelFormat);
        self::append($outputOptions, 'OutputType', 'PdfUrl');

        $shipment = self::append(self::append($root, 'ShipmentsList'), 'Shipment');
        self::append($shipment, 'OrderNo', self::text($request->orderNumber, 15));
        self::append($shipment, 'CustomerNo');
        self::append($shipment, 'ParcelCount', '1');
        $deliveryMode = self::append($shipment, 'DeliveryMode');
        $deliveryMode->setAttribute('Mode', $request->deliveryMode);
        $deliveryMode->setAttribute('Location', ShipmentRequest::DELIVERY_RELAY_POINT === $request->deliveryMode
            ? strtoupper($request->relayPointCountryCode ?? $request->recipient->countryCode) . '-' . $request->relayPointId
            : '');
        $collectionMode = self::append($shipment, 'CollectionMode');
        $collectionMode->setAttribute('Mode', 'CCC');
        $collectionMode->setAttribute('Location', '');

        $parcel = self::append(self::append($shipment, 'Parcels'), 'Parcel');
        self::append($parcel, 'Content', self::text($request->content, 40));
        $weight = self::append($parcel, 'Weight');
        $weight->setAttribute('Value', (string) max(10, $request->weightGrams));
        $weight->setAttribute('Unit', 'gr');

        self::address(self::append($shipment, 'Sender'), $request->sender);
        self::address(self::append($shipment, 'Recipient'), $request->recipient);

        return (string) $document->saveXML();
    }

    private function parseResponse(string $body, ShipmentRequest $request): CreatedShipment
    {
        // The response declares "utf-16" but is written in UTF-8: drop the declaration, or DOM would misread it.
        $body = (string) preg_replace('/^\s*<\?xml[^>]*\?>/', '', $body);

        $document = new \DOMDocument();
        if ('' === trim($body) || !@$document->loadXML($body, \LIBXML_NONET)) {
            $this->logger->error('Mondial Relay answered with an unreadable response', ['operation' => self::OPERATION]);

            throw new MondialRelayException('Mondial Relay answered the shipment creation with an unreadable response.');
        }

        $errors = [];
        foreach ($document->getElementsByTagNameNS('*', 'Status') as $status) {
            $code = $status->getAttribute('Code');
            $message = trim($status->getAttribute('Message'));

            if ('warning' === strtolower($status->getAttribute('Level'))) {
                $this->logger->warning('Mondial Relay accepted the shipment with a warning', ['code' => $code, 'message' => $message]);

                continue;
            }

            $errors[$code] = $message;
        }

        if ([] !== $errors) {
            $this->logger->warning('Mondial Relay refused the shipment', [
                'errors' => $errors,
                'order' => $request->orderNumber,
            ]);

            throw MondialRelayException::fromErrors(self::OPERATION, $errors);
        }

        $shipment = $document->getElementsByTagNameNS('*', 'Shipment')->item(0);
        $output = $document->getElementsByTagNameNS('*', 'Output')->item(0);
        $number = $shipment instanceof \DOMElement ? trim($shipment->getAttribute('ShipmentNumber')) : '';
        $labelUrl = null === $output ? '' : trim($output->textContent);

        if ('' === $number || '' === $labelUrl) {
            throw new MondialRelayException('Mondial Relay answered the shipment creation without a shipment number or a label.');
        }

        return new CreatedShipment($number, $labelUrl);
    }

    private static function address(\DOMElement $parent, ShipmentAddress $address): void
    {
        $country = strtoupper($address->countryCode);
        $houseNumber = self::text($address->houseNumber, 10);
        $hasPerson = '' !== trim(($address->firstName ?? '') . ($address->lastName ?? ''));

        $element = self::append($parent, 'Address');
        self::append($element, 'Title');
        self::append($element, 'Firstname', self::text($address->firstName, 30));
        self::append($element, 'Lastname', self::text($address->lastName, 30));
        // The house number and the street are printed together, within 40 characters.
        self::append($element, 'Streetname', self::text($address->street, 40 - ('' === $houseNumber ? 0 : \strlen($houseNumber) + 1)));
        self::append($element, 'HouseNo', $houseNumber);
        self::append($element, 'CountryCode', $country);
        self::append($element, 'PostCode', self::text($address->postalCode, 10));
        self::append($element, 'City', self::text($address->city, 30));
        // Mondial Relay ignores the company name when the name of a person is set.
        self::append($element, 'AddressAdd1', $hasPerson ? '' : self::text($address->company, 30));
        self::append($element, 'AddressAdd2');
        self::append($element, 'AddressAdd3', self::text($address->additionalAddress, 30));
        self::append($element, 'PhoneNo', self::phone($address->phoneNumber, $country));
        self::append($element, 'MobileNo');
        self::append($element, 'Email', mb_substr(trim($address->email ?? ''), 0, 70));
    }

    private static function append(\DOMNode $parent, string $name, string $value = ''): \DOMElement
    {
        $document = $parent instanceof \DOMDocument ? $parent : $parent->ownerDocument;
        \assert($document instanceof \DOMDocument);

        $element = $document->createElementNS(self::REQUEST_NAMESPACE, $name);
        if ('' !== $value) {
            $element->appendChild($document->createTextNode($value));
        }
        $parent->appendChild($element);

        return $element;
    }

    /**
     * Mondial Relay takes upper-case ASCII letters, digits and a few signs only: transliterate the rest.
     */
    public static function text(?string $value, int $length): string
    {
        if (null === $value || '' === trim($value)) {
            return '';
        }

        $text = u($value)->ascii()->upper()->toString();
        $text = (string) preg_replace("~[^0-9A-Z_\\-'., /]+~", ' ', $text);
        $text = (string) preg_replace('/ {2,}/', ' ', $text);

        return trim(substr(trim($text), 0, $length));
    }

    /**
     * The phone number with its calling code ("+33612345678"): national numbers ("06 12 34 56 78") are converted
     * with the calling code of the country.
     */
    public static function phone(?string $value, string $countryCode): string
    {
        $phone = (string) preg_replace('/[^0-9+]/', '', $value ?? '');
        if ('' === $phone) {
            return '';
        }

        if (str_starts_with($phone, '00')) {
            return '+' . substr($phone, 2);
        }

        $callingCode = self::CALLING_CODES[$countryCode] ?? null;
        if (str_starts_with($phone, '0') && null !== $callingCode) {
            return '+' . $callingCode . substr($phone, 1);
        }

        return $phone;
    }
}
