<?php

namespace Tusk\Security\Contract;

use Psr\Http\Message\ServerRequestInterface;

interface StatelessGuardInterface extends GuardInterface
{
    /**
     * Authenticate a specific PSR-7 request without mutating guard instance state.
     */
    public function authenticateRequest(ServerRequestInterface $request): ?UserInterface;

    /**
     * Clear any cached per-request authentication state on the guard.
     */
    public function reset(): void;
}
