<?php

declare(strict_types=1);

namespace Tusk\Cloud\Tests\Engine;

use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Tusk\Cloud\Engine\EngineControlClientConfig;
use Tusk\Cloud\Engine\HttpEngineControlClient;
use Tusk\Contracts\Cloud\Engine\EngineClientException;
use Tusk\Contracts\Cloud\Engine\IncompatibleEngineApiException;
use Tusk\Contracts\Cloud\Engine\UnsupportedEngineOperationException;

final class EngineControlClientTest extends TestCase
{
    public function test_health_ready_metadata_and_metrics_succeed_with_bearer_auth(): void
    {
        $requests = [];
        $client = $this->fakeClient(function (RequestInterface $request) use (&$requests): ResponseInterface {
            $requests[] = $request;

            return match ($request->getUri()->getPath()) {
                '/v1/healthz' => new Response(200, [], json_encode([
                    'version' => 'v1',
                    'status' => 'ok',
                    'engine' => 'running',
                    'timestamp' => '2026-12-07T00:00:00Z',
                ], JSON_THROW_ON_ERROR)),
                '/v1/readyz' => new Response(503, [], json_encode([
                    'version' => 'v1',
                    'status' => 'not_ready',
                    'error' => 'not_ready',
                    'reason' => 'no_workers',
                    'message' => 'no worker is ready',
                    'engine' => 'running',
                    'workers' => ['desired' => 2, 'ready' => 0, 'active' => 0, 'known' => true],
                    'timestamp' => '2026-12-07T00:00:00Z',
                ], JSON_THROW_ON_ERROR)),
                '/v1/metadata' => new Response(200, [], json_encode([
                    'version' => 'v1',
                    'runtime' => 'roadrunner',
                    'pid' => 1234,
                ], JSON_THROW_ON_ERROR)),
                '/v1/metrics' => new Response(200, [], "# TYPE tusk_workers gauge\ntusk_workers 2\n"),
                default => new Response(404),
            };
        });

        $sdk = new HttpEngineControlClient(
            $client,
            new EngineControlClientConfig('http://127.0.0.1:9091', bearerToken: 'super-secret-token'),
        );

        $health = $sdk->health();
        self::assertTrue($health->isHealthy());
        self::assertSame('running', $health->engine);

        $ready = $sdk->ready();
        self::assertFalse($ready->isReady());
        self::assertSame('no_workers', $ready->reason);
        self::assertSame(2, $ready->desiredWorkers);
        self::assertTrue($ready->workerCountsKnown);

        $metadata = $sdk->metadata();
        self::assertSame('roadrunner', $metadata->get('runtime'));

        $metrics = $sdk->metrics();
        self::assertStringContainsString('tusk_workers 2', $metrics);

        self::assertCount(4, $requests);
        foreach ($requests as $request) {
            self::assertSame('Bearer super-secret-token', $request->getHeaderLine('Authorization'));
        }
    }

    public function test_retries_transient_transport_failure_and_redacts_token_on_error(): void
    {
        $attempts = 0;
        $client = $this->fakeClient(function () use (&$attempts): ResponseInterface {
            $attempts++;
            if ($attempts === 1) {
                throw new class('transient failure with super-secret-token') extends RuntimeException implements ClientExceptionInterface {};
            }

            return new Response(200, [], json_encode([
                'version' => 'v1',
                'status' => 'ok',
                'engine' => 'running',
                'timestamp' => '2026-12-07T00:00:00Z',
            ], JSON_THROW_ON_ERROR));
        });

        $sdk = new HttpEngineControlClient(
            $client,
            new EngineControlClientConfig('http://127.0.0.1:9091', bearerToken: 'super-secret-token', maxRetries: 1),
        );

        self::assertTrue($sdk->health()->isHealthy());
        self::assertSame(2, $attempts);

        $alwaysFails = $this->fakeClient(function (): ResponseInterface {
            throw new class('leak super-secret-token in error') extends RuntimeException implements ClientExceptionInterface {};
        });
        $failingSdk = new HttpEngineControlClient(
            $alwaysFails,
            new EngineControlClientConfig('http://127.0.0.1:9091', bearerToken: 'super-secret-token', maxRetries: 0),
        );

        try {
            $failingSdk->health();
            self::fail('Expected EngineClientException.');
        } catch (EngineClientException $e) {
            self::assertStringNotContainsString('super-secret-token', $e->getMessage());
            self::assertStringContainsString('[REDACTED]', $e->getMessage());
        }
    }

    public function test_rejects_incompatible_api_version_and_unsupported_operations(): void
    {
        try {
            new EngineControlClientConfig('http://127.0.0.1:9091', apiVersion: 'v2');
            self::fail('Expected IncompatibleEngineApiException.');
        } catch (IncompatibleEngineApiException $e) {
            self::assertStringContainsString('v2', $e->getMessage());
        }

        $client = $this->fakeClient(fn (): ResponseInterface => new Response(200, [], json_encode([
            'version' => 'v99',
            'status' => 'ok',
        ], JSON_THROW_ON_ERROR)));

        $sdk = new HttpEngineControlClient($client, new EngineControlClientConfig('http://127.0.0.1:9091'));

        try {
            $sdk->health();
            self::fail('Expected IncompatibleEngineApiException.');
        } catch (IncompatibleEngineApiException $e) {
            self::assertStringContainsString('v99', $e->getMessage());
        }

        $this->expectException(UnsupportedEngineOperationException::class);
        $sdk->assertSupportedOperation('pubsub.publish');
    }

    private function fakeClient(callable $handler): ClientInterface
    {
        return new class($handler) implements ClientInterface {
            /** @var callable */
            private $handler;

            public function __construct(callable $handler)
            {
                $this->handler = $handler;
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                return ($this->handler)($request);
            }
        };
    }
}
