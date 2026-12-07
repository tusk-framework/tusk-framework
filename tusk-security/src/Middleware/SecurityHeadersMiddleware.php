<?php

namespace Tusk\Security\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Tusk\Contracts\Attributes\Service;

#[Service(scope: 'singleton')]
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    /** @var array<string, string> */
    private array $headers;

    /**
     * @param array<string, string> $customHeaders
     */
    public function __construct(
        ?string $contentSecurityPolicy = null,
        ?string $strictTransportSecurity = null,
        array $customHeaders = [],
    ) {
        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];

        if ($contentSecurityPolicy !== null && $contentSecurityPolicy !== '') {
            $defaults['Content-Security-Policy'] = $contentSecurityPolicy;
        }

        if ($strictTransportSecurity !== null && $strictTransportSecurity !== '') {
            $defaults['Strict-Transport-Security'] = $strictTransportSecurity;
        }

        $this->headers = array_merge($defaults, $customHeaders);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        foreach ($this->headers as $name => $value) {
            if (! $response->hasHeader($name)) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }
}
