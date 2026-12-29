<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

/**
 * The one error surface a commerce module sees.
 *
 * A business rule that a person can act on keeps its message. Anything
 * unexpected is reduced to a safe sentence, so a driver message, a table name
 * or a credential can never reach a page through the gateway.
 */
final class CommerceCoreException extends \RuntimeException
{
    public const REJECTED = 'commerce.rejected';
    public const UNAVAILABLE = 'commerce.unavailable';
    public const NOT_FOUND = 'commerce.not_found';
    public const CONFLICT = 'commerce.conflict';

    private string $errorCode;
    private ?string $ruleId;

    public function __construct(string $errorCode, string $message, ?\Throwable $previous = null, ?string $ruleId = null)
    {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
        $this->ruleId = $ruleId;
    }

    public function errorCode(): string { return $this->errorCode; }

    /**
     * The identifier of the rule the player can act on, when there is one.
     *
     * A rule such as `gift.character_required` needs the page to change what
     * it does, not only what it says, so its identity has to survive the
     * error boundary. Null for every other failure.
     */
    public function ruleId(): ?string { return $this->ruleId; }

    /**
     * The sentence a player may be shown, or null when only an operator may
     * see the failure.
     *
     * A refusal keeps the sentence the service wrote for the player. An
     * outage does not: the page answers with its own sentence and a support
     * reference, so nothing about the failure reaches the player.
     */
    public function playerMessage(): ?string
    {
        return $this->errorCode === self::REJECTED ? $this->getMessage() : null;
    }

    /** The payload a module may show or log. */
    public function payload(): array
    {
        return ['error' => $this->errorCode, 'message' => $this->getMessage()];
    }
}
