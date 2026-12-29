<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;
final class GameModule implements ModuleInterface
{
    public function manifest(): array { return ['id' => 'game', 'name' => 'MU game data', 'version' => '1.0.0', 'api_version' => 1, 'required' => false, 'depends' => ['system'], 'description' => 'Live online count and account-scoped character reads using the active server mappings.']; }
    public function register(Kernel $k): void
    {
        $k->router()->add('GET', '/status', static function () use ($k): Response { return Response::data(['online' => $k->services()->get('game')->online()]); });
        $k->router()->add('GET', '/me/characters', static function () use ($k): Response { return Response::data($k->services()->get('game')->characters($k->identity()->user()['username'])); }, 'session');
    }
}
