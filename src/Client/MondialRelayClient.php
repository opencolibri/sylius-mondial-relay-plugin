<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Client;

use OpenColibri\SyliusMondialRelayPlugin\Client\Transport\TransportInterface;
use OpenColibri\SyliusMondialRelayPlugin\Exception\MondialRelayException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Client of the relay point search of the Mondial Relay web service (API v1, SOAP): the REST API v2 (Connect) has
 * no relay point search.
 *
 * @see https://api.mondialrelay.com/Web_Services.asmx
 */
final class MondialRelayClient implements MondialRelayClientInterface
{
    private const SEARCH_METHOD = 'WSI4_PointRelais_Recherche';

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly TransportInterface $transport,
        private readonly string $brand,
        #[\SensitiveParameter]
        private readonly string $privateKey,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function searchRelayPoints(string $postalCode, string $countryCode, ?string $city = null, int $limit = 10): array
    {
        return $this->search([
            'Pays' => strtoupper($countryCode),
            'NumPointRelais' => '',
            'Ville' => $city ?? '',
            'CP' => (string) preg_replace('/\s+/', '', $postalCode),
            'NombreResultats' => (string) max(1, min($limit, 30)),
        ]);
    }

    public function findRelayPoint(string $id, string $countryCode): ?RelayPoint
    {
        foreach ($this->search([
            'Pays' => strtoupper($countryCode),
            'NumPointRelais' => $id,
            'Ville' => '',
            'CP' => '',
            'NombreResultats' => '1',
        ]) as $relayPoint) {
            if ($relayPoint->id === $id) {
                return $relayPoint;
            }
        }

        return null;
    }

    /**
     * @param array{Pays: string, NumPointRelais: string, Ville: string, CP: string, NombreResultats: string} $criteria
     *
     * @return list<RelayPoint>
     */
    private function search(array $criteria): array
    {
        // The web service signs the parameters in this exact order: keep every key, even the empty ones.
        $parameters = [
            'Enseigne' => $this->brand,
            'Pays' => $criteria['Pays'],
            'NumPointRelais' => $criteria['NumPointRelais'],
            'Ville' => $criteria['Ville'],
            'CP' => $criteria['CP'],
            'Latitude' => '',
            'Longitude' => '',
            'Taille' => '',
            'Poids' => '',
            'Action' => '',
            'DelaiEnvoi' => '0',
            'RayonRecherche' => '',
            'TypeActivite' => '',
            'NACE' => '',
            'NombreResultats' => $criteria['NombreResultats'],
        ];
        $parameters['Security'] = $this->sign($parameters);

        try {
            $result = $this->transport->call(self::SEARCH_METHOD, $parameters);
        } catch (\Throwable $e) {
            $this->logger->error('Mondial Relay could not be reached', ['method' => self::SEARCH_METHOD, 'exception' => $e]);

            throw MondialRelayException::fromTransport(self::SEARCH_METHOD, $e);
        }

        $status = self::string($result, 'STAT');
        if ('0' !== $status) {
            $this->logger->warning('Mondial Relay answered with an error status', [
                'method' => self::SEARCH_METHOD,
                'status' => $status,
                'country' => $criteria['Pays'],
            ]);

            throw MondialRelayException::fromStatus(self::SEARCH_METHOD, $status);
        }

        $details = isset($result->PointsRelais) && \is_object($result->PointsRelais)
            ? ($result->PointsRelais->PointRelais_Details ?? [])
            : [];

        // SOAP decodes a list of one element as the element itself.
        if (\is_object($details)) {
            $details = [$details];
        }

        $relayPoints = [];
        foreach (\is_array($details) ? $details : [] as $detail) {
            if (\is_object($detail) && '' !== self::string($detail, 'Num')) {
                $relayPoints[] = self::relayPoint($detail);
            }
        }

        return $relayPoints;
    }

    /**
     * The "Security" parameter: the upper-case MD5 of the parameter values, in order, followed by the private key.
     *
     * @param array<string, string> $parameters
     */
    private function sign(array $parameters): string
    {
        return strtoupper(md5(implode('', $parameters) . $this->privateKey));
    }

    private static function relayPoint(object $detail): RelayPoint
    {
        $name = trim(self::string($detail, 'LgAdr1') . ' ' . self::string($detail, 'LgAdr2'));
        $street = self::string($detail, 'LgAdr3');
        if ('' === $street) {
            $street = self::string($detail, 'LgAdr4');
        }

        $distance = self::string($detail, 'Distance');

        return new RelayPoint(
            id: self::string($detail, 'Num'),
            name: $name,
            street: $street,
            postalCode: self::string($detail, 'CP'),
            city: self::string($detail, 'Ville'),
            countryCode: self::string($detail, 'Pays'),
            latitude: self::coordinate(self::string($detail, 'Latitude')),
            longitude: self::coordinate(self::string($detail, 'Longitude')),
            distanceMeters: ctype_digit($distance) ? (int) $distance : null,
        );
    }

    /**
     * The web service writes the decimals with a comma ("48,8566000").
     */
    private static function coordinate(string $value): ?string
    {
        $value = str_replace(',', '.', $value);

        return is_numeric($value) ? $value : null;
    }

    /**
     * Reads a field of a SOAP response object, trimmed of the fixed-width padding.
     */
    private static function string(object $object, string $property): string
    {
        $value = $object->{$property} ?? null;

        return \is_scalar($value) ? trim((string) $value) : '';
    }
}
