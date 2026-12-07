<?php

namespace Tusk\Security\Tests;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tusk\Security\Crypto\PasswordHasher;
use Tusk\Security\Crypto\TokenHasher;
use Tusk\Security\Middleware\CorsMiddleware;
use Tusk\Security\Middleware\CsrfMiddleware;
use Tusk\Security\Middleware\SecurityHeadersMiddleware;

class SecurityPrimitivesTest extends TestCase
{
    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function test_password_hasher_and_token_hasher(): void
    {
        $passwords = new PasswordHasher();
        $hash = $passwords->hash('correct-horse-battery-staple');
        $this->assertTrue($passwords->verify('correct-horse-battery-staple', $hash));
        $this->assertFalse($passwords->verify('wrong', $hash));
        $this->assertFalse($passwords->needsRehash($hash));

        $tokens = new TokenHasher();
        $digest = $tokens->hash('api-secret-token');
        $this->assertTrue($tokens->verify('api-secret-token', $digest));
        $this->assertFalse($tokens->verify('other', $digest));
    }

    public function test_security_headers_middleware_adds_defaults_without_overwriting(): void
    {
        $middleware = new SecurityHeadersMiddleware(
            contentSecurityPolicy: "default-src 'self'",
            strictTransportSecurity: 'max-age=31536000',
        );

        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200, ['X-Frame-Options' => 'SAMEORIGIN']);
            }
        };

        $response = $middleware->process(new ServerRequest('GET', '/'), $handler);
        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $response->getHeaderLine('X-Frame-Options'));
        $this->assertSame("default-src 'self'", $response->getHeaderLine('Content-Security-Policy'));
        $this->assertSame('max-age=31536000', $response->getHeaderLine('Strict-Transport-Security'));
    }

    public function test_cors_middleware_allows_configured_origin_and_rejects_disallowed(): void
    {
        $middleware = new CorsMiddleware(
            allowedOrigins: ['https://app.example.test'],
            allowCredentials: true,
        );
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };

        $preflight = $middleware->process(
            new ServerRequest('OPTIONS', '/api', ['Origin' => 'https://app.example.test']),
            $handler,
        );
        $this->assertSame(204, $preflight->getStatusCode());
        $this->assertSame('https://app.example.test', $preflight->getHeaderLine('Access-Control-Allow-Origin'));
        $this->assertSame('true', $preflight->getHeaderLine('Access-Control-Allow-Credentials'));

        $disallowed = $middleware->process(
            new ServerRequest('OPTIONS', '/api', ['Origin' => 'https://evil.example.test']),
            $handler,
        );
        $this->assertSame(403, $disallowed->getStatusCode());
        $this->assertSame('', $disallowed->getHeaderLine('Access-Control-Allow-Origin'));
    }

    public function test_cors_middleware_rejects_wildcard_with_credentials(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CorsMiddleware(allowedOrigins: ['*'], allowCredentials: true);
    }

    public function test_csrf_middleware_validates_tokens_and_respects_exclusions(): void
    {
        $middleware = new CsrfMiddleware(excludedPrefixes: ['/api/']);
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200);
            }
        };

        $this->assertSame(200, $middleware->process(new ServerRequest('GET', '/form'), $handler)->getStatusCode());
        $this->assertSame(403, $middleware->process(new ServerRequest('POST', '/form'), $handler)->getStatusCode());

        $token = CsrfMiddleware::token();
        $validReq = (new ServerRequest('POST', '/form'))
            ->withParsedBody([CsrfMiddleware::FORM_FIELD => $token]);
        $this->assertSame(200, $middleware->process($validReq, $handler)->getStatusCode());

        $excludedReq = new ServerRequest('POST', '/api/webhook');
        $this->assertSame(200, $middleware->process($excludedReq, $handler)->getStatusCode());
    }
}
