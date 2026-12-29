<?php
declare(strict_types=1);
namespace WebEngine\Backend;
final class Container
{
    private array $factories = [];
    private array $instances = [];
    private array $resolving = [];
    public function has(string $id): bool
    {
        return isset($this->factories[$id]) || array_key_exists($id, $this->instances);
    }
    public function set(string $id, callable $factory): void
    {
        if (isset($this->factories[$id]) || array_key_exists($id, $this->instances)) throw new \LogicException('Service already registered: ' . $id);
        $this->factories[$id] = $factory;
    }
    public function get(string $id)
    {
        if (array_key_exists($id, $this->instances)) return $this->instances[$id];
        if (!isset($this->factories[$id])) throw new \LogicException('Unknown service: ' . $id);
        if (isset($this->resolving[$id])) throw new \LogicException('Circular service dependency: ' . $id);
        $this->resolving[$id] = true;
        try { return $this->instances[$id] = ($this->factories[$id])($this); }
        finally { unset($this->resolving[$id]); }
    }
    public function replace(string $id, callable $factory): void
    {
        if(!isset($this->factories[$id])) throw new \LogicException('Cannot replace unknown service: ' . $id);
        if(array_key_exists($id, $this->instances) || isset($this->resolving[$id])) throw new \LogicException('Cannot replace an already resolved service: ' . $id);
        $this->factories[$id] = $factory;
    }
}
