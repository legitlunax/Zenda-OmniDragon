<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

use WebEngine\Backend\Commerce\Contracts\ActionableErrorInterface;
use WebEngine\Backend\Commerce\Domain\AccountOfflineRequiredException;

/**
 * The one place that decides what a commerce failure means to a consumer.
 *
 * A consumer - a page, an HTTP module, an administrative screen - has to
 * answer the same failure the same way. Before this class, every consumer
 * repeated the rule: the HTTP module caught a domain exception in every route
 * and decided the HTTP status by looking for words in the message, and each
 * page decided again on its own whether the message was safe to show.
 *
 * The rule is stated once here:
 *
 * - a service refusal keeps the sentence the service wrote for the player;
 * - a rule the player has to act on keeps its identifier, so a page can
 *   recognise it and not only repeat it;
 * - anything else is an outage. It keeps no message, because a driver message,
 *   a table name or a credential must never reach a player.
 *
 * The status follows the rule and never the wording. A sentence that happens
 * to contain the word "online" is not an offline conflict, and a refusal that
 * does not contain it still is.
 */
final class CommerceFailure
{
    /** A refusal the player can act on: the service wrote it for them. */
    public const REJECTED = CommerceCoreException::REJECTED;

    /** A service that could not answer. Nothing about it may be shown. */
    public const UNAVAILABLE = CommerceCoreException::UNAVAILABLE;

    /** The safe sentence an outage is reduced to. */
    public const OUTAGE_MESSAGE = 'The commerce service is unavailable.';

    /** The safe sentence an invalid request is reduced to. */
    public const INVALID_MESSAGE = 'The commerce request is invalid.';

    /**
     * Reduce any failure to the vocabulary a consumer may act on.
     *
     * A failure that already is a commerce failure is returned unchanged, so
     * an identifier that was carried in keeps being carried.
     */
    public static function classify(\Throwable $error): CommerceCoreException
    {
        if ($error instanceof CommerceCoreException) {
            return $error;
        }
        // Commerce that the universal draft has not configured is a deployment
        // state, not a refusal a player can act on. The surfaces are closed
        // until an owner stages and activates a draft, so the player gets the
        // ordinary outage sentence and the operator keeps the guidance.
        if ($error instanceof \WebEngine\Backend\Database\Universal\Commerce\CommerceNotConfiguredException) {
            return new CommerceCoreException(
                CommerceCoreException::UNAVAILABLE,
                $error->getMessage(),
                $error
            );
        }
        if ($error instanceof \DomainException) {
            return new CommerceCoreException(
                CommerceCoreException::REJECTED,
                $error->getMessage(),
                $error,
                $error instanceof ActionableErrorInterface ? $error->ruleId() : null
            );
        }
        if ($error instanceof \InvalidArgumentException) {
            return new CommerceCoreException(CommerceCoreException::REJECTED, self::INVALID_MESSAGE, $error);
        }
        return new CommerceCoreException(CommerceCoreException::UNAVAILABLE, self::OUTAGE_MESSAGE, $error);
    }

    /**
     * The HTTP status a failure answers with.
     *
     * The status follows the rule identifier and the error code, never the
     * wording of the message.
     */
    public static function status(CommerceCoreException $error): int
    {
        if ($error->ruleId() === AccountOfflineRequiredException::RULE) {
            return 409;
        }
        switch ($error->errorCode()) {
            case CommerceCoreException::CONFLICT:
                return 409;
            case CommerceCoreException::NOT_FOUND:
                return 404;
            case CommerceCoreException::UNAVAILABLE:
                return 503;
            default:
                return 422;
        }
    }

    /**
     * The sentence a player may be shown, or null when only an operator may
     * see the failure.
     *
     * A refusal keeps the sentence the service wrote. An outage does not: the
     * consumer answers with its own sentence and a support reference, so
     * nothing about the failure reaches the player.
     */
    public static function playerMessage(CommerceCoreException $error): ?string
    {
        return $error->errorCode() === CommerceCoreException::REJECTED ? $error->getMessage() : null;
    }
}
