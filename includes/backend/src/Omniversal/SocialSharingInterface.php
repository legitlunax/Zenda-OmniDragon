<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Campaign posts and sharing rewards; the social mechanism keeps every rule. */
interface SocialSharingInterface
{
    /** The prepared campaign posts of one language. */
    public function posts(string $language = 'en'): array;
    /** One campaign post, or null when the campaign and platform do not match. */
    public function campaign(string $campaign, string $platform): ?array;
    /** The points one confirmed share awards. */
    public function rewardPoints(): int;
    /** The sharing state of one account. */
    public function state(int $id, string $username, string $language = 'en'): array;
    /** Claim one share; the mechanism owns the cooldown, the confirmation and the points award. */
    public function claim(int $id, string $username, string $campaign, string $platform, bool $confirmed): array;
}
