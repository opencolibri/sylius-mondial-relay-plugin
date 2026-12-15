<?php

declare(strict_types=1);

namespace OpenColibri\SyliusMondialRelayPlugin\Exception;

/**
 * Thrown when Mondial Relay cannot be reached, or answers with an error status ("STAT" of the relay point search,
 * status codes of the shipment API).
 */
final class MondialRelayException extends \RuntimeException
{
    /**
     * @param string|null $status the status code Mondial Relay answered (the first one for the shipment API), null when it could not be reached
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

    /**
     * @param array<array-key, string> $errors the messages Mondial Relay answered, by error code
     */
    public static function fromErrors(string $operation, array $errors): self
    {
        $messages = [];
        foreach ($errors as $code => $message) {
            $messages[] = '' === $message ? (string) $code : \sprintf('%s (%s)', $message, $code);
        }

        return new self(
            \sprintf('Mondial Relay refused the %s: %s', $operation, implode('; ', $messages)),
            (string) array_key_first($errors),
        );
    }

    public static function fromTransport(string $method, \Throwable $previous): self
    {
        return new self(\sprintf('The Mondial Relay method "%s" could not be called: %s', $method, $previous->getMessage()), null, $previous);
    }
}
