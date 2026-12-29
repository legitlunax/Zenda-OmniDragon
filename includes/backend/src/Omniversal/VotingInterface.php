<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** The vote sites and the registered vote; the vote mechanism keeps every rule. */
interface VotingInterface
{
    /** The vote sites the module offers. */
    public function sites(): array;
    /** Register one vote; the vote mechanism owns the duplicate proof, the cooldown, the reward and the log. */
    public function register(int $userid, string $ip, int $siteId): void;
    /** Publish one vote site; the vote mechanism owns the insert and the reward it carries. */
    public function addSite(string $title, string $link, int $reward, int $hours): bool;
    /** Remove one vote site; the vote mechanism owns the existence proof. */
    public function removeSite(int $id): bool;
}
