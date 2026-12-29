<?php
declare(strict_types=1);
namespace WebEngine\Backend\Http;
final class OpenApi
{
    public static function generate(Router $router): array
    {
        $paths = [];
        foreach ($router->describe() as $route) {
            $op = ['summary' => $route['method'] . ' ' . $route['path'], 'description' => 'Access: ' . $route['access'] . '. Session writes require X-CSRF-Token from GET /session.',
                'responses' => ['200' => ['description' => 'JSON data envelope'], 'default' => ['description' => 'JSON error envelope: status, message, request_id']], 'security' => $route['access'] === 'public' ? [] : [['session' => []]]];
            preg_match_all('/\{([a-z]+)\}/', $route['path'], $params);
            foreach ($params[1] as $param) $op['parameters'][] = ['name' => $param, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
            if ($route['body']) {
                $properties = []; foreach ($route['body'] as $name => $type) $properties[$name] = ['type' => $type];
                $op['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => array_keys($properties), 'properties' => $properties]]]];
                $op['parameters'][] = ['name' => 'X-CSRF-Token', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string']];
            }
            $paths[$route['path']][strtolower($route['method'])] = $op;
        }
        return ['openapi' => '3.0.3', 'info' => ['title' => 'WebEngine Backend API', 'version' => '1.0.0'], 'servers' => [['url' => './']], 'paths' => $paths, 'components' => ['securitySchemes' => ['session' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => session_name() ?: 'PHPSESSID']]]];
    }
}
