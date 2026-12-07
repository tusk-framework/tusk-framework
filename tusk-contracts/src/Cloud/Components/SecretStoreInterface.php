<?php

declare(strict_types=1);

namespace Tusk\Contracts\Cloud\Components;

interface SecretStoreInterface
{
    public function get(string $name): SecretValue;

    public function has(string $name): bool;
}
