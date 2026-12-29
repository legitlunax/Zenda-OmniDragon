<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Contracts;

/**
 * A business rule the player can act on, which has to keep its identity
 * through the Commerce Core door.
 *
 * Most failures are reduced to a safe sentence by the gateway, and that is
 * the right thing for them. A rule like "this gift needs a character" is
 * different: the page has to recognise it, keep what the player typed and
 * ask for one more thing. A message alone is not enough, because the player
 * has to be told what to do next.
 *
 * The rule carries an identifier rather than a type, so a page depends on
 * this contract instead of on the service class that raised it.
 */
interface ActionableErrorInterface
{
    /** A stable identifier for the rule, such as `gift.character_required`. */
    public function ruleId(): string;
}
