<?php

namespace Tusk\Security\Authentication;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Psr\Http\Message\ServerRequestInterface;
use Tusk\Config\Env;
use Tusk\Security\Contract\StatelessGuardInterface;
use Tusk\Security\Contract\UserInterface;
use Tusk\Security\Contract\UserProviderInterface;
use Tusk\Web\Http\Request;

class JwtGuard implements StatelessGuardInterface
{
    private const ALLOWED_ALGORITHMS = [
        'HS256',
        'HS384',
        'HS512',
        'RS256',
        'RS384',
        'RS512',
        'EdDSA',
    ];

    private ?UserInterface $user = null;

    private ?string $expectedIssuer;

    private ?string $expectedAudience;

    public function __construct(
        private UserProviderInterface $provider,
        private ?Request $request = null,
        private string $algo = 'HS256',
        private bool $allowQueryToken = false,
        ?string $expectedIssuer = null,
        ?string $expectedAudience = null,
    ) {
        if (! in_array($this->algo, self::ALLOWED_ALGORITHMS, true)) {
            throw new \InvalidArgumentException("Unsupported JWT algorithm: {$this->algo}");
        }

        $envIssuer = Env::get('JWT_ISSUER');
        $envAudience = Env::get('JWT_AUDIENCE');
        $this->expectedIssuer = $expectedIssuer ?? (is_string($envIssuer) && $envIssuer !== '' ? $envIssuer : null);
        $this->expectedAudience = $expectedAudience ?? (is_string($envAudience) && $envAudience !== '' ? $envAudience : null);
    }

    public function check(): bool
    {
        return ! is_null($this->user());
    }

    public function user(): ?UserInterface
    {
        if (! is_null($this->user)) {
            return $this->user;
        }

        if ($this->request === null) {
            return null;
        }

        $token = $this->extractTokenFromTuskRequest($this->request);
        if ($token === null || $token === '') {
            return null;
        }

        $this->user = $this->decodeAndLoadUser($token);

        return $this->user;
    }

    public function authenticateRequest(ServerRequestInterface $request): ?UserInterface
    {
        $token = $this->extractTokenFromPsrRequest($request);
        if ($token === null || $token === '') {
            return null;
        }

        return $this->decodeAndLoadUser($token);
    }

    public function setUser(UserInterface $user): void
    {
        $this->user = $user;
    }

    public function reset(): void
    {
        $this->user = null;
    }

    private function decodeAndLoadUser(string $token): ?UserInterface
    {
        try {
            $secret = Env::get('JWT_SECRET');
            if (! is_string($secret) || strlen($secret) < 32) {
                return null;
            }

            $decoded = JWT::decode($token, new Key($secret, $this->algo));

            if (! isset($decoded->exp) || (! is_int($decoded->exp) && ! is_float($decoded->exp))) {
                return null;
            }

            if ($this->expectedIssuer !== null && $this->expectedIssuer !== '') {
                if (! isset($decoded->iss) || ! is_string($decoded->iss) || $decoded->iss !== $this->expectedIssuer) {
                    return null;
                }
            }

            if ($this->expectedAudience !== null && $this->expectedAudience !== '') {
                if (! $this->matchesAudience($decoded->aud ?? null, $this->expectedAudience)) {
                    return null;
                }
            }

            if (isset($decoded->sub)) {
                return $this->provider->loadByIdentifier((string) $decoded->sub);
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function matchesAudience(mixed $aud, string $expected): bool
    {
        if (is_string($aud)) {
            return $aud === $expected;
        }

        if (is_array($aud)) {
            return in_array($expected, $aud, true);
        }

        return false;
    }

    private function extractTokenFromTuskRequest(Request $request): ?string
    {
        $header = $request->header('Authorization');
        if ($header && strncasecmp($header, 'Bearer ', 7) === 0) {
            return trim(substr($header, 7));
        }

        return $this->allowQueryToken ? $request->get('token') : null;
    }

    private function extractTokenFromPsrRequest(ServerRequestInterface $request): ?string
    {
        $header = $request->getHeaderLine('Authorization');
        if ($header !== '' && strncasecmp($header, 'Bearer ', 7) === 0) {
            return trim(substr($header, 7));
        }

        if (! $this->allowQueryToken) {
            return null;
        }

        $query = $request->getQueryParams();
        $token = $query['token'] ?? null;

        return is_string($token) ? $token : null;
    }
}
