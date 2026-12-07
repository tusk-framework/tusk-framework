<?php

namespace Tusk\Core\Tests\Container;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tusk\Contracts\Attributes\Service;
use Tusk\Core\Container\Container;
use Tusk\Core\Container\ContainerCompiler;

class ContainerCaptiveDependencyTest extends TestCase
{
    public function test_container_rejects_singleton_depending_on_request_scoped_service(): void
    {
        $container = new Container();
        $container->register(RequestScopedContext::class);
        $container->register(SingletonCaptiveConsumer::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Captive dependency detected');

        $container->get(SingletonCaptiveConsumer::class);
    }

    public function test_compiler_rejects_singleton_depending_on_request_scoped_service(): void
    {
        $compiler = new ContainerCompiler();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Captive dependency detected');

        $compiler->compile([
            [
                'class' => RequestScopedContext::class,
                'scope' => 'request',
                'dependencies' => [],
            ],
            [
                'class' => SingletonCaptiveConsumer::class,
                'scope' => 'singleton',
                'dependencies' => [RequestScopedContext::class],
            ],
        ]);
    }
}

#[Service(scope: 'request')]
final class RequestScopedContext
{
}

#[Service(scope: 'singleton')]
final class SingletonCaptiveConsumer
{
    public function __construct(public RequestScopedContext $context)
    {
    }
}
