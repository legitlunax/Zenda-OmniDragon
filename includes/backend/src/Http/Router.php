<?php
declare(strict_types=1);
namespace WebEngine\Backend\Http;
use WebEngine\Backend\Support\RequestContext;
final class Router
{
    private array $routes = [];
    public function add(string $method, string $path, callable $handler, string $access = 'public', array $bodySchema = []): void
    {
        $key = strtoupper($method) . ' ' . $path;
        if (isset($this->routes[$key])) throw new \LogicException('Duplicate route: ' . $key);
        $pattern = preg_replace('~\\\\\{([a-z]+)\\\\\}~', '(?P<$1>[A-Za-z0-9_-]+)', preg_quote($path, '~'));
        $this->routes[$key] = ['method' => strtoupper($method), 'path' => $path, 'pattern' => '~^' . $pattern . '$~D', 'handler' => $handler, 'access' => $access, 'body' => $bodySchema];
    }
    public function dispatch(Request $request, callable $guard): Response
    {
        $allowed = [];
        foreach ($this->routes as $route) {
            if (!preg_match($route['pattern'], $request->path, $matches)) continue;
            $allowed[] = $route['method'];
            if ($route['method'] !== $request->method && !($request->method === 'HEAD' && $route['method'] === 'GET')) continue;
            // Registered patterns are deployment code. Never label diagnostics with actual path parameters.
            $operation = strtolower($route['method']) . '.' . trim(preg_replace('/[^A-Za-z0-9_.-]+/', '.', $route['path']), '.');
            $current = RequestContext::current();
            RequestContext::start('api.v1', substr($operation, 0, 80), $current !== null ? $current->id() : null);
            $guard($request, $route['access']);
            return ($route['handler'])($request, array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY));
        }
        if ($allowed) throw new Exception(405, 'Method not allowed.', ['Allow' => implode(', ', array_unique($allowed))]);
        throw new Exception(404, 'API route not found.');
    }
    public function describe(): array { return array_map(static function (array $r): array { unset($r['handler'], $r['pattern']); return $r; }, array_values($this->routes)); }
}
