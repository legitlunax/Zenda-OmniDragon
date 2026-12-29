<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain;

use WebEngine\Backend\Commerce\Contracts\ActionableErrorInterface;

/**
 * The account has to be disconnected from the game server.
 *
 * This is one rule with two sentences: the market says what the player has to
 * do before the action, and the adapter says why the evidence was not enough.
 * Both mean the same thing to a consumer, so both carry the same identifier
 * instead of leaving the consumer to recognise the rule from the words.
 */
final class AccountOfflineRequiredException extends \DomainException implements ActionableErrorInterface
{
    public const RULE = 'commerce.offline_required';

    public function ruleId(): string
    {
        return self::RULE;
    }
}
