<?php
declare(strict_types=1);
namespace WebEngine\Backend\Native;

use WebEngine\Backend\Account\LoginRepository;
use WebEngine\Backend\Account\LoginSqlGateway;
use WebEngine\Backend\Account\SqlLoginRepository;
use WebEngine\Backend\Account\SqlLoginAttempts;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PasswordCodec;

/** Native service composition from the activated draft, with explicit operator-supplied SQL transports. */
final class DraftLoginProvider implements LoginRepository
{
    private Repository $config;
    private AutoDraftRuntime $runtime;
    private array $snapshot;
    private string $identity;
    private $transports;
    private array $gateways=[];
    private SqlLoginRepository $accounts;
    public function __construct(Repository $config, callable $transports)
    {
        $this->config=$config; $this->runtime=new AutoDraftRuntime($config); $this->transports=$transports;
        $this->snapshot=$this->snapshot();
        $contract=$this->snapshot['contract']; $settings=$this->snapshot['settings'];
        $projection=AutoDraftRuntime::loginProjection($contract);
        if ($projection['behavior']['website_account_identity'] && !empty($settings['SQL_USE_2_DB'])
            && ($settings['SQL_DB_NAME'] ?? null)!==($settings['SQL_DB_2_NAME'] ?? null)) {
            throw new \DomainException('Website account identities require account and game tables in the same database.');
        }
        $codec=PasswordCodec::fromDraft($contract,$settings);
        $this->identity=Repository::revisionOf($this->snapshot);
        $gateway=$this->gateway($projection['connection']);
        $this->accounts=new SqlLoginRepository($gateway,$codec,$projection['mapping'],$projection['behavior'],$projection['limits']);
    }
    private function snapshot(): array
    {
        $snapshot=$this->runtime->loginSnapshot();
        $this->config->forget('login');
        $snapshot['login']=$this->config->xml('login');
        return $snapshot;
    }
    private function assertCurrent(): void
    {
        // Compare the full captured contract/effective configuration, not just the table or target hash.
        if (!hash_equals($this->identity,Repository::revisionOf($this->snapshot()))) {
            throw new \DomainException('Native login configuration changed. Rebuild the provider before continuing.');
        }
    }
    private function gateway(string $logical): LoginSqlGateway
    {
        if (!in_array($logical,['MuOnline','Me_MuOnline','ZendaWeb','WebEngine'],true)) throw new \InvalidArgumentException('Unknown native login connection.');
        if (!isset($this->gateways[$logical])) {
            $this->gateways[$logical]=new LoginSqlGateway(function () use ($logical) {
                // Handles and TLS/DSN policy stay with the operator's existing transport factory.
                $settings=$this->snapshot['settings'];
                return ($this->transports)($logical,$settings);
            },function (): void { $this->assertCurrent(); });
        }
        return $this->gateways[$logical];
    }
    public function attempts(string $websiteConnection, string $table): SqlLoginAttempts
    {
        $this->assertCurrent();
        $settings=$this->snapshot['login'];
        foreach (['max_login_attempts','failed_login_timeout'] as $key) {
            $value=$settings[$key] ?? null;
            if ((!is_int($value) && !(is_string($value) && preg_match('/^[0-9]+$/D',$value)))
                || (float)$value<1 || (float)$value>intdiv(PHP_INT_MAX,60)) {
                throw new \DomainException('Native login requires an explicit valid lockout policy.');
            }
        }
        return new SqlLoginAttempts($this->gateway($websiteConnection),$table,(int)$settings['max_login_attempts'],(int)$settings['failed_login_timeout']);
    }
    public function usernameColumn(): string { $this->assertCurrent(); return $this->accounts->usernameColumn(); }
    public function userExists($username) { $this->assertCurrent(); return $this->accounts->userExists($username); }
    public function validateUser($username,$password) { $this->assertCurrent(); return $this->accounts->validateUser($username,$password); }
    public function retrieveUserID($username) { $this->assertCurrent(); return $this->accounts->retrieveUserID($username); }
    public function accountInformation($id) { $this->assertCurrent(); return $this->accounts->accountInformation($id); }
}
