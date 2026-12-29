<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/**
 * Names the mail mechanism's operations.
 *
 * The mail class owns the activation, the configured sender, the template
 * list, the address check, the variable substitution and the SMTP
 * handshake. The gateway repeats none of them and never answers for a
 * missing mail mechanism.
 */
final class MailSender implements MailSenderInterface
{
    private ?\Email $email;

    public function __construct(?\Email $email = null)
    {
        $this->email = $email;
    }

    private function email(): \Email
    {
        if ($this->email === null) throw new \LogicException('Email mechanism is unavailable.');
        return $this->email;
    }

    /**
     * A fresh copy of the mechanism for one delivery.
     *
     * The mail class keeps one subject, one recipient list and one
     * transport, so a second delivery would otherwise inherit the
     * recipients of the first one. The copy carries its own transport and
     * starts from the untouched mechanism.
     */
    private function delivery(): \Email
    {
        $email = clone $this->email();
        if ($email->mail !== null) $email->mail = clone $email->mail;
        return $email;
    }

    public function deliver(string $to, string $subject, string $message, string $from = '', string $fromName = ''): bool
    {
        $email = $this->delivery();
        $email->setSubject($subject);
        // An empty sender keeps the configured one; the mechanism owns it.
        if ($from !== '') $email->setFrom($from, $fromName);
        $email->setMessage($message);
        $email->addAddress($to);
        return (bool)$email->send();
    }

    public function deliverTemplate(string $template, array $variables, string $to): bool
    {
        $email = $this->delivery();
        $email->setTemplate($template);
        foreach ($variables as $name => $value) {
            $email->addVariable((string)$name, $value);
        }
        $email->addAddress($to);
        return (bool)$email->send();
    }
}
