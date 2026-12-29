<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Contracts;
interface CharacterRepositoryInterface
{
    public function find(string $account, string $character, bool $lock = false): ?array;
    public function listForAccount(string $account): array;
}
