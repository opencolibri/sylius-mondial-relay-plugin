<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Exception;

/**
 * Thrown when the Mondial Relay web service cannot be reached or answers with an error status ("STAT").
 */
final class MondialRelayException extends \RuntimeException
{
    /**
     * @param string|null $status the "STAT" code the web service answered, null when it could not be reached
     */
    public function __construct(
        string $message,
        public readonly ?string $status = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromStatus(string $method, string $status): self
    {
        return new self(\sprintf('The Mondial Relay method "%s" answered with the error status %s.', $method, $status), $status);
    }

    public static function fromTransport(string $method, \Throwable $previous): self
    {
        return new self(\sprintf('The Mondial Relay method "%s" could not be called: %s', $method, $previous->getMessage()), null, $previous);
    }
}
