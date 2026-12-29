<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/**
 * Names the vote mechanism's operations.
 *
 * The vote class owns the registered click, the duplicate proof, the daily
 * limit, the reward grant, the log and the redirect to the vote site; the VIP
 * shop owns the membership the reward writes. The gateway repeats none of
 * them and never answers for a missing vote mechanism.
 */
final class Voting implements VotingInterface
{
    private ?\Vote $vote;

    public function __construct(?\Vote $vote = null)
    {
        $this->vote = $vote;
    }

    private function vote(): \Vote
    {
        if ($this->vote === null) throw new \LogicException('Vote mechanism is unavailable.');
        return $this->vote;
    }

    /**
     * A fresh copy of the mechanism for one operation.
     *
     * The vote class keeps the account, the address and the site of the
     * click it is about to register, so one operation never inherits the
     * identity of another.
     */
    private function pending(): \Vote
    {
        return clone $this->vote();
    }

    public function sites(): array
    {
        return (array)$this->vote()->retrieveVotesites();
    }

    public function register(int $userid, string $ip, int $siteId): void
    {
        $vote = $this->pending();
        $vote->setUserid($userid);
        $vote->setIp($ip);
        $vote->setVotesiteId($siteId);
        // The mechanism grants the reward, writes the log and redirects to
        // the vote site; the gateway never answers for it.
        $vote->vote();
    }

    public function addSite(string $title, string $link, int $reward, int $hours): bool
    {
        return (bool)$this->vote()->addVotesite($title, $link, $reward, $hours);
    }

    public function removeSite(int $id): bool
    {
        return (bool)$this->vote()->deleteVotesite($id);
    }
}
