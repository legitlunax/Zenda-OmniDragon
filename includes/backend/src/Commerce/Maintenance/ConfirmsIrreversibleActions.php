<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Maintenance;

/**
 * The one rule for an irreversible administration action.
 *
 * A destructive action is refused unless the request carries an explicit
 * confirmation. The confirmation is checked on the server, because the
 * browser dialog that asks the operator is a convenience and not a guard: a
 * request that carries a valid token and no confirmation is still a request
 * that deletes something.
 *
 * The AdminCP already had this rule in three spellings - a confirm field, an
 * admin_confirm field and a confirm_delete field - and each screen used the
 * one it happened to know. The screens that actually deleted something used
 * none of them, so their protection was a JavaScript dialog that a request
 * never had to pass. Two of the platform's own answers to this question - a
 * helper in the feature workspace and a hidden field in the feature panel -
 * were never called at all.
 */
trait ConfirmsIrreversibleActions
{
    /**
     * The request fields that count as a confirmation.
     *
     * All three spellings are accepted, because the AdminCP already sends
     * them, and a rule that refused a platform's own form would be a rule
     * that gets worked around.
     *
     * @return array<int,string>
     */
    protected function confirmationFields(): array
    {
        return ['confirm', 'admin_confirm', 'confirm_delete'];
    }

    /**
     * Whether the request carries a confirmation.
     */
    protected function isConfirmed(array $input): bool
    {
        foreach ($this->confirmationFields() as $field) {
            if (($input[$field] ?? null) === '1') {
                return true;
            }
        }
        return false;
    }

    /**
     * Refuse an irreversible action that was not confirmed.
     */
    protected function requireConfirmation(array $input, string $message = 'Confirm this action before submitting.'): void
    {
        if ($this->isConfirmed($input)) {
            return;
        }
        throw new \DomainException($message);
    }
}
