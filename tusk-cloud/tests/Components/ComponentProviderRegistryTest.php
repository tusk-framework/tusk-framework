<?php

declare(strict_types=1);

namespace Tusk\Cloud\Tests\Components;

use PHPUnit\Framework\TestCase;
use Tusk\Cloud\Components\ComponentProviderRegistry;
use Tusk\Cloud\Components\EnvironmentSecretStore;
use Tusk\Cloud\Components\InMemoryKeyValueStore;
use Tusk\Cloud\Components\InMemoryLock;
use Tusk\Cloud\Components\InMemorySecretStore;
use Tusk\Contracts\Cloud\Components\ComponentUnavailableException;

final class ComponentProviderRegistryTest extends TestCase
{
    public function test_in_memory_kv_and_lock_providers_work_for_dev_and_tests(): void
    {
        $kv = new InMemoryKeyValueStore();
        self::assertFalse($kv->has('k1'));
        self::assertSame('fallback', $kv->get('k1', 'fallback'));

        $kv->set('k1', 'v1', 60);
        self::assertTrue($kv->has('k1'));
        self::assertSame('v1', $kv->get('k1'));

        $kv->set('expired', 'v2', 0);
        self::assertFalse($kv->has('expired'));

        $kv->delete('k1');
        self::assertFalse($kv->has('k1'));

        $lock = new InMemoryLock();
        self::assertTrue($lock->acquire('job:1', 10));
        self::assertFalse($lock->acquire('job:1', 10));
        $lock->release('job:1');
        self::assertSame('done', $lock->withLock('job:1', static fn (): string => 'done'));
    }

    public function test_registry_blocks_in_memory_fallback_in_production_and_fails_on_missing(): void
    {
        $prod = new ComponentProviderRegistry(productionMode: true);
        $prod->registerSecretStore(new EnvironmentSecretStore('APP_'));
        self::assertInstanceOf(EnvironmentSecretStore::class, $prod->secrets());

        try {
            $prod->registerSecretStore(new InMemorySecretStore());
            self::fail('Expected ComponentUnavailableException for InMemorySecretStore in production.');
        } catch (ComponentUnavailableException $e) {
            self::assertStringContainsString('production', $e->getMessage());
        }

        try {
            $prod->registerKeyValueStore(new InMemoryKeyValueStore());
            self::fail('Expected ComponentUnavailableException for InMemoryKeyValueStore in production.');
        } catch (ComponentUnavailableException $e) {
            self::assertStringContainsString('production', $e->getMessage());
        }

        try {
            $prod->registerLock(new InMemoryLock());
            self::fail('Expected ComponentUnavailableException for InMemoryLock in production.');
        } catch (ComponentUnavailableException $e) {
            self::assertStringContainsString('production', $e->getMessage());
        }

        $this->expectException(ComponentUnavailableException::class);
        $prod->kv();
    }
}
