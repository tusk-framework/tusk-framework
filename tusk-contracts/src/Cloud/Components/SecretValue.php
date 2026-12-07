<?php

declare(strict_types=1);

namespace Tusk\Contracts\Cloud\Components;

use JsonSerializable;

final readonly class SecretValue implements JsonSerializable
{
    public function __construct(
        private string $value,
    ) {}

    public function reveal(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return '[REDACTED]';
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => '[REDACTED]'];
    }

    public function jsonSerialize(): string
    {
        return '[REDACTED]';
    }
}
