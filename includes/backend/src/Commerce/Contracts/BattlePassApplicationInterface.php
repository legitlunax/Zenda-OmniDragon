<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Contracts;

/**
 * Shared application contract of the BattlePass module.
 *
 * Unifies request normalization, live item/currency tooltip hydration,
 * character sacrifice execution, Elite Pass unlocking, and warehouse delivery
 * across public pages, AJAX endpoints, and administrative tools.
 */
interface BattlePassApplicationInterface
{
    /**
     * Returns the full hydrated BattlePass configuration including all 40 tiers
     * enriched with live item images and `.mu-item-tooltip` HTML payloads.
     *
     * @return array<string,mixed>
     */
    public function hydratedConfiguration(): array;

    /**
     * Returns the complete player state for the active season (XP, level, Elite unlock quote,
     * claimed tiers, characters with live EXP/Resets/Grand Resets, vaults, and logs).
     *
     * @return array<string,mixed>
     */
    public function playerState(string $account): array;

    /**
     * Unlocks the Elite Pass track for the player according to configured unlock rules
     * (`coins`, `vip`, `both`, `vip_discount`, or `free`).
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function unlockElite(string $account, array $input, string $actorIp = '127.0.0.1'): array;

    /**
     * Executes an atomic, offline-verified character sacrifice (EXP, Resets, or Grand Resets)
     * and awards BattlePass XP.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function sacrifice(string $account, array $input, string $actorIp = '127.0.0.1'): array;

    /**
     * Claims a single tier reward or all available unlocked rewards, delivering items
     * into the player's warehouse using 2D bin-packing or crediting coins/zen.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function claimReward(string $account, array $input, string $actorIp = '127.0.0.1'): array;

    /**
     * Generates a live item or currency tooltip preview for AdminCP / frontend builder.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function previewRewardTooltip(array $input): array;
}

