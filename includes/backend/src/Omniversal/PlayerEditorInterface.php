<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Private player reads and edits; every channel owns its authorization and confirmations. */
interface PlayerEditorInterface
{
    public function columns(string $table, bool $account = false): array;
    public function fields(string $group): array;
    public function classes(): array;
    /** The classes an administration class change can apply, keyed by class code. */
    public function classChangeOptions(): array;
    public function classChangeRequiresEmptyInventory(): bool;
    public function vipRanks(): array;
    public function account(string $name, bool $lock = false): array;
    public function group(string $group, string $account, string $name = '', bool $lock = false): array;
    public function characters(string $account): array;
    public function characterOwner(string $name): string;
    public function currencies(): array;
    /** Display state only; mutations perform their own locked offline proof. */
    public function connection(string $account): ?array;
    public function password(string $account, string $password): void;
    /** Return the resulting character name after the atomic, revision-checked edit. */
    public function save(string $account, string $name, string $group, array $input, string $version): string;
}