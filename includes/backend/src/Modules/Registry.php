<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;

use WebEngine\Backend\Kernel;

final class Registry
{
    private Kernel $kernel;
    private array $modules = [];
    private array $registered = [];

    public function __construct(Kernel $kernel)
    {
        $this->kernel = $kernel;
    }

    public function add(ModuleInterface $module): void
    {
        $m = $module->manifest();
        if (!preg_match('/^[a-z][a-z0-9-]*$/D', $m['id'] ?? '') || ($m['api_version'] ?? null) !== 1 || isset($this->modules[$m['id']])) {
            throw new \LogicException('Invalid or duplicate module manifest.');
        }
        $this->modules[$m['id']] = $module;
    }

    /** A registered backend module is always active. Registration is the only availability authority. */
    public function enabled(string $id): bool
    {
        return isset($this->modules[$id]);
    }

    public function boot(): void
    {
        foreach (array_keys($this->modules) as $id) {
            $this->register($id, []);
        }
    }

    private function register(string $id, array $stack): void
    {
        if (isset($this->registered[$id])) return;
        if (in_array($id, $stack, true)) throw new \LogicException('Circular module dependency.');
        if (!isset($this->modules[$id])) throw new \LogicException('Missing module dependency: ' . $id);
        $stack[] = $id;
        foreach ($this->modules[$id]->manifest()['depends'] ?? [] as $dependency) {
            $this->register($dependency, $stack);
        }
        $this->modules[$id]->register($this->kernel);
        $this->registered[$id] = true;
    }

    public function all(): array
    {
        $result = [];
        foreach ($this->modules as $module) {
            $manifest = $module->manifest();
            // The projection reports the truth: a registered module is active.
            $manifest['enabled'] = true;
            $result[] = $manifest;
        }
        return $result;
    }

    /** Read-only projection. Inspection must never register or execute modules. */
    public function familyMembers(): array
    {
        $members = [];

        foreach ($this->modules as $id => $module) {
            $manifest = $module->manifest();
            $dependencies = $manifest['depends'] ?? [];
            if (!is_array($dependencies)) {
                throw new \LogicException('Invalid module dependencies.');
            }
            foreach ($dependencies as $dependency) {
                if (!is_string($dependency) || !preg_match('/^[a-z][a-z0-9-]*$/D', $dependency)) {
                    throw new \LogicException('Invalid module dependency identity.');
                }
            }

            $dependenciesReady = true;
            foreach ($dependencies as $dep) {
                if (!isset($this->modules[$dep])) {
                    $dependenciesReady = false;
                    break;
                }
            }

            $members[] = [
                'id' => $id,
                'name' => is_string($manifest['name'] ?? null) ? $manifest['name'] : $id,
                'role' => 'module',
                'required' => !empty($manifest['required']),
                'enabled' => true,
                'registered' => isset($this->registered[$id]),
                'depends' => array_values($dependencies),
                'dependencies_ready' => $dependenciesReady,
            ];
        }
        return $members;
    }
}
