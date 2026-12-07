<?php

namespace Tusk\Security\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionClass;
use Tusk\Contracts\Attributes\Service;
use Tusk\Security\Attribute\Authenticated;
use Tusk\Security\Attribute\Can;
use Tusk\Security\Authorization\Gate;
use Tusk\Security\Contract\GuardInterface;
use Tusk\Security\Contract\StatelessGuardInterface;
use Tusk\Security\Contract\UserInterface;
use Tusk\Web\Http\HttpException;

#[Service(scope: 'request')]
class SecurityMiddleware implements MiddlewareInterface
{
    public function __construct(
        private GuardInterface $guard,
        private Gate $gate
    ) {}

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $controller = $request->getAttribute('_controller') ?? null;
        $action = $request->getAttribute('_action') ?? null;

        $user = $this->guard instanceof StatelessGuardInterface
            ? $this->guard->authenticateRequest($request)
            : $this->guard->user();

        if ($user !== null) {
            $request = $request->withAttribute(UserInterface::class, $user);
        }

        if (is_string($controller) && is_string($action) && $controller !== '' && $action !== '') {
            $this->checkAttributes($controller, $action, $user);
        }

        return $handler->handle($request);
    }

    private function checkAttributes(string $controller, string $action, ?UserInterface $user): void
    {
        $class = new ReflectionClass($controller);
        $method = $class->getMethod($action);

        $attributes = array_merge(
            $class->getAttributes(Authenticated::class),
            $class->getAttributes(Can::class),
            $method->getAttributes(Authenticated::class),
            $method->getAttributes(Can::class),
        );

        foreach ($attributes as $attribute) {
            $inst = $attribute->newInstance();

            if ($inst instanceof Authenticated) {
                if ($user === null) {
                    throw new HttpException(401, 'Unauthenticated');
                }
            }

            if ($inst instanceof Can) {
                if (! $this->gate->allowsForUser($user, $inst->ability, $inst->subject)) {
                    throw new HttpException(403, 'Unauthorized');
                }
            }
        }
    }
}
