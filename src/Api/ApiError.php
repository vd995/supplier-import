<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * What the API answers when a request went wrong: a status code and a short message.
 */
final readonly class ApiError
{
    /**
     * @param array<string, string> $headers extra lines for the answer, such as the methods an address allows
     */
    private function __construct(
        public int $status,
        public string $message,
        public array $headers,
    ) {
    }

    /**
     * @param bool $debug true in development mode, where the real text of an unexpected error is shown
     */
    public static function from(\Throwable $error, bool $debug): self
    {
        // An error that already carries a status code: 404 for "not found", 400 for a
        // wrong value, and so on.
        if ($error instanceof HttpExceptionInterface) {
            return new self($error->getStatusCode(), self::messageFor($error), $error->getHeaders());
        }

        // Anything else is a fault in the application. Its details are in the log, and
        // they are not sent to whoever called the API.
        return new self(500, $debug ? $error->getMessage() : 'Internal server error.', []);
    }

    private static function messageFor(HttpExceptionInterface $error): string
    {
        return match ($error->getStatusCode()) {
            // Symfony's own texts for these two name PHP classes and whole addresses.
            404 => 'Not found.',
            405 => 'Method not allowed.',
            // The others, such as 400 and 413, carry a text written in this project.
            default => $error->getMessage(),
        };
    }
}
