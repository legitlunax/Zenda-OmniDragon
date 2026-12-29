<?php
declare(strict_types=1);

namespace WebEngine\Backend\Omniversal;

/**
 * Email delivery configuration contract.
 * Provides allowlisted read projection and single authoritative write ownership with optimistic concurrency.
 */
interface EmailSettingsInterface
{
    /**
     * Return an allowlisted snapshot of email delivery configuration.
     * Includes concurrency conflict token ('revision') and credential status without leaking raw password.
     */
    public function snapshot(): array;

    /**
     * Atomically update email delivery settings under file lock.
     *
     * @param bool $active Whether the email system is active
     * @param string $sendFrom Sender email address
     * @param string $sendName Sender display name
     * @param bool $smtpActive Whether SMTP delivery is active
     * @param string $smtpHost SMTP server hostname or IP
     * @param int $smtpPort SMTP server port (1-65535)
     * @param string $smtpUser SMTP authentication username
     * @param ?string $smtpPass SMTP password (null/empty string keeps saved password)
     * @param bool $clearPass Whether to explicitly clear the saved SMTP password
     * @param string $revision Concurrency conflict token from snapshot
     * @param string $actor Username of the executing administrator
     * @return array Updated allowlisted snapshot with fresh revision
     * @throws \DomainException on validation error or stale revision conflict
     */
    public function replace(
        bool $active,
        string $sendFrom,
        string $sendName,
        bool $smtpActive,
        string $smtpHost,
        int $smtpPort,
        string $smtpUser,
        ?string $smtpPass,
        bool $clearPass,
        string $revision,
        string $actor
    ): array;
}

