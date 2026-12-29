<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/** Internal scheduling channel. HTTP callers retain their admin/CSRF guard. */
interface TaskGatewayInterface
{
    public function isRunning(): bool;
    public function isForced(): bool;
    public function taskByFile(string $file): ?array;
    public function tasks(bool $fresh = false): array;
    public function invalidate(): void;
    public function state(int $id): array;
    public function refreshCache(string $cache, bool $invalid = false): bool;
    public function runDue(int $limit = 2, float $budget = 1.0): array;
    public function runNow(int $id): bool;
    public function registeredTasks(): array;
    public function registeredTask(string $file): ?array;
    public function registerTask(string $name, string $file, int $interval): void;
    public function setTaskEnabled(int $id, bool $enabled): void;
    public function setAllTasksEnabled(bool $enabled): void;
    public function resetTaskLastRun(int $id): void;
    public function resetAllTaskLastRuns(): void;
    public function deleteTask(int $id): void;
    public function setTaskInterval(int $id, int $interval): void;
}