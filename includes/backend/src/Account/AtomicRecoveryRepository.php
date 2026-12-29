<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Native completion requires one transaction on the owning database session. */
interface AtomicRecoveryRepository extends RecoveryRepository
{
    /** Delete only this token; failed delivery/expiry must not cancel a newer request. */
    public function removeMatchingRequest($id, string $token): bool;
    /**
     * Atomically match/consume this exact recovery token (issued >= $earliest),
     * and update the same canonical account through the reviewed password codec.
     * Roll back both effects on failure. Never consume another credential request.
     */
    public function completeRecovery($id, string $username, string $token, $password, int $earliest): bool;
}
