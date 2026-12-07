<?php

namespace Tusk\Core\Tests\Container;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tusk\Contracts\Attributes\Service;
use Tusk\Contracts\Container\ContainerInterface;
use Tusk\Core\Container\Container;
use Tusk\Core\Container\ContainerCompiler;
use Tusk\Foundation\Application;
use Tusk\Web\Router\RouterInterface;

class ContainerCircularAndCompiledTest extends TestCase
{
    public function test_container_detects_circular_dependencies(): void
    {
        $container = new Container();
        $container->register(CircularA::class);
        $container->register(CircularB::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Circular dependency detected');

        $container->get(CircularA::class);
    }

    public function test_compiled_container_has_checks_runtime_instances_and_container_interfaces(): void
    {
        $compiler = new ContainerCompiler();
        $code = $compiler->compile([], 'Tusk\Compiled', 'TestHasCompiledContainer');
        $tmpFile = tempnam(sys_get_temp_dir(), 'tusk_compiled_').'.php';
        file_put_contents($tmpFile, $code);
        require_once $tmpFile;
        @unlink($tmpFile);

        $class = 'Tusk\\Compiled\\TestHasCompiledContainer';
        $compiled = new $class();

        $this->assertTrue($compiled->has(ContainerInterface::class));
        $this->assertFalse($compiled->has(\stdClass::class));

        $compiled->instance(\stdClass::class, new \stdClass());
        $this->assertTrue($compiled->has(\stdClass::class));
    }

    public function test_application_builder_loads_compiled_router_artifact_when_enabled(): void
    {
        $baseDir = sys_get_temp_dir().'/tusk-aot-test-'.bin2hex(random_bytes(4));
        mkdir($baseDir.'/.tusk', 0755, true);

        $compiledRouterCode = <<<'PHP'
<?php
namespace Tusk\Compiled;
use Tusk\Web\Router\RouteMatch;
use Tusk\Web\Router\RouterInterface;
class CompiledRouter implements RouterInterface
{
    public function match(string $method, string $uri): ?RouteMatch
    {
        return null;
    }
}
PHP;
        file_put_contents($baseDir.'/.tusk/CompiledRouter.php', $compiledRouterCode);

        try {
            $app = Application::configure($baseDir)
                ->withCompiledArtifacts('.tusk')
                ->create();

            $this->assertInstanceOf(\Tusk\Compiled\CompiledRouter::class, $app->container()->get(RouterInterface::class));
        } finally {
            @unlink($baseDir.'/.tusk/CompiledRouter.php');
            @rmdir($baseDir.'/.tusk');
            @rmdir($baseDir);
        }
    }
}

#[Service]
final class CircularA
{
    public function __construct(public CircularB $b) {}
}

#[Service]
final class CircularB
{
    public function __construct(public CircularA $a) {}
}
