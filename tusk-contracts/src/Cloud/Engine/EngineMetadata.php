<?php

declare(strict_types=1);

namespace Tusk\Contracts\Cloud\Engine;

final readonly class EngineMetadata
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public string $version,
        public array $data,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }
}
