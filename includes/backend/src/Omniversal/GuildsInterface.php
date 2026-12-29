<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Guild creation, membership and guild language; the guild mechanism keeps every rule. */
interface GuildsInterface
{
    /** One guild command; the guild mechanism owns the membership, the master rights and the audit row. */
    public function act(string $account, string $name, string $action, array $input): void;
    /** The guild characters of one account. */
    public function characters(string $account): array;
    /** The public guild directory. */
    public function directory(string $search, int $page): array;
    /** The pending requests and invitations of one character. */
    public function inbox(string $account, string $name): array;
    /** One guild home; null when the character belongs to no guild. */
    public function home(string $account, string $name, int $before = 0): ?array;
    /** The guild phrase in the installed language; the catalog owns the English fallback. */
    public function text(string $phrase): string;
    /** The role name of one guild status. */
    public function role(int $status): string;
    /** The guild emblems the mechanism offers. */
    public function emblems(): array;
}
