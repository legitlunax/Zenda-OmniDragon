<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

/**
 * Rankings publishing configuration contract.
 * Provides allowlisted read projection and single authoritative write ownership with optimistic concurrency.
 */
interface RankingSettingsInterface
{
    /**
     * Return an allowlisted snapshot of rankings publishing configuration.
     * Includes concurrency conflict token ('revision').
     */
    public function snapshot(): array;

    /**
     * Atomically update rankings publishing settings under file lock.
     *
     * @param bool $active Whether the rankings module is active
     * @param string $defaultRanking Slug of the default ranking page (empty string for Overview)
     * @param string $revision Concurrency conflict token from snapshot
     * @param string $actor Username of the executing administrator
     * @param array $allowedChoices Optional map of available ranking slugs to validate against
     * @return array Updated allowlisted snapshot with fresh revision
     * @throws \DomainException on validation error or stale revision conflict
     */
    public function replace(
        bool $active,
        string $defaultRanking,
        string $revision,
        string $actor,
        array $allowedChoices = []
    ): array;
}

