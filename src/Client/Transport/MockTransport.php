<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Client\Transport;

/**
 * Answers the relay point search like the Mondial Relay web service, without the network or credentials: for tests,
 * demos and local development (the "mock" option). Never use it in production.
 *
 * The answers are fixed, so a test can target a point:
 *
 * - a search returns up to five fictional relay points, nearest first, with the postal code, city and country
 *   searched; the number of a point is the postal code followed by its rank ("750101" is the first point of 75010);
 * - a lookup by number returns the same point, without the city (the number does not carry it);
 * - the postal code "00000" fails like an unreachable web service, to try the checkout without relay points.
 */
final class MockTransport implements TransportInterface
{
    public const OUTAGE_POSTAL_CODE = '00000';

    private const SEARCH_METHOD = 'WSI4_PointRelais_Recherche';

    /**
     * Name, second name line, street and distance in meters of each point, nearest first.
     */
    private const POINTS = [
        ['RELAIS DU COLIBRI', '', '1 RUE DES COLIBRIS', '120'],
        ['TABAC DE LA PLACE', 'PRESSE', '12 PLACE DU MARCHE', '350'],
        ['LIBRAIRIE DES ARCADES', '', '5 RUE DES ARCADES', '610'],
        ['LOCKER COLIBRI', '', '18 AVENUE DE LA GARE', '900'],
        ['PRESSING DU CENTRE', '', '27 BOULEVARD CENTRAL', '1400'],
    ];

    public function call(string $method, array $parameters): object
    {
        if (self::SEARCH_METHOD !== $method) {
            throw new \BadMethodCallException(\sprintf('The Mondial Relay mock only answers "%s", not "%s".', self::SEARCH_METHOD, $method));
        }

        $country = $parameters['Pays'] ?? '';
        $number = $parameters['NumPointRelais'] ?? '';

        if ('' !== $number) {
            return self::response(self::lookup($number, $country));
        }

        $postalCode = $parameters['CP'] ?? '';
        if (self::OUTAGE_POSTAL_CODE === $postalCode) {
            throw new \RuntimeException('The Mondial Relay mock simulates an unreachable web service for this postal code.');
        }

        $limit = max(1, (int) ($parameters['NombreResultats'] ?? \count(self::POINTS)));
        $city = strtoupper($parameters['Ville'] ?? '');

        $details = [];
        foreach (\array_slice(self::POINTS, 0, $limit) as $index => $point) {
            $details[] = self::detail($point, $index + 1, $postalCode, $city, $country);
        }

        return self::response($details);
    }

    /**
     * @return list<object>
     */
    private static function lookup(string $number, string $country): array
    {
        $rank = (int) substr($number, -1);
        $postalCode = substr($number, 0, -1);
        if ('' === $postalCode || !isset(self::POINTS[$rank - 1])) {
            return [];
        }

        return [self::detail(self::POINTS[$rank - 1], $rank, $postalCode, '', $country)];
    }

    /**
     * @param array{0: string, 1: string, 2: string, 3: string} $point
     */
    private static function detail(array $point, int $rank, string $postalCode, string $city, string $country): object
    {
        return (object) [
            'Num' => $postalCode . $rank,
            'LgAdr1' => $point[0],
            'LgAdr2' => $point[1],
            'LgAdr3' => $point[2],
            'LgAdr4' => '',
            'CP' => $postalCode,
            'Ville' => $city,
            'Pays' => $country,
            'Latitude' => '',
            'Longitude' => '',
            'Distance' => $point[3],
        ];
    }

    /**
     * @param list<object> $details
     */
    private static function response(array $details): object
    {
        return (object) [
            'STAT' => '0',
            'PointsRelais' => (object) ['PointRelais_Details' => $details],
        ];
    }
}
