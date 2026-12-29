<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** The castle siege event, its schedule, its winners and its rewards; the siege mechanism keeps every rule. */
interface CastleSiegeInterface
{
    /** The public siege page: the schedule, the last winner and the history. */
    public function publicView(int $page = 1): array;
    /** The siege view of one account; the mechanism owns the identity proof. */
    public function guildView(int $accountId, string $account, ?string $character = null): array;
    /** Ask for a siege registration; the mechanism owns the guild master, the window and the participation requirements. */
    public function requestRegistration(int $accountId, string $account, string $character): void;
    /** Claim one award; the mechanism owns the ownership, the verified result and the reward delivery. */
    public function claim(int $accountId, string $account, int $awardId, ?string $character = null): void;
    /** Synchronize the cycle with the native evidence; the mechanism owns the locks and the verification. */
    public function synchronize(string $actor = 'system'): array;
    /** The administrative view: the registrations, the history and the audit. */
    public function adminView(int $registrationPage = 1, int $historyPage = 1, int $auditPage = 1): array;
    /** Save the siege configuration; the mechanism owns the validation, the write and the audit. */
    public function configure(array $input, string $actor): void;
    /** Decide one registration request; the mechanism owns the request state and the cycle. */
    public function reviewRegistration(int $id, string $status, string $note, string $actor): void;
}
