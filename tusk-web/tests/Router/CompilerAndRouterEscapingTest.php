<?php

namespace Tusk\Web\Tests\Router;

use PHPUnit\Framework\TestCase;
use Tusk\Web\Router\RouteCompiler;
use Tusk\Web\Router\Router;

class CompilerAndRouterEscapingTest extends TestCase
{
    public function test_router_match_escapes_regex_metacharacters(): void
    {
        $router = new Router();
        $router->addRoute(['GET'], '/api/v1.0/users/{id}', ['UserController', 'show']);

        $this->assertNotNull($router->match('GET', '/api/v1.0/users/42'));
        $this->assertNull($router->match('GET', '/api/v1X0/users/42'));
    }

    public function test_route_compiler_escapes_single_quotes_and_rejects_invalid_identifiers(): void
    {
        $compiler = new RouteCompiler();
        $code = $compiler->compile([
            'GET' => [
                "#^/it's/test$#" => [
                    'class' => "App\\Controller\\TestController",
                    'method' => 'index',
                    'middleware' => [],
                ],
            ],
        ], 'Tusk\Compiled', 'TestEscapedRouter');

        $this->assertStringContainsString("'#^/it\'s/test$#'", $code);

        $this->expectException(\InvalidArgumentException::class);
        $compiler->compile([], 'Bad;Namespace', 'CompiledRouter');
    }
}
