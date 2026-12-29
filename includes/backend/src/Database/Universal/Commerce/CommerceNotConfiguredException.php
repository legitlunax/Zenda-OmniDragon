<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;

/**
 * Commerce is not configured by the universal draft.
 *
 * This is a deployment state, not a refusal a player can act on. The commerce
 * surfaces stay closed until an owner stages and activates a universal draft
 * that carries a reviewed commerce contract, so a player is given the ordinary
 * outage sentence and nothing more, while an operator is told exactly which
 * draft step to run.
 *
 * It extends DomainException on purpose: the administration screens read the
 * message of a domain failure and show it to the owner, which is where the
 * guidance belongs.
 */
final class CommerceNotConfiguredException extends \DomainException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }
}
