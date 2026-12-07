<?php

declare(strict_types=1);

namespace Tusk\Cloud\Engine;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Tusk\Contracts\Cloud\Engine\EngineClientException;
use Tusk\Contracts\Cloud\Engine\EngineControlClientInterface;
use Tusk\Contracts\Cloud\Engine\EngineHealthStatus;
use Tusk\Contracts\Cloud\Engine\EngineMetadata;
use Tusk\Contracts\Cloud\Engine\EngineReadinessStatus;
use Tusk\Contracts\Cloud\Engine\IncompatibleEngineApiException;
use Tusk\Contracts\Cloud\Engine\UnsupportedEngineOperationException;

final class HttpEngineControlClient implements EngineControlClientInterface
{
    private const SUPPORTED_OPERATIONS = ['health', 'ready', 'metadata', 'metrics'];

    private readonly RequestFactoryInterface $requestFactory;

    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly EngineControlClientConfig $config,
        ?RequestFactoryInterface $requestFactory = null,
    ) {
        $this->requestFactory = $requestFactory ?? new Psr17Factory();
    }

    public function health(): EngineHealthStatus
    {
        $payload = $this->getJson('/'.$this->config->apiVersion.'/healthz', allow503Payload: true);

        return new EngineHealthStatus(
            version: (string) ($payload['version'] ?? ''),
            status: (string) ($payload['status'] ?? 'unavailable'),
            engine: (string) ($payload['engine'] ?? ''),
            timestamp: (string) ($payload['timestamp'] ?? ''),
        );
    }

    public function ready(): EngineReadinessStatus
    {
        $payload = $this->getJson('/'.$this->config->apiVersion.'/readyz', allow503Payload: true);
        $workers = is_array($payload['workers'] ?? null) ? $payload['workers'] : [];

        return new EngineReadinessStatus(
            version: (string) ($payload['version'] ?? ''),
            status: (string) ($payload['status'] ?? 'not_ready'),
            engine: (string) ($payload['engine'] ?? ''),
            reason: (string) ($payload['reason'] ?? ''),
            message: (string) ($payload['message'] ?? ''),
            error: (string) ($payload['error'] ?? ''),
            desiredWorkers: (int) ($workers['desired'] ?? 0),
            readyWorkers: (int) ($workers['ready'] ?? 0),
            activeWorkers: (int) ($workers['active'] ?? 0),
            workerCountsKnown: (bool) ($workers['known'] ?? false),
            timestamp: (string) ($payload['timestamp'] ?? ''),
        );
    }

    public function metadata(): EngineMetadata
    {
        $payload = $this->getJson('/'.$this->config->apiVersion.'/metadata', allow503Payload: false);

        return new EngineMetadata(
            version: (string) ($payload['version'] ?? ''),
            data: $payload,
        );
    }

    public function metrics(): string
    {
        $path = '/'.ltrim($this->config->metricsPath, '/');
        $response = $this->sendGet($path, 'text/plain', allow503Payload: false);

        return (string) $response->getBody();
    }

    public function assertSupportedOperation(string $operation): void
    {
        if (! in_array($operation, self::SUPPORTED_OPERATIONS, true)) {
            throw new UnsupportedEngineOperationException(sprintf(
                'Engine Control API operation "%s" is not supported in %s.',
                $operation,
                $this->config->apiVersion,
            ));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getJson(string $path, bool $allow503Payload): array
    {
        $response = $this->sendGet($path, 'application/json', $allow503Payload);
        $raw = (string) $response->getBody();

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new EngineClientException($this->redact('Invalid JSON from Engine Control API: '.$e->getMessage()), 0, $e);
        }

        if (! is_array($decoded)) {
            throw new EngineClientException('Engine Control API returned a non-object JSON payload.');
        }

        $version = (string) ($decoded['version'] ?? '');
        if ($version !== $this->config->supportedVersion) {
            throw new IncompatibleEngineApiException(sprintf(
                'Incompatible Engine Control API response version "%s"; expected "%s".',
                $version,
                $this->config->supportedVersion,
            ));
        }

        return $decoded;
    }

    private function sendGet(string $path, string $accept, bool $allow503Payload): ResponseInterface
    {
        $url = $this->config->baseUrl.$path;
        $attempts = 0;

        while (true) {
            $attempts++;
            $request = $this->requestFactory->createRequest('GET', $url)
                ->withHeader('Accept', $accept);

            if ($this->config->bearerToken !== null && $this->config->bearerToken !== '') {
                $request = $request->withHeader('Authorization', 'Bearer '.$this->config->bearerToken);
            }

            try {
                $response = $this->httpClient->sendRequest($request);
            } catch (ClientExceptionInterface $e) {
                if ($attempts <= $this->config->maxRetries) {
                    continue;
                }

                throw new EngineClientException(
                    $this->redact(sprintf('Engine Control API request to %s failed: %s', $path, $e->getMessage())),
                    0,
                    $e,
                );
            }

            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return $response;
            }

            if ($status === 503 && $allow503Payload) {
                return $response;
            }

            if (($status === 502 || $status === 503 || $status === 504) && $attempts <= $this->config->maxRetries) {
                continue;
            }

            if ($status === 404 || $status === 501) {
                throw new UnsupportedEngineOperationException(sprintf(
                    'Engine Control API endpoint %s is not supported (HTTP %d).',
                    $path,
                    $status,
                ));
            }

            throw new EngineClientException(sprintf(
                'Engine Control API endpoint %s returned HTTP %d.',
                $path,
                $status,
            ));
        }
    }

    private function redact(string $message): string
    {
        if ($this->config->bearerToken !== null && $this->config->bearerToken !== '') {
            return str_replace($this->config->bearerToken, '[REDACTED]', $message);
        }

        return $message;
    }
}
