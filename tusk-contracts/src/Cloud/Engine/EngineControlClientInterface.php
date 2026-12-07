<?php

declare(strict_types=1);

namespace Tusk\Contracts\Cloud\Engine;

interface EngineControlClientInterface
{
    public function health(): EngineHealthStatus;

    public function ready(): EngineReadinessStatus;

    public function metadata(): EngineMetadata;

    public function metrics(): string;
}
