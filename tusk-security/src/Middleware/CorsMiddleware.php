<?php

namespace Tusk\Security\Middleware;

use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tusk\Contracts\Attributes\Service;

#[Service(scope: 'singleton')]
final class CorsMiddleware implements MiddlewareInterface
{
    /**
     * @param list<string> $allowedOrigins
     * @param list<string> $allowedMethods
     * @param list<string> $allowedHeaders
     */
    public function __construct(
        private readonly array $allowedOrigins = [],
        private readonly array $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        private readonly array $allowedHeaders = ['Content-Type', 'Authorization', 'X-CSRF-Token'],
        private readonly bool $allowCredentials = false,
        private readonly int $maxAge = 600,
    ) {
        if ($this->allowCredentials && in_array('*', $this->allowedOrigins, true)) {
            throw new \InvalidArgumentException('Wildcard CORS origin "*" cannot be combined with allowCredentials=true.');
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $origin = $request->getHeaderLine('Origin');
        if ($origin === '' || ! $this->isOriginAllowed($origin)) {
            if (strtoupper($request->getMethod()) === 'OPTIONS' && $origin !== '') {
                return new Response(403);
            }

            return $handler->handle($request);
        }

        $allowOriginValue = in_array('*', $this->allowedOrigins, true) ? '*' : $origin;

        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            $response = (new Response(204))
                ->withHeader('Access-Control-Allow-Origin', $allowOriginValue)
                ->withHeader('Access-Control-Allow-Methods', implode(', ', $this->allowedMethods))
                ->withHeader('Access-Control-Allow-Headers', implode(', ', $this->allowedHeaders))
                ->withHeader('Access-Control-Max-Age', (string) $this->maxAge)
                ->withHeader('Vary', 'Origin');

            if ($this->allowCredentials) {
                $response = $response->withHeader('Access-Control-Allow-Credentials', 'true');
            }

            return $response;
        }

        $response = $handler->handle($request)
            ->withHeader('Access-Control-Allow-Origin', $allowOriginValue)
            ->withHeader('Vary', 'Origin');

        if ($this->allowCredentials) {
            $response = $response->withHeader('Access-Control-Allow-Credentials', 'true');
        }

        return $response;
    }

    private function isOriginAllowed(string $origin): bool
    {
        return in_array('*', $this->allowedOrigins, true)
            || in_array($origin, $this->allowedOrigins, true);
    }
}
