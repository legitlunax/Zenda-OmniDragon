<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Registration, login, recovery and account state; the account mechanism keeps every rule. */
interface AccountsInterface
{
    /** Registration outcome; the workflow owns validation, duplicates, verification mail and the credential write. */
    public function register(string $username, string $password, string $confirmation, string $email): array;
    /** Verified principal or null; the channel keeps throttling, CSRF and the session cookie. */
    public function authenticate(string $username, string $password): ?array;
    /** Recovery request; the workflow owns the token lifetime, the mail and the legacy code fallback. */
    public function requestRecovery(string $email, string $ip): string;
    /** Recovery link check; the workflow owns the token, the account lookup and the legacy code fallback. */
    public function verifyRecovery(string $userId, string $email, string $token): array;
    /** Recovery completion; the workflow owns the password rules and the credential write. */
    public function completeRecovery(string $userId, string $email, string $token, string $password, string $confirmation): string;
    /** Account state read; the dashboard owns field visibility and the connection evidence. */
    public function state(int $userId, string $username, array $display, array $features, string $ip = ''): array;
}
