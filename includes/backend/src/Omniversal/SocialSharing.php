<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\SocialSharing\Campaigns;
use WebEngine\Backend\SocialSharing\Rewards;

/**
 * Names the social sharing mechanism's operations.
 *
 * The campaign catalog owns the prepared posts and the reward amount; the
 * reward service owns the cooldown, the confirmation, the history and the
 * points award. The gateway repeats none of them and never answers for a
 * missing mechanism.
 */
final class SocialSharing implements SocialSharingInterface
{
    private ?Campaigns $campaigns;
    private ?Rewards $rewards;

    public function __construct(?Campaigns $campaigns = null, ?Rewards $rewards = null)
    {
        $this->campaigns = $campaigns; $this->rewards = $rewards;
    }

    private function campaigns(): Campaigns
    {
        if ($this->campaigns === null) throw new \LogicException('Social sharing mechanism is unavailable.');
        return $this->campaigns;
    }

    private function rewards(): Rewards
    {
        if ($this->rewards === null) throw new \LogicException('Social sharing mechanism is unavailable.');
        return $this->rewards;
    }

    public function posts(string $language = 'en'): array
    {
        return (array)$this->campaigns()->posts($language);
    }

    public function campaign(string $campaign, string $platform): ?array
    {
        $post = $this->campaigns()->find($campaign, $platform);
        return is_array($post) ? $post : null;
    }

    public function rewardPoints(): int
    {
        return $this->campaigns()->rewardPoints();
    }

    public function state(int $id, string $username, string $language = 'en'): array
    {
        return $this->rewards()->state($id, $username, $language);
    }

    public function claim(int $id, string $username, string $campaign, string $platform, bool $confirmed): array
    {
        return $this->rewards()->claim($id, $username, $campaign, $platform, $confirmed);
    }
}
