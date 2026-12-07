<?php

declare(strict_types=1);

namespace Tusk\Contracts\Cloud\Engine;

final readonly class EngineHealthStatus
{
    public function __construct(
        public string $version,
        public string $status,
        public string $engine,
        public string $timestamp,
    ) {}

    public function isHealthy(): bool
    {
        return $this->status === 'ok';
    }
}
