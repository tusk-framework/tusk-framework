<?php

declare(strict_types=1);

namespace Tusk\Cloud\Engine;

use Tusk\Contracts\Cloud\Engine\EngineClientException;
use Tusk\Contracts\Cloud\Engine\IncompatibleEngineApiException;

final readonly class EngineControlClientConfig
{
    public string $baseUrl;

    public function __construct(
        string $baseUrl,
        public string $apiVersion = 'v1',
        public ?string $bearerToken = null,
        public string $metricsPath = '/v1/metrics',
        public int $maxRetries = 1,
        public string $supportedVersion = 'v1',
    ) {
        $trimmed = rtrim($baseUrl, '/');
        $parts = parse_url($trimmed);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';

        if (($scheme !== 'http' && $scheme !== 'https') || $host === '') {
            throw new EngineClientException('Engine control base URL must be a valid HTTP or HTTPS URL.');
        }

        if ($this->apiVersion !== $this->supportedVersion) {
            throw new IncompatibleEngineApiException(sprintf(
                'Unsupported Engine Control API version "%s"; expected "%s".',
                $this->apiVersion,
                $this->supportedVersion,
            ));
        }

        if ($this->maxRetries < 0) {
            throw new EngineClientException('maxRetries must be non-negative.');
        }

        $this->baseUrl = $trimmed;
    }
}
