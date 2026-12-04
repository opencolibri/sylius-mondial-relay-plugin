<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Client\Transport;

/**
 * Calls one method of the Mondial Relay SOAP web service. Kept apart from the client so the client can be tested
 * without the network, and so the SOAP client (which downloads the WSDL) is only built on the first call.
 */
interface TransportInterface
{
    /**
     * @param array<string, string> $parameters the method parameters, in the order the web service expects them
     *
     * @return object the "<method>Result" object of the response
     *
     * @throws \Throwable when the call fails (network error, SOAP fault…)
     */
    public function call(string $method, array $parameters): object;
}
