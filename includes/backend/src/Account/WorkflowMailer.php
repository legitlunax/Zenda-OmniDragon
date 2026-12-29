<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Sends one existing template; exception policy belongs to the calling workflow. */
interface WorkflowMailer
{
    /**
     * Plain values are forwarded unchanged. A Closure field is evaluated only at its
     * addVariable/addAddress stage, after Email construction and template selection.
     * Deferred fields preserve legacy clock/row-read timing and propagate failures unchanged.
     * @param array $variables Ordered values or Closure suppliers; only Closure is executable.
     * @param mixed $address Recipient value or Closure supplier.
     */
    public function send($template, array $variables, $address): void;
}
