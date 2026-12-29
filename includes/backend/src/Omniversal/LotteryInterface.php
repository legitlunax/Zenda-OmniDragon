<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Lottery draws, eligibility, prizes and claims; the lottery mechanism keeps every rule. */
interface LotteryInterface
{
    /** Whether the lottery persistence is installed. */
    public function installed(): bool;
    /** The draw catalog. */
    public function catalog(int $page = 1): array;
    /** One draw, or null when it does not exist. */
    public function find(int $id): ?array;
    /** The history of one draw. */
    public function history(int $id, int $page = 1): array;
    /** The available draws and the awards of one account. */
    public function view(string $account, int $userId): array;
    /** Enter one draw; the mechanism owns the eligibility, the identity proof and the participant limit. */
    public function join(int $id, string $account, int $userId): void;
    /** Draw one lottery; the mechanism owns the random pick, the prize slots and the award rows. */
    public function draw(int $id, string $actor, bool $automatic = false): int;
    /** Claim one award; the mechanism owns the ownership, the expiry and the reward delivery. */
    public function claim(int $awardId, string $account, int $userId, ?string $character = null): bool;
    /** The prize choices the mechanism offers. */
    public function choices(): array;
    /** The characters an account may deliver a prize to. */
    public function characters(string $account): array;
}
