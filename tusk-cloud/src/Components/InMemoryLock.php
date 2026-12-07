<?php

declare(strict_types=1);

namespace Tusk\Cloud\Components;

use Tusk\Contracts\Runtime\Capabilities\LockInterface;

final class InMemoryLock implements LockInterface
{
    /** @var array<string, int|null> */
    private array $locks = [];

    public function acquire(string $name, ?int $ttlSeconds = null): bool
    {
        if (array_key_exists($name, $this->locks)) {
            $expiresAt = $this->locks[$name];
            if ($expiresAt === null || $expiresAt > time()) {
                return false;
            }
        }

        $this->locks[$name] = $ttlSeconds !== null ? time() + $ttlSeconds : null;

        return true;
    }

    public function release(string $name): void
    {
        unset($this->locks[$name]);
    }

    public function withLock(string $name, callable $handler, ?int $ttlSeconds = null): mixed
    {
        if (! $this->acquire($name, $ttlSeconds)) {
            throw new \RuntimeException(sprintf('Unable to acquire lock "%s".', $name));
        }

        try {
            return $handler();
        } finally {
            $this->release($name);
        }
    }
}
