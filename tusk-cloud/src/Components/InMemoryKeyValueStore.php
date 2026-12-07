<?php

declare(strict_types=1);

namespace Tusk\Cloud\Components;

use Tusk\Contracts\Runtime\Capabilities\KeyValueStoreInterface;

final class InMemoryKeyValueStore implements KeyValueStoreInterface
{
    /** @var array<string, array{value: mixed, expiresAt: int|null}> */
    private array $entries = [];

    public function get(string $key, mixed $default = null): mixed
    {
        if (! $this->has($key)) {
            return $default;
        }

        return $this->entries[$key]['value'];
    }

    public function set(string $key, mixed $value, ?int $ttlSeconds = null): void
    {
        $expiresAt = $ttlSeconds !== null ? time() + $ttlSeconds : null;
        $this->entries[$key] = [
            'value' => $value,
            'expiresAt' => $expiresAt,
        ];
    }

    public function has(string $key): bool
    {
        if (! array_key_exists($key, $this->entries)) {
            return false;
        }

        $expiresAt = $this->entries[$key]['expiresAt'];
        if ($expiresAt !== null && $expiresAt <= time()) {
            unset($this->entries[$key]);

            return false;
        }

        return true;
    }

    public function delete(string $key): void
    {
        unset($this->entries[$key]);
    }

    public function clear(): void
    {
        $this->entries = [];
    }
}
