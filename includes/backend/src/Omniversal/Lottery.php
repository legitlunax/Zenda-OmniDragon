<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Lottery\Service;

/**
 * Names the lottery mechanism's operations.
 *
 * The service owns the transaction, the eligibility rules, the random draw,
 * the award expiry and the reward delivery. The gateway repeats none of them
 * and never answers for a missing lottery.
 */
final class Lottery implements LotteryInterface
{
    private ?Service $lottery;

    public function __construct(?Service $lottery = null)
    {
        $this->lottery = $lottery;
    }

    private function lottery(): Service
    {
        if ($this->lottery === null) throw new \LogicException('Lottery mechanism is unavailable.');
        return $this->lottery;
    }

    public function installed(): bool
    {
        return $this->lottery()->installed();
    }

    public function catalog(int $page = 1): array
    {
        return $this->lottery()->catalog($page);
    }

    public function find(int $id): ?array
    {
        $draw = $this->lottery()->find($id);
        return is_array($draw) ? $draw : null;
    }

    public function history(int $id, int $page = 1): array
    {
        return $this->lottery()->history($id, $page);
    }

    public function view(string $account, int $userId): array
    {
        return $this->lottery()->playerView($account, $userId);
    }

    public function join(int $id, string $account, int $userId): void
    {
        $this->lottery()->join($id, $account, $userId);
    }

    public function draw(int $id, string $actor, bool $automatic = false): int
    {
        return $this->lottery()->end($id, $actor, $automatic);
    }

    public function claim(int $awardId, string $account, int $userId, ?string $character = null): bool
    {
        return $this->lottery()->claim($awardId, $account, $userId, $character);
    }

    public function choices(): array
    {
        return $this->lottery()->choices();
    }

    public function characters(string $account): array
    {
        return $this->lottery()->characters($account);
    }
}
