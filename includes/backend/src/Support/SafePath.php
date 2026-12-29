<?php
declare(strict_types=1);
namespace WebEngine\Backend\Support;
final class SafePath
{
    public static function name(string $name): string
    {
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/D', $name) || strpos($name, '..') !== false) throw new \InvalidArgumentException('Invalid configuration name.');
        return $name;
    }
    public static function module(string $name): string
    {
        if (!preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)?$~D', $name)) throw new \InvalidArgumentException('Invalid module identifier.');
        return $name;
    }
    public static function file(string $root, string $relative): ?string
    {
        if ($relative === '' || strpos($relative, "\0") !== false || preg_match('~(^|[\\\\/])\.\.?([\\\\/]|$)~', $relative) || preg_match('~^[\\\\/]|^[a-zA-Z]:~', $relative)) throw new \InvalidArgumentException('Unsafe relative path.');
        $base = realpath($root); $path = realpath($root . '/' . $relative);
        if ($base === false || $path === false || !is_file($path)) return null;
        $base = str_replace('\\', '/', $base) . '/'; $path = str_replace('\\', '/', $path);
        $inside = DIRECTORY_SEPARATOR === '\\' ? strncasecmp($path, $base, strlen($base)) === 0 : strpos($path, $base) === 0;
        if (!$inside) throw new \InvalidArgumentException('Path escapes its module directory.');
        return $path;
    }
}
