<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Client\Transport;

final class SoapTransport implements TransportInterface
{
    public const DEFAULT_WSDL = 'https://api.mondialrelay.com/Web_Services.asmx?WSDL';

    private ?\SoapClient $soapClient = null;

    /**
     * @param int $timeout seconds to wait for the connection and for the response
     */
    public function __construct(
        private readonly string $wsdl = self::DEFAULT_WSDL,
        private readonly int $timeout = 5,
    ) {
    }

    public function call(string $method, array $parameters): object
    {
        /** @var mixed $response */
        $response = $this->soapClient()->__soapCall($method, [$parameters]);

        $resultProperty = $method . 'Result';
        if (!\is_object($response) || !isset($response->{$resultProperty}) || !\is_object($response->{$resultProperty})) {
            throw new \UnexpectedValueException(\sprintf('The response of "%s" has no "%s".', $method, $resultProperty));
        }

        return $response->{$resultProperty};
    }

    private function soapClient(): \SoapClient
    {
        return $this->soapClient ??= new \SoapClient($this->wsdl, [
            'connection_timeout' => $this->timeout,
            'stream_context' => stream_context_create(['http' => ['timeout' => $this->timeout]]),
            'cache_wsdl' => \WSDL_CACHE_BOTH,
            'exceptions' => true,
            'encoding' => 'UTF-8',
        ]);
    }
}
