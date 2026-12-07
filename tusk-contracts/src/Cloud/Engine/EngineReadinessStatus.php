<?php

declare(strict_types=1);

namespace Tusk\Contracts\Cloud\Engine;

final readonly class EngineReadinessStatus
{
    public function __construct(
        public string $version,
        public string $status,
        public string $engine,
        public string $reason,
        public string $message,
        public string $error,
        public int $desiredWorkers,
        public int $readyWorkers,
        public int $activeWorkers,
        public bool $workerCountsKnown,
        public string $timestamp,
    ) {}

    public function isReady(): bool
    {
        return $this->status === 'ready';
    }
}
