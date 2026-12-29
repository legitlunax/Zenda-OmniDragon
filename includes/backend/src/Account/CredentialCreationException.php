<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Stable persistence reasons translated to existing localized errors by the workflow. */
final class CredentialCreationException extends \RuntimeException
{
    public const DUPLICATE_ACCOUNT = 'duplicate_account';
    public const INSERT_FAILED = 'insert_failed';

    private string $reason;

    public function __construct(string $reason)
    {
        parent::__construct('Account credential creation failed.');
        $this->reason = $reason;
    }

    public function reason(): string { return $this->reason; }
}
