<?php

declare(strict_types=1);

namespace Tusk\Cloud\Tests\Components;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tusk\Cloud\Components\EnvironmentSecretStore;
use Tusk\Cloud\Components\InMemorySecretStore;
use Tusk\Contracts\Cloud\Components\SecretNotFoundException;
use Tusk\Contracts\Cloud\Components\SecretStoreInterface;

final class SecretStoreContractTest extends TestCase
{
    private ?string $tempSecretFile = null;

    protected function tearDown(): void
    {
        unset($_ENV['TUSK_TEST_API_KEY'], $_ENV['TUSK_TEST_FILE_SECRET_FILE']);
        putenv('TUSK_TEST_API_KEY');
        putenv('TUSK_TEST_FILE_SECRET_FILE');

        if ($this->tempSecretFile !== null && is_file($this->tempSecretFile)) {
            unlink($this->tempSecretFile);
        }
    }

    /**
     * @return iterable<string, array{0: callable(): SecretStoreInterface}>
     */
    public static function storeProvider(): iterable
    {
        yield 'in-memory' => [static fn (): SecretStoreInterface => new InMemorySecretStore([
            'API_KEY' => 'secret-value-123',
        ])];

        yield 'environment' => [static function (): SecretStoreInterface {
            $_ENV['TUSK_TEST_API_KEY'] = 'secret-value-123';

            return new EnvironmentSecretStore('TUSK_TEST_');
        }];
    }

    #[DataProvider('storeProvider')]
    public function test_secret_store_contract_and_redaction(callable $factory): void
    {
        $store = $factory();

        self::assertTrue($store->has('API_KEY'));
        self::assertFalse($store->has('MISSING_KEY'));

        $secret = $store->get('API_KEY');
        self::assertSame('secret-value-123', $secret->reveal());
        self::assertSame('[REDACTED]', (string) $secret);
        self::assertSame(['value' => '[REDACTED]'], $secret->__debugInfo());
        self::assertSame('"[REDACTED]"', json_encode($secret, JSON_THROW_ON_ERROR));

        $this->expectException(SecretNotFoundException::class);
        $store->get('MISSING_KEY');
    }

    public function test_environment_secret_store_supports_file_suffix(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'tusk-secret-');
        self::assertIsString($file);
        $this->tempSecretFile = $file;
        file_put_contents($file, "file-secret-xyz\n");

        $_ENV['TUSK_TEST_FILE_SECRET_FILE'] = $file;
        $store = new EnvironmentSecretStore('TUSK_TEST_');

        self::assertTrue($store->has('FILE_SECRET'));
        self::assertSame('file-secret-xyz', $store->get('FILE_SECRET')->reveal());
    }
}
