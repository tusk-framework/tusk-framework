<?php

namespace Tusk\Security\Crypto;

use Tusk\Contracts\Attributes\Service;

#[Service(scope: 'singleton')]
final class TokenHasher
{
    public function hash(string $token): string
    {
        if ($token === '') {
            throw new \InvalidArgumentException('Token cannot be empty.');
        }

        return hash('sha256', $token);
    }

    public function verify(string $plainToken, string $hashedToken): bool
    {
        if ($plainToken === '' || $hashedToken === '') {
            return false;
        }

        return hash_equals($hashedToken, hash('sha256', $plainToken));
    }
}
