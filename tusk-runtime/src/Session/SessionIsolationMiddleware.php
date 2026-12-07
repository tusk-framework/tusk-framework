<?php

namespace Tusk\Runtime\Session;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tusk\Contracts\Attributes\Service;

/**
 * Isolates PHP's process-global session state ($_SESSION and active session ID)
 * across sequential requests handled by a persistent RoadRunner worker.
 */
#[Service(scope: 'singleton')]
final class SessionIsolationMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (session_status() === PHP_SESSION_NONE) {
            $_SESSION = [];
        }

        try {
            return $handler->handle($request);
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $_SESSION = [];

            if (session_status() === PHP_SESSION_NONE && ! headers_sent()) {
                @session_id('');
            }
        }
    }
}
