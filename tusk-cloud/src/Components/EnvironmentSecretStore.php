<?php

declare(strict_types=1);

namespace Tusk\Cloud\Components;

use Tusk\Contracts\Cloud\Components\SecretNotFoundException;
use Tusk\Contracts\Cloud\Components\SecretStoreInterface;
use Tusk\Contracts\Cloud\Components\SecretValue;

final class EnvironmentSecretStore implements SecretStoreInterface
{
    public function __construct(
        private readonly string $prefix = '',
    ) {}

    public function get(string $name): SecretValue
    {
        $resolved = $this->resolve($name);
        if ($resolved === null) {
            throw new SecretNotFoundException(sprintf('Secret "%s" is not configured.', $name));
        }

        return new SecretValue($resolved);
    }

    public function has(string $name): bool
    {
        return $this->resolve($name) !== null;
    }

    private function resolve(string $name): ?string
    {
        if ($name === '' || preg_match('/\A[A-Za-z0-9_]+\z/', $name) !== 1) {
            return null;
        }

        $envKey = $this->prefix.$name;
        $fileEnvKey = $envKey.'_FILE';

        $filePath = $this->readEnv($fileEnvKey);
        if ($filePath !== null && is_file($filePath) && is_readable($filePath)) {
            $contents = file_get_contents($filePath);
            if ($contents !== false) {
                $trimmed = rtrim($contents, "\r\n");

                return $trimmed !== '' ? $trimmed : null;
            }
        }

        $value = $this->readEnv($envKey);

        return $value !== null && $value !== '' ? $value : null;
    }

    private function readEnv(string $key): ?string
    {
        if (array_key_exists($key, $_ENV) && is_string($_ENV[$key])) {
            return $_ENV[$key];
        }

        $val = getenv($key);

        return is_string($val) ? $val : null;
    }
}
