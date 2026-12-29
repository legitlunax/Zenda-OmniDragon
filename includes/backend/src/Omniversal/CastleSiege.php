<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\CastleSiege\Service;

/**
 * Names the castle siege mechanism's operations.
 *
 * The siege service owns the native snapshot, the cycle state machine, the
 * guild master rules, the registration window, the verified roster, the reward
 * delivery and the audit rows; the gateway repeats none of them and never
 * answers for a missing siege mechanism.
 */
final class CastleSiege implements CastleSiegeInterface
{
    private ?Service $siege;

    public function __construct(?Service $siege = null)
    {
        $this->siege = $siege;
    }

    private function siege(): Service
    {
        if ($this->siege === null) throw new \LogicException('Castle siege mechanism is unavailable.');
        return $this->siege;
    }

    public function publicView(int $page = 1): array
    {
        return (array)$this->siege()->publicView($page);
    }

    public function guildView(int $accountId, string $account, ?string $character = null): array
    {
        return (array)$this->siege()->guildView($accountId, $account, $character);
    }

    public function requestRegistration(int $accountId, string $account, string $character): void
    {
        $this->siege()->requestRegistration($accountId, $account, $character);
    }

    public function claim(int $accountId, string $account, int $awardId, ?string $character = null): void
    {
        $this->siege()->claim($accountId, $account, $awardId, $character);
    }

    public function synchronize(string $actor = 'system'): array
    {
        return (array)$this->siege()->synchronize($actor);
    }

    public function adminView(int $registrationPage = 1, int $historyPage = 1, int $auditPage = 1): array
    {
        return (array)$this->siege()->adminView($registrationPage, $historyPage, $auditPage);
    }

    public function configure(array $input, string $actor): void
    {
        $this->siege()->configure($input, $actor);
    }

    public function reviewRegistration(int $id, string $status, string $note, string $actor): void
    {
        $this->siege()->reviewRegistration($id, $status, $note, $actor);
    }
}
