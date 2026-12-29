<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Http\Router;
use WebEngine\Backend\Security\SessionIdentity;

/** SDK-owned API command boundary. Resolving this service never opens a database. */
final class CommandGateway implements CommandGatewayInterface
{
    private Router $router;
    private SessionIdentity $identity;
    public function __construct(Router $router, SessionIdentity $identity)
    {
        $this->router = $router;
        $this->identity = $identity;
    }
    public function dispatch(Request $request): Response
    {
        // Access is selected by the registered route, never by request data.
        // Use the established guard, including owner elevation and CSRF rules.
        return $this->router->dispatch($request, function(Request $command, string $access): void {
            $this->identity->guard($command, $access);
        });
    }
}