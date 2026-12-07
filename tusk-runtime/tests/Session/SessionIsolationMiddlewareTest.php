<?php

namespace Tusk\Runtime\Tests\Session;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tusk\Runtime\Session\SessionIsolationMiddleware;

class SessionIsolationMiddlewareTest extends TestCase
{
    private string $savePath;

    protected function setUp(): void
    {
        $this->savePath = sys_get_temp_dir().'/tusk-session-test-'.bin2hex(random_bytes(6));
        mkdir($this->savePath, 0700, true);
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $_SESSION = [];

        foreach (glob($this->savePath.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->savePath);
    }

    /**
     * @runInSeparateProcess
     */
    public function test_isolates_and_persists_sessions_across_sequential_requests_including_exceptions(): void
    {
        ini_set('session.save_path', $this->savePath);
        ini_set('session.use_cookies', '0');
        ini_set('session.use_only_cookies', '0');

        $middleware = new SessionIsolationMiddleware();

        // Request 1: user A starts a session and writes state
        $middleware->process(new ServerRequest('GET', '/a'), new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                session_id('session-alice');
                session_start();
                $_SESSION['user'] = 'alice';

                return new Response(200);
            }
        });

        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame([], $_SESSION);

        // Request 2: throws an exception after starting session for user B
        try {
            $middleware->process(new ServerRequest('GET', '/b'), new class implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    if (! empty($_SESSION)) {
                        throw new \RuntimeException('Leaked $_SESSION from previous request!');
                    }
                    session_id('session-bob');
                    session_start();
                    $_SESSION['user'] = 'bob';
                    throw new \RuntimeException('Simulated handler failure');
                }
            });
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated handler failure', $e->getMessage());
        }

        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame([], $_SESSION);

        // Request 3: user A returns and still has persisted data without seeing user B's state
        $observed = null;
        $middleware->process(new ServerRequest('GET', '/a-return'), new class($observed) implements RequestHandlerInterface {
            public function __construct(private mixed &$observed) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                session_id('session-alice');
                session_start();
                $this->observed = $_SESSION['user'] ?? null;

                return new Response(200);
            }
        });

        $this->assertSame('alice', $observed);
        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame([], $_SESSION);
    }
}
