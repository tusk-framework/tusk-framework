<?php

declare(strict_types=1);

namespace Tusk\Cloud\Components;

use Tusk\Contracts\Cloud\Components\ComponentUnavailableException;
use Tusk\Contracts\Cloud\Components\SecretStoreInterface;
use Tusk\Contracts\Runtime\Capabilities\KeyValueStoreInterface;
use Tusk\Contracts\Runtime\Capabilities\LockInterface;

final class ComponentProviderRegistry
{
    private ?SecretStoreInterface $secretStore = null;

    private ?KeyValueStoreInterface $kvStore = null;

    private ?LockInterface $lock = null;

    public function __construct(
        private readonly bool $productionMode = false,
    ) {}

    public function registerSecretStore(SecretStoreInterface $provider): void
    {
        if ($this->productionMode && $provider instanceof InMemorySecretStore) {
            throw new ComponentUnavailableException('InMemorySecretStore cannot be used in production mode.');
        }

        $this->secretStore = $provider;
    }

    public function registerKeyValueStore(KeyValueStoreInterface $provider): void
    {
        if ($this->productionMode && $provider instanceof InMemoryKeyValueStore) {
            throw new ComponentUnavailableException('InMemoryKeyValueStore cannot be used in production mode.');
        }

        $this->kvStore = $provider;
    }

    public function registerLock(LockInterface $provider): void
    {
        if ($this->productionMode && $provider instanceof InMemoryLock) {
            throw new ComponentUnavailableException('InMemoryLock cannot be used in production mode.');
        }

        $this->lock = $provider;
    }

    public function secrets(): SecretStoreInterface
    {
        if ($this->secretStore === null) {
            throw new ComponentUnavailableException('SecretStoreInterface provider is not configured.');
        }

        return $this->secretStore;
    }

    public function kv(): KeyValueStoreInterface
    {
        if ($this->kvStore === null) {
            throw new ComponentUnavailableException('KeyValueStoreInterface provider is not configured.');
        }

        return $this->kvStore;
    }

    public function lock(): LockInterface
    {
        if ($this->lock === null) {
            throw new ComponentUnavailableException('LockInterface provider is not configured.');
        }

        return $this->lock;
    }
}
