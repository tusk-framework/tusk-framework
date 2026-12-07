<?php

namespace Tusk\Security\Authentication;

use Psr\Http\Message\ServerRequestInterface;
use Tusk\Security\Contract\StatelessGuardInterface;
use Tusk\Security\Contract\UserInterface;
use Tusk\Security\Contract\UserProviderInterface;
use Tusk\Web\Http\Request;

class TokenGuard implements StatelessGuardInterface
{
    private ?UserInterface $user = null;

    public function __construct(
        private UserProviderInterface $provider,
        private ?Request $request = null,
        private string $inputKey = 'api_token',
        private string $storageKey = 'api_token',
        private bool $allowQueryToken = false
    ) {}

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

        $token = $this->getTokenForRequest($this->request);

        if (! empty($token)) {
            $this->user = $this->provider->loadByIdentifier($token);
        }

        return $this->user;
    }

    public function authenticateRequest(ServerRequestInterface $request): ?UserInterface
    {
        $token = $this->getTokenForPsrRequest($request);
        if ($token === null || $token === '') {
            return null;
        }

        return $this->provider->loadByIdentifier($token);
    }

    public function setUser(UserInterface $user): void
    {
        $this->user = $user;
    }

    public function reset(): void
    {
        $this->user = null;
    }

    private function getTokenForRequest(Request $request): ?string
    {
        $header = $request->header('Authorization');
        if ($header && strncasecmp($header, 'Bearer ', 7) === 0) {
            return trim(substr($header, 7));
        }

        if (! $this->allowQueryToken) {
            return null;
        }

        return $request->get($this->inputKey) ?? $request->get($this->storageKey);
    }

    private function getTokenForPsrRequest(ServerRequestInterface $request): ?string
    {
        $header = $request->getHeaderLine('Authorization');
        if ($header !== '' && strncasecmp($header, 'Bearer ', 7) === 0) {
            return trim(substr($header, 7));
        }

        if (! $this->allowQueryToken) {
            return null;
        }

        $query = $request->getQueryParams();
        $token = $query[$this->inputKey] ?? $query[$this->storageKey] ?? null;

        return is_string($token) ? $token : null;
    }
}
