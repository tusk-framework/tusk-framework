<?php

namespace Tusk\Security\Middleware;

use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tusk\Contracts\Attributes\Service;

#[Service(scope: 'singleton')]
final class CsrfMiddleware implements MiddlewareInterface
{
    public const FORM_FIELD = '_csrf_token';

    public const HEADER_NAME = 'X-CSRF-Token';

    private const SESSION_KEY = '_tusk_csrf_token';

    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * @param list<string> $excludedPrefixes
     */
    public function __construct(
        private readonly array $excludedPrefixes = [],
    ) {}

    public static function token(): string
    {
        $existing = $_SESSION[self::SESSION_KEY] ?? null;
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;

        return $token;
    }

    public static function field(): string
    {
        $escaped = htmlspecialchars(self::token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<input type="hidden" name="'.self::FORM_FIELD.'" value="'.$escaped.'">';
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        foreach ($this->excludedPrefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($path, $prefix)) {
                return $handler->handle($request);
            }
        }

        $method = strtoupper($request->getMethod());
        if (in_array($method, self::SAFE_METHODS, true)) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                self::token();
            }

            return $handler->handle($request);
        }

        $expected = $_SESSION[self::SESSION_KEY] ?? null;
        $provided = $this->extractToken($request);

        if (! is_string($expected) || $expected === '' || $provided === null || ! hash_equals($expected, $provided)) {
            $body = json_encode([
                'type' => 'about:blank',
                'title' => 'Forbidden',
                'status' => 403,
                'detail' => 'Invalid or missing CSRF token.',
            ], JSON_THROW_ON_ERROR);

            return new Response(403, ['Content-Type' => 'application/problem+json'], $body);
        }

        return $handler->handle($request);
    }

    private function extractToken(ServerRequestInterface $request): ?string
    {
        $body = $request->getParsedBody();
        if (is_array($body) && isset($body[self::FORM_FIELD]) && is_string($body[self::FORM_FIELD])) {
            return $body[self::FORM_FIELD];
        }

        $header = $request->getHeaderLine(self::HEADER_NAME);

        return $header !== '' ? trim($header) : null;
    }
}
