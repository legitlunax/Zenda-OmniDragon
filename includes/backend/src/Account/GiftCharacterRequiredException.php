<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

use WebEngine\Backend\Commerce\Contracts\ActionableErrorInterface;

/**
 * A valid gift needs an owned character before any reward is delivered.
 *
 * The rule keeps its identity through the Commerce Core gateway, because the
 * redemption page has to recognise it: the player only has to choose a
 * character, so the code they typed is kept and the answer is a request, not
 * a failure.
 */
final class GiftCharacterRequiredException extends \DomainException implements ActionableErrorInterface
{
    public function __construct()
    {
        parent::__construct('Select a character to receive the Zen or character currency rewards in this gift.');
    }

    public function ruleId(): string { return 'gift.character_required'; }
}
