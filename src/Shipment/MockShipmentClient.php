<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Shipment;

use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;

/**
 * Registers fictional shipments, without the network or credentials: for tests, demos and local development (the
 * "mock" option). Never use it in production.
 *
 * - the shipment number is made of 8 digits derived from the order number, so the same order gets the same number;
 * - the label is a one-page PDF marked "MOCK", with the shipment number, the recipient and the relay point;
 * - a recipient with the postal code "00000" is refused, like a shipment Mondial Relay rejects.
 */
final class MockShipmentClient implements ShipmentClientInterface
{
    public const REFUSED_POSTAL_CODE = '00000';

    private const LABEL_URL_PREFIX = 'mock://mondial-relay/label/';

    /** @var array<array-key, ShipmentRequest> */
    private array $requests = [];

    /**
     * Takes the credentials and ignores them: Symfony refuses configured environment variables that no service uses.
     *
     * @phpstan-ignore constructor.unusedParameter, constructor.unusedParameter, constructor.unusedParameter
     */
    public function __construct(
        ?string $login = null,
        #[\SensitiveParameter]
        ?string $password = null,
        ?string $customerId = null,
    ) {
    }

    public function createShipment(ShipmentRequest $request): CreatedShipment
    {
        if (self::REFUSED_POSTAL_CODE === trim($request->recipient->postalCode)) {
            throw MondialRelayException::fromErrors('shipment creation', ['10040' => 'Mock: the recipient postal code is refused.']);
        }

        $number = \sprintf('%08d', crc32($request->orderNumber ?? spl_object_hash($request)) % 100_000_000);
        $this->requests[$number] = $request;

        return new CreatedShipment($number, self::LABEL_URL_PREFIX . $number);
    }

    public function downloadLabel(CreatedShipment $shipment): string
    {
        if (!str_starts_with($shipment->labelUrl, self::LABEL_URL_PREFIX)) {
            throw new MondialRelayException(\sprintf('The Mondial Relay mock has no label at "%s".', $shipment->labelUrl));
        }

        $request = $this->requests[$shipment->number] ?? null;
        $lines = ['MONDIAL RELAY - MOCK LABEL', 'Shipment ' . $shipment->number];
        if (null !== $request) {
            $recipient = $request->recipient;
            $lines[] = trim(($recipient->firstName ?? '') . ' ' . ($recipient->lastName ?? '') . ' ' . ($recipient->company ?? ''));
            $lines[] = $recipient->street;
            $lines[] = $recipient->postalCode . ' ' . $recipient->city . ' ' . $recipient->countryCode;
            $lines[] = ShipmentRequest::DELIVERY_RELAY_POINT === $request->deliveryMode
                ? 'Relay point ' . $request->relayPointId
                : 'Home delivery';
            $lines[] = $request->weightGrams . ' g';
        }

        return self::pdf($lines);
    }

    /**
     * A minimal valid PDF (one A6 page, Helvetica) showing the lines.
     *
     * @param list<string> $lines
     */
    private static function pdf(array $lines): string
    {
        $text = "BT /F1 12 Tf 20 380 Td 16 TL\n";
        foreach ($lines as $line) {
            $ascii = (string) preg_replace('/[^\x20-\x7E]/', '?', ConnectShipmentClient::text($line, 60));
            $text .= '(' . strtr($ascii, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ") Tj T*\n";
        }
        $text .= 'ET';

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 298 420] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            "<< /Length " . \strlen($text) . " >>\nstream\n" . $text . "\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = \strlen($pdf);
            $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }

        $xref = \strlen($pdf);
        $pdf .= "xref\n0 " . (\count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= \sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . "trailer\n<< /Size " . (\count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}
