<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Account\Dashboard;
use WebEngine\Backend\Account\LoginCredentials;
use WebEngine\Backend\Account\Workflows;

/**
 * Names the account mechanism's operations.
 *
 * The gateway owns no rule, no SQL and no session: the workflow keeps the
 * validation, the duplicate proof, the token lifetime and the credential
 * write, the credential service keeps the password comparison, and the
 * dashboard keeps the field visibility.
 */
final class Accounts implements AccountsInterface
{
    private ?Workflows $workflows;
    private ?LoginCredentials $credentials;
    private ?Dashboard $dashboard;

    public function __construct(?Workflows $workflows = null, ?LoginCredentials $credentials = null, ?Dashboard $dashboard = null)
    {
        $this->workflows = $workflows; $this->credentials = $credentials; $this->dashboard = $dashboard;
    }

    private function workflows(): Workflows
    {
        if ($this->workflows === null) throw new \LogicException('Account mechanism is unavailable.');
        return $this->workflows;
    }

    private function credentials(): LoginCredentials
    {
        if ($this->credentials === null) throw new \LogicException('Account mechanism is unavailable.');
        return $this->credentials;
    }

    private function dashboard(): Dashboard
    {
        if ($this->dashboard === null) throw new \LogicException('Account mechanism is unavailable.');
        return $this->dashboard;
    }

    public function register(string $username, string $password, string $confirmation, string $email): array
    {
        return (array)$this->workflows()->registerAccount($username, $password, $confirmation, $email);
    }

    public function authenticate(string $username, string $password): ?array
    {
        $principal = $this->credentials()->verify($username, $password);
        return is_array($principal) ? $principal : null;
    }

    public function requestRecovery(string $email, string $ip): string
    {
        return (string)$this->workflows()->passwordRecoveryProcess($email, $ip);
    }

    public function verifyRecovery(string $userId, string $email, string $token): array
    {
        return (array)$this->workflows()->passwordRecoveryVerificationProcess($userId, $email, $token);
    }

    public function completeRecovery(string $userId, string $email, string $token, string $password, string $confirmation): string
    {
        return (string)$this->workflows()->passwordRecoveryCompleteProcess($userId, $email, $token, $password, $confirmation);
    }

    public function state(int $userId, string $username, array $display, array $features, string $ip = ''): array
    {
        return $this->dashboard()->read($userId, $username, $display, $features, $ip);
    }
}
