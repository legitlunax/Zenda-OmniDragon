<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal\Accounts;

/**
 * Whether the native evidence proves an account is offline.
 *
 * This is the rule, implemented once. Every consumer that has to authorize a
 * write against a game row gathers its own evidence - a different connection,
 * a different mapping, a different table - and asks this rule for the decision.
 * Before it existed, the commerce path and the SDK path each carried their own
 * copy of the same four rules, and the two copies disagreed on two edge cases:
 *
 * - an activity flag that could not be read. The commerce path treated an
 *   unreadable flag as "not active" and authorized the write; the SDK path
 *   treated it as unknown evidence and refused. Unknown evidence never
 *   authorizes a write, so the SDK was right.
 * - a disconnect timestamp in the future. The commerce path accepted it once
 *   the absolute value exceeded the grace period, even though a timestamp from
 *   the future proves that the grace did not elapse.
 *
 * The rules are deliberately one-directional. Nothing that is not proven
 * offline keeps the account online, so a write is never authorized by an
 * incomplete record.
 */
final class OfflineProof
{
    /** The evidence proves the account is offline. */
    public const PROVEN_OFFLINE = 'proven_offline';

    /** No single status record can describe the session. */
    public const NO_SINGLE_SESSION = 'no_single_session';

    /** The status record does not state an offline state. */
    public const NOT_OFFLINE = 'not_offline';

    /** The disconnect grace period is not proven elapsed. */
    public const GRACE_NOT_ELAPSED = 'grace_not_elapsed';

    /** An offline activity flag could not be read, so it proves nothing. */
    public const ACTIVITY_UNREADABLE = 'activity_unreadable';

    /** The account was observed in offline gameplay. */
    public const ACTIVITY_ACTIVE = 'activity_active';

    /**
     * The decision, with the reason it was reached.
     *
     * The reason is part of the answer: every consumer has its own sentence
     * for each way the proof can fail, and the shared rule must not flatten
     * them into one.
     *
     * @param array{status_records?:int,online?:mixed,elapsed_seconds?:mixed,active?:bool,unreadable?:bool} $evidence
     * @param int $grace The disconnect grace period in seconds. Zero removes
     *   the wait instead of the evidence.
     * @return string One of the constants of this class.
     */
    public static function prove(array $evidence, int $grace): string
    {
        // Rule 1: exactly one status record can describe a session. A missing
        // record cannot describe one, and a second record means an offline
        // first row could be hiding an active session.
        if ((int)($evidence['status_records'] ?? 0) !== 1) {
            return self::NO_SINGLE_SESSION;
        }
        // Rule 2: the record must state the account is not connected. An
        // unknown or null state is not an offline state.
        if (!in_array($evidence['online'] ?? null, [0, '0', false], true)) {
            return self::NOT_OFFLINE;
        }
        // Rule 3: when a grace period is configured, the record must show that
        // the grace actually elapsed. A missing, unusable or future timestamp
        // proves nothing.
        if ($grace > 0) {
            $seconds = $evidence['elapsed_seconds'] ?? null;
            if (!is_int($seconds) && !is_string($seconds)) {
                return self::GRACE_NOT_ELAPSED;
            }
            if (preg_match('/^[0-9]+$/D', (string)$seconds) !== 1) {
                return self::GRACE_NOT_ELAPSED;
            }
            if ((float)$seconds < $grace) {
                return self::GRACE_NOT_ELAPSED;
            }
        }
        // Rule 4: an activity flag that could not be read proves nothing.
        if (!empty($evidence['unreadable'])) {
            return self::ACTIVITY_UNREADABLE;
        }
        // Rule 4: recent in-game activity also keeps the account online.
        if (!empty($evidence['active'])) {
            return self::ACTIVITY_ACTIVE;
        }
        return self::PROVEN_OFFLINE;
    }

    /**
     * Whether the evidence proves the account is offline.
     *
     * @param array<string,mixed> $evidence
     */
    public static function isProvenOffline(array $evidence, int $grace): bool
    {
        return self::prove($evidence, $grace) === self::PROVEN_OFFLINE;
    }
}
