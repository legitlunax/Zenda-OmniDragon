<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** One adapter per overview read; retains CreditSystem selection and validation. */
final class LegacyCreditReadRepository implements CreditReadRepository
{
    private $credits;
    public function __construct($credits) { $this->credits = $credits; }
    public function configurations() { return $this->credits->showConfigs(); }
    public function balance($configId, $identifier)
    {
        $this->credits->setConfigId($configId);
        $this->credits->setIdentifier($identifier);
        return $this->credits->getCredits();
    }
}
