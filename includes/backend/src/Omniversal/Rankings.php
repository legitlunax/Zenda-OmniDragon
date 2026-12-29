<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Rankings\Visibility;

/**
 * Names the rankings mechanism's operations.
 *
 * The ranking reader owns the definitions, the snapshots, the cache, the
 * positions and the slug visibility; the visibility service owns the hall and
 * guild availability. The gateway repeats none of them and never answers for
 * a missing rankings mechanism.
 */
final class Rankings implements RankingsInterface
{
    private ?\NewRankings $rankings;
    private ?Visibility $visibility;

    public function __construct(?\NewRankings $rankings = null, ?Visibility $visibility = null)
    {
        $this->rankings = $rankings; $this->visibility = $visibility;
    }

    private function rankings(): \NewRankings
    {
        if ($this->rankings === null) throw new \LogicException('Rankings mechanism is unavailable.');
        return $this->rankings;
    }

    private function visibility(): Visibility
    {
        if ($this->visibility === null) throw new \LogicException('Rankings mechanism is unavailable.');
        return $this->visibility;
    }

    public function definitions(): array
    {
        return (array)$this->rankings()->loadAll();
    }

    public function definitionAdmin(): array
    {
        return (array)$this->rankings()->loadAllAdmin();
    }

    public function definition(string $slug): ?array
    {
        $definition = $this->rankings()->getBySlug($slug);
        return is_array($definition) ? $definition : null;
    }

    public function entries(string $slug): ?array
    {
        $entries = $this->rankings()->getOrFetch($slug);
        return is_array($entries) ? $entries : null;
    }

    public function position(string $account, string $slug): array
    {
        return (array)$this->rankings()->getUserRankPosition($account, $slug);
    }

    public function positions(string $name, bool $guildRanking = false): array
    {
        return (array)$this->rankings()->findPositions($name, $guildRanking);
    }

    public function visible(string $slug, bool $castleEnabled = false): bool
    {
        return (bool)$this->rankings()->rankingVisible($slug, $castleEnabled);
    }

    public function hallEnabled(string $module): bool
    {
        return (bool)$this->visibility()->hallEnabled($module);
    }

    public function hallVisible(string $module): bool
    {
        return (bool)$this->visibility()->hallShown($module);
    }

    public function guildsVisible(): bool
    {
        return (bool)$this->visibility()->guildsShown();
    }
}
