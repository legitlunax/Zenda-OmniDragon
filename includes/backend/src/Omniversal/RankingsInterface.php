<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** The ranking pages and their entries; the ranking mechanism keeps every rule. */
interface RankingsInterface
{
    /** The active ranking definitions. */
    public function definitions(): array;
    /** The saved ranking definitions, active or not. */
    public function definitionAdmin(): array;
    /** One ranking definition by slug. */
    public function definition(string $slug): ?array;
    /** The entries of one ranking. */
    public function entries(string $slug): ?array;
    /** The position of one character in one ranking. */
    public function position(string $account, string $slug): array;
    /** The positions of one name in every ranking of its kind. */
    public function positions(string $name, bool $guildRanking = false): array;
    /** Whether one ranking is visible on the public site. */
    public function visible(string $slug, bool $castleEnabled = false): bool;
    /** Whether one hall is enabled. */
    public function hallEnabled(string $module): bool;
    /** Whether one hall is shown in the rankings navigation. */
    public function hallVisible(string $module): bool;
    /** Whether the guild rankings are shown. */
    public function guildsVisible(): bool;
}
