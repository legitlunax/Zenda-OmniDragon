<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/**
 * Names the guild mechanism's operations.
 *
 * The guild class owns the creation, the admission modes, the membership
 * rights, the chat rate limit, the cross-guild lock and the audit row; the
 * language catalog owns the phrases. The gateway repeats none of them and
 * never answers for a missing guild mechanism.
 */
final class Guilds implements GuildsInterface
{
    private ?\Guilds $guilds;

    public function __construct(?\Guilds $guilds = null)
    {
        $this->guilds = $guilds;
    }

    private function guilds(): \Guilds
    {
        if ($this->guilds === null) throw new \LogicException('Guild mechanism is unavailable.');
        return $this->guilds;
    }

    public function act(string $account, string $name, string $action, array $input): void
    {
        $this->guilds()->act($account, $name, $action, $input);
    }

    public function characters(string $account): array
    {
        return (array)$this->guilds()->characters($account);
    }

    public function directory(string $search, int $page): array
    {
        return (array)$this->guilds()->directory($search, $page);
    }

    public function inbox(string $account, string $name): array
    {
        return (array)$this->guilds()->inbox($account, $name);
    }

    public function home(string $account, string $name, int $before = 0): ?array
    {
        $home = $this->guilds()->home($account, $name, $before);
        return is_array($home) ? $home : null;
    }

    public function text(string $phrase): string
    {
        $this->guilds();
        return \GuildsLanguage::text($phrase);
    }

    public function role(int $status): string
    {
        $this->guilds();
        return (string)\Guilds::role($status);
    }

    public function emblems(): array
    {
        $this->guilds();
        return (array)\Guilds::emblems();
    }
}
