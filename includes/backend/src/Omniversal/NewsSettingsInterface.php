<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

/**
 * News publishing configuration contract.
 * Provides allowlisted read projection and single authoritative write ownership with optimistic concurrency.
 */
interface NewsSettingsInterface
{
    /**
     * Return an allowlisted snapshot of news publishing configuration.
     * Includes concurrency conflict token ('revision').
     */
    public function snapshot(): array;

    /**
     * Atomically update news publishing settings under file lock.
     *
     * @param bool $active Whether the public news module is active
     * @param int $newsExpanded Number of articles displayed expanded (0-100)
     * @param int $newsListLimit Total articles listed on news page (1-100)
     * @param bool $newsShort Whether short news previews are enabled
     * @param int $newsShortCharLimit Character limit for short news previews (10-2000)
     * @param string $revision Concurrency conflict token from snapshot
     * @param string $actor Username of the executing administrator
     * @return array Updated allowlisted snapshot with fresh revision
     * @throws \DomainException on validation error or stale revision conflict
     */
    public function replace(
        bool $active,
        int $newsExpanded,
        int $newsListLimit,
        bool $newsShort,
        int $newsShortCharLimit,
        string $revision,
        string $actor
    ): array;
}

