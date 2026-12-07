<?php

namespace Tusk\Security\Tests\Authentication;

use Firebase\JWT\JWT;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Tusk\Security\Authentication\JwtGuard;
use Tusk\Security\User\InMemoryUser;
use Tusk\Security\User\InMemoryUserProvider;
use Tusk\Web\Http\Request;

class JwtGuardTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('JWT_SECRET');
        unset($_ENV['JWT_SECRET'], $_SERVER['JWT_SECRET']);
    }

    public function test_missing_or_short_secret_fails_closed(): void
    {
        $guard = $this->guardFor(new ServerRequest('GET', '/'));

        $this->assertFalse($guard->check());

        putenv('JWT_SECRET=short');
        $this->assertFalse($this->guardFor(new ServerRequest('GET', '/'))->check());
    }

    public function test_bearer_token_authenticates_with_valid_secret(): void
    {
        $secret = str_repeat('s', 32);
        putenv('JWT_SECRET='.$secret);
        $token = JWT::encode(['sub' => '1', 'exp' => time() + 300], $secret, 'HS256');

        $guard = $this->guardFor(new ServerRequest('GET', '/', ['Authorization' => 'Bearer '.$token]));

        $this->assertTrue($guard->check());
        $this->assertSame('1', (string) $guard->user()?->getIdentifier());
    }

    public function test_query_token_is_disabled_by_default(): void
    {
        $secret = str_repeat('s', 32);
        putenv('JWT_SECRET='.$secret);
        $token = JWT::encode(['sub' => '1', 'exp' => time() + 300], $secret, 'HS256');

        $guard = $this->guardFor(new ServerRequest('GET', '/?token='.urlencode($token)));

        $this->assertFalse($guard->check());
    }

    public function test_rejects_disallowed_algorithm(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new JwtGuard(new InMemoryUserProvider([]), algo: 'none');
    }

    public function test_rejects_token_without_exp_claim(): void
    {
        $secret = str_repeat('s', 32);
        putenv('JWT_SECRET='.$secret);
        $token = JWT::encode(['sub' => '1'], $secret, 'HS256');

        $guard = $this->guardFor(new ServerRequest('GET', '/', ['Authorization' => 'Bearer '.$token]));
        $this->assertFalse($guard->check());
    }

    public function test_enforces_expected_issuer_and_audience_claims(): void
    {
        $secret = str_repeat('s', 32);
        putenv('JWT_SECRET='.$secret);
        $provider = new InMemoryUserProvider([new InMemoryUser('1')]);
        $guard = new JwtGuard(
            $provider,
            expectedIssuer: 'https://auth.example.test',
            expectedAudience: 'tusk-api',
        );

        $wrongIss = JWT::encode(['sub' => '1', 'exp' => time() + 300, 'iss' => 'https://other.test', 'aud' => 'tusk-api'], $secret, 'HS256');
        $this->assertNull($guard->authenticateRequest(new ServerRequest('GET', '/', ['Authorization' => 'Bearer '.$wrongIss])));

        $wrongAud = JWT::encode(['sub' => '1', 'exp' => time() + 300, 'iss' => 'https://auth.example.test', 'aud' => 'other-api'], $secret, 'HS256');
        $this->assertNull($guard->authenticateRequest(new ServerRequest('GET', '/', ['Authorization' => 'Bearer '.$wrongAud])));

        $valid = JWT::encode(['sub' => '1', 'exp' => time() + 300, 'iss' => 'https://auth.example.test', 'aud' => ['tusk-api', 'admin']], $secret, 'HS256');
        $user = $guard->authenticateRequest(new ServerRequest('GET', '/', ['Authorization' => 'Bearer '.$valid]));
        $this->assertSame('1', (string) $user?->getIdentifier());
    }

    private function guardFor(ServerRequest $request): JwtGuard
    {
        $provider = new InMemoryUserProvider([new InMemoryUser('1')]);
        return new JwtGuard($provider, new Request($request));
    }
}
