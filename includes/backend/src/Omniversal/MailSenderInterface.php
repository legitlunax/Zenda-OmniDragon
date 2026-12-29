<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Outbound mail; the mail mechanism keeps the activation, the sender and the transport. */
interface MailSenderInterface
{
    /** Send one plain message; the mail mechanism owns the activation, the address check and the transport. */
    public function deliver(string $to, string $subject, string $message, string $from = '', string $fromName = ''): bool;
    /** Send one configured template; the mail mechanism owns the template list, the subject and the substitution. */
    public function deliverTemplate(string $template, array $variables, string $to): bool;
}
