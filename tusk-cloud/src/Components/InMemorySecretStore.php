<?php

declare(strict_types=1);

namespace Tusk\Cloud\Components;

use Tusk\Contracts\Cloud\Components\SecretNotFoundException;
use Tusk\Contracts\Cloud\Components\SecretStoreInterface;
use Tusk\Contracts\Cloud\Components\SecretValue;

final class InMemorySecretStore implements SecretStoreInterface
{
    /** @var array<string, string> */
    private array $secrets;

    /**
     * @param array<string, string> $secrets
     */
    public function __construct(array $secrets = [])
    {
        $this->secrets = $secrets;
    }

    public function get(string $name): SecretValue
    {
        if (! array_key_exists($name, $this->secrets) || $this->secrets[$name] === '') {
            throw new SecretNotFoundException(sprintf('Secret "%s" is not configured.', $name));
        }

        return new SecretValue($this->secrets[$name]);
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->secrets) && $this->secrets[$name] !== '';
    }
}
