<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;

/** Deployment-registered commands only; no caller-supplied handlers, policies or SQL. */
interface CommandGatewayInterface
{
    public function dispatch(Request $request): Response;
}