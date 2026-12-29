<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;
use WebEngine\Backend\Kernel;
interface ModuleInterface
{
    public function manifest(): array;
    public function register(Kernel $kernel): void;
}
