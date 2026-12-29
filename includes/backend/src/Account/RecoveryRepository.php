<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Canonical recovery identity and persistence, never public account-row data. */
interface RecoveryRepository
{
    /** @return array|null Canonical id, username and account-owned email. */
    public function accountByEmail($email): ?array;
    /** @return array|null Canonical id and username. */
    public function accountById($id): ?array;
    public function saveRequest($id, string $token, int $date): bool;
    /** @return array|null Existing auth_code/request_date record. */
    public function pendingRequest($id): ?array;
    public function removeRequest($id): bool;
    public function changePassword($id, string $username, $password): bool;
}
