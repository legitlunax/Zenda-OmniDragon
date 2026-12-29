<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Fresh legacy Email per delivery, ordered deferred fields and ignored send return values. */
final class LegacyWorkflowMailer implements WorkflowMailer
{
    private $emailFactory;
    public function __construct(?callable $emailFactory = null)
    {
        $this->emailFactory = $emailFactory ?? static function () { return new \Email(); };
    }

    public function send($template, array $variables, $address): void
    {
        $email = ($this->emailFactory)();
        $email->setTemplate($template);
        foreach ($variables as $key => $value) {
            $email->addVariable($key, $value instanceof \Closure ? $value() : $value);
        }
        $email->addAddress($address instanceof \Closure ? $address() : $address);
        $email->send();
    }
}
