<?php

namespace Tusk\Security\Crypto;

use Tusk\Contracts\Attributes\Service;

#[Service(scope: 'singleton')]
final class PasswordHasher
{
    private string|int $algorithm;

    /** @param array<string, mixed> $options */
    public function __construct(
        string|int|null $algorithm = null,
        private readonly array $options = [],
    ) {
        $this->algorithm = $algorithm ?? (defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    public function hash(string $plain): string
    {
        if ($plain === '') {
            throw new \InvalidArgumentException('Password cannot be empty.');
        }

        return password_hash($plain, $this->algorithm, $this->options);
    }

    public function verify(string $plain, string $hash): bool
    {
        if ($plain === '' || $hash === '') {
            return false;
        }

        return password_verify($plain, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, $this->algorithm, $this->options);
    }
}
