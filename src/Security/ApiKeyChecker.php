<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Decides whether the key that a caller sent is the key of this application.
 */
final class ApiKeyChecker
{
    public function __construct(
        // The expected key comes from the environment variable API_KEY.
        #[Autowire(env: 'API_KEY')]
        private readonly string $expectedKey,
    ) {
    }

    public function isValid(?string $givenKey): bool
    {
        // No key was sent, or no key is set for this application. The second case
        // matters: without it an empty key sent would match an empty key set, and a
        // forgotten setting would open the API to everyone.
        if ($givenKey === null || $this->expectedKey === '') {
            return false;
        }

        // hash_equals() takes the same time wherever the first difference is. A plain
        // === stops at the first wrong character, and the time it takes would tell an
        // attacker how many characters were already right.
        return hash_equals($this->expectedKey, $givenKey);
    }
}
