<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 1) { fwrite(STDERR, "This synthetic fixture accepts no options.\n"); exit(2); }
require dirname(__DIR__, 2).'/includes/backend/autoload.php';

use WebEngine\Backend\Account\LegacyWorkflowMailer;
use WebEngine\Backend\Account\WorkflowFactory;
use WebEngine\Backend\Account\Workflows;
use WebEngine\Backend\Kernel;

// Actual Kernel/factory/Account/common, with owned configuration and memory-only dependencies.
foreach (['_TBL_MI_'=>'FixtureCompositionAccounts', '_CLMN_MEMBID_'=>'Id', '_CLMN_USERNM_'=>'Username',
    '_CLMN_PASSWD_'=>'Password', '_CLMN_MEMBNAME_'=>'DisplayName', '_CLMN_SNONUMBER_'=>'Serial',
    '_CLMN_EMAIL_'=>'Email', '_CLMN_BLOCCODE_'=>'Blocked', '_CLMN_CTLCODE_'=>'Control',
    '_TBL_MS_'=>'FixtureCompositionOnline', '_CLMN_MS_MEMBID_'=>'OnlineAccount', '_CLMN_CONNSTAT_'=>'Connected',
    'ZendaWeb_REGISTER_ACCOUNT'=>'FixtureCompositionRegistrations', 'ZendaWeb_PASSCHANGE_REQUEST'=>'FixtureCompositionPasswordRequests',
    '__BASE_URL__'=>'https://fixture.invalid/'] as $name=>$value) define($name, $value);

$checks = 0;
$GLOBALS['compositionConfig'] = ['username_min_len'=>4, 'username_max_len'=>10, 'password_min_len'=>4,
    'password_max_len'=>32, 'SQL_ENABLE_MD5'=>true, 'SQL_PASSWORD_ENCRYPTION'=>'wzmd5', 'SQL_SHA256_SALT'=>'fixture-salt',
    'error_reporting'=>false, 'season_1_support'=>false];
$GLOBALS['compositionConnections'] = []; $GLOBALS['compositionConfigurationCalls'] = [];
$GLOBALS['compositionModuleCalls'] = []; $GLOBALS['compositionResponses'] = []; $GLOBALS['compositionEmails'] = [];
$GLOBALS['compositionMailResult'] = false; $GLOBALS['compositionMailFailure'] = null;
$GLOBALS['compositionBackendCalls'] = 0; $GLOBALS['compositionKernelConnections'] = 0;

function compositionCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function compositionFailure(callable $operation): Throwable {
    try { $operation(); } catch (Throwable $error) { return $error; }
    throw new RuntimeException('FAIL: Expected synthetic failure.');
}
function config($key, $return = false) {
    $GLOBALS['compositionConfigurationCalls'][] = [$key, $return];
    if ($return) return $GLOBALS['compositionConfig'][$key] ?? null;
    // Preserve the actual legacy helper's echo/no-return behavior, including Season 1.
    echo $GLOBALS['compositionConfig'][$key] ?? '';
}
function loadConfigurations($module) {
    $GLOBALS['compositionModuleCalls'][] = $module;
    return backend()->config()->xml($module);
}
function backend(): Kernel { ++$GLOBALS['compositionBackendCalls']; return $GLOBALS['compositionKernel']; }
function check_value($value): bool { return $value !== null && $value !== '' && $value !== false; }
function lang($key, $return = true) { return $key; }
function Encode($value) { return $value; } function Decode($value) { return $value; }
function Encode_id($value) { return $value; } function Decode_id($value) { return $value; }
function message(...$arguments): void { $GLOBALS['compositionResponses'][] = ['message', $arguments]; }
function redirect(...$arguments): void { $GLOBALS['compositionResponses'][] = ['redirect', $arguments]; }
class login {
    public function __construct() { $GLOBALS['compositionResponses'][] = ['login-constructor']; }
    public function validateLogin(...$arguments): void { $GLOBALS['compositionResponses'][] = ['login', $arguments]; }
}
class Connection {
    public static function Database($name) {
        $GLOBALS['compositionConnections'][] = $name;
        if ($name === 'MuOnline') return new CompositionRejectGameDatabase();
        if ($name !== 'Me_MuOnline') throw new LogicException('Unexpected fixture connection name.');
        return $GLOBALS['compositionAccountOwner'];
    }
}
final class CompositionRejectGameDatabase {
    public function __call($method, $arguments) { throw new LogicException('Workflow used the wrong connection.'); }
}

/** Records the owning facade SQL only; never creates a PDO or real connection. */
final class CompositionAccountDatabase {
    public array $reads = [], $writes = [], $accounts = [];
    public int $transactions = 0;
    public function __construct() {
        $this->accounts[] = ['Id'=>42, 'Username'=>'Existing', 'Password'=>'fixture-existing', 'Email'=>'old@example.test'];
    }
    public function query_fetch($sql, $arguments = []) {
        $this->reads[] = [$sql, $arguments];
        if (strpos($sql, 'SELECT TOP 2 Id, Username FROM FixtureCompositionAccounts WHERE Username = ?') !== 0)
            throw new LogicException('Unmodeled fixture list query.');
        return array_values(array_filter($this->accounts, static function ($row) use ($arguments) {
            return strcasecmp($row['Username'], (string)$arguments[0]) === 0;
        }));
    }
    public function query_fetch_single($sql, $arguments = []) {
        $this->reads[] = [$sql, $arguments];
        if (strpos($sql, 'FixtureCompositionOnline') !== false) return null;
        if (strpos($sql, 'FixtureCompositionAccounts') === false) throw new LogicException('Unmodeled fixture single-row query.');
        $column = strpos($sql, 'WHERE Email = ?') !== false ? 'Email'
            : (strpos($sql, 'WHERE Username = ?') !== false ? 'Username' : 'Id');
        foreach ($this->accounts as $row) if ((string)$row[$column] === (string)$arguments[0]) return $row;
        return null;
    }
    public function fetchOneOrFail($sql, $arguments = []) { return $this->query_fetch_single($sql, $arguments); }
    public function query($sql, $arguments = []) {
        $this->writes[] = [$sql, $arguments];
        if (strpos($sql, 'INSERT INTO FixtureCompositionAccounts') === 0) {
            $offset = strpos($sql, 'fn_md5') !== false ? 3 : 2;
            $this->accounts[] = ['Id'=>100+count($this->accounts), 'Username'=>$arguments[0], 'Password'=>$arguments[1],
                'DisplayName'=>$arguments[$offset], 'Serial'=>$arguments[$offset+1], 'Email'=>$arguments[$offset+2]];
        }
        return true;
    }
    public function transaction(callable $operation) { ++$this->transactions; return $operation($this); }
}

/** Fixture exposes the inherited owner for explicit factory calls, without overriding behavior. */
final class CompositionAccount extends Account {
    public function owner() { return $this->memuonline; }
    public function codec() { return $this->_passwordCodec; }
    public function debug() { return $this->_debug; }
}

/** Fresh per-send memory Email; failures can occur at any transport stage. */
class CompositionEmail {
    public array $calls = [], $variables = [], $addresses = [];
    public string $template = '';
    public $result = false;
    public ?Throwable $failure = null;
    public string $failureStage = '';
    public function __construct() { $GLOBALS['compositionEmails'][] = $this; }
    private function record($stage, array $arguments): void {
        $this->calls[] = [$stage, $arguments];
        if ($this->failure !== null && $this->failureStage === $stage) throw $this->failure;
    }
    public function setTemplate($template): void { $this->record('template', [$template]); $this->template = $template; }
    public function addVariable($key, $value): void { $this->record('variable', [$key, $value]); $this->variables[$key] = $value; }
    public function addAddress($address): void { $this->record('address', [$address]); $this->addresses[] = $address; }
    public function send() { $this->record('send', []); return $this->result; }
}
class Email extends CompositionEmail {
    public function __construct() {
        parent::__construct();
        $this->result = $GLOBALS['compositionMailResult'];
        $this->failure = $GLOBALS['compositionMailFailure']; $this->failureStage = 'send';
    }
}

/** Delivery trace makes deferred field sampling observable without a real clock/transport. */
final class CompositionOrderedEmail extends CompositionEmail {
    private $observer;
    public function __construct(callable $observer) { parent::__construct(); $this->observer = $observer; ($this->observer)('construct', []); }
    public function setTemplate($template): void { ($this->observer)('template', [$template]); parent::setTemplate($template); }
    public function addVariable($key, $value): void { ($this->observer)('variable', [$key,$value]); parent::addVariable($key,$value); }
    public function addAddress($address): void { ($this->observer)('address', [$address]); parent::addAddress($address); }
    public function send() { ($this->observer)('send', []); return parent::send(); }
}

$ownedRoot = sys_get_temp_dir().'/webengine-workflow-composition-'.bin2hex(random_bytes(8));
mkdir($ownedRoot.'/includes/config/modules', 0700, true);
$previousIp = $_SERVER['REMOTE_ADDR'] ?? null; $_SERVER['REMOTE_ADDR'] = '192.0.2.20';
$initialBufferLevel = ob_get_level();
try {
    file_put_contents($ownedRoot.'/includes/config/modules/register.xml', '<config><verify_email>0</verify_email><send_welcome_email>1</send_welcome_email><automatic_login>0</automatic_login></config>');
    $kernel = new Kernel($ownedRoot); $GLOBALS['compositionKernel'] = $kernel;
    $kernel->services()->replace('connections', static function () {
        ++$GLOBALS['compositionKernelConnections']; throw new LogicException('Kernel must not resolve workflow connections.');
    });
    foreach (['tasks','logger','payments.shop','identity'] as $id) $kernel->services()->replace($id, static function () {
        throw new LogicException('Workflow resolved an unrelated service.');
    });
    $instances = new ReflectionProperty($kernel->services(), 'instances'); $instances->setAccessible(true);
    compositionCheck(!array_key_exists('account.workflows', $instances->getValue($kernel->services())), 'Kernel registration leaves workflow factory unresolved');
    compositionCheck($GLOBALS['compositionConnections'] === [] && $GLOBALS['compositionEmails'] === []
        && $GLOBALS['compositionModuleCalls'] === [], 'Kernel construction opens no account/mail/configuration workflow dependencies');

    $owner = new CompositionAccountDatabase(); $GLOBALS['compositionAccountOwner'] = $owner;
    $account = new CompositionAccount();
    compositionCheck($GLOBALS['compositionConnections'] === [], 'Account construction opens no database: a request that reads one of them no longer pays for the login of the others');
    compositionCheck($account->owner() === $owner && $account->codec()->mode() === 'wzmd5', 'Account retains the supplied owning handle and initial codec');
    compositionCheck($GLOBALS['compositionConnections'] === ['Me_MuOnline'], 'The account connection is opened on first use, and the game connection is not opened at all');
    compositionCheck(!array_key_exists('account.workflows', $instances->getValue($kernel->services()))
        && $GLOBALS['compositionEmails'] === [], 'Account construction leaves workflow factory and Email lazy');
    $GLOBALS['compositionConfig']['SQL_PASSWORD_ENCRYPTION'] = 'phpmd5';
    $GLOBALS['compositionConfig']['error_reporting'] = true;
    ob_start(); $account->registerAccount('FacadeOne', 'Secret7', 'Secret7', 'facade@example.test'); $facadeBody = ob_get_clean();
    compositionCheck($facadeBody === '', 'Disabled Season 1 retains empty legacy configuration output');
    $factory = $kernel->services()->get('account.workflows');
    compositionCheck($factory instanceof WorkflowFactory
        && $factory === $kernel->services()->get('account.workflows'), 'Account facade uses the actual memoized Kernel workflow factory');
    compositionCheck($GLOBALS['compositionBackendCalls'] >= 2 && $GLOBALS['compositionModuleCalls'] === ['register'], 'Facade factory route reads only owned module configuration');
    compositionCheck($GLOBALS['compositionConnections'] === ['Me_MuOnline']
        && $GLOBALS['compositionKernelConnections'] === 0, 'Facade workflow creates no second owning connection');
    compositionCheck($owner->transactions === 1 && strpos($owner->writes[0][0], '[dbo].[fn_md5](?, ?)') !== false
        && array_slice($owner->writes[0][1], 0, 3) === ['FacadeOne','Secret7','FacadeOne'], 'Credential insert uses the original Account codec after global configuration changes');
    compositionCheck($GLOBALS['compositionResponses'] === [['message',['success','success_1']], ['redirect',[2,'login/',5]]], 'Facade retains success/message and delayed-login mapping');
    compositionCheck(count($GLOBALS['compositionEmails']) === 1
        && $GLOBALS['compositionEmails'][0]->template === 'WELCOME_EMAIL', 'Email is constructed only for the actual welcome delivery');

    $beforeBuild = [count($owner->reads), count($owner->writes), count($GLOBALS['compositionEmails']), count($GLOBALS['compositionModuleCalls'])];
    $first = $factory->forAccount($account, $account->owner(), $account->codec(), $account->debug(), '1111111111111');
    $second = $factory->forAccount($account, $account->owner(), $account->codec(), $account->debug(), '1111111111111');
    compositionCheck($first instanceof Workflows && $second instanceof Workflows && $first !== $second, 'Memoized factory builds fresh workflow instances');
    compositionCheck($beforeBuild === [count($owner->reads),count($owner->writes),count($GLOBALS['compositionEmails']),count($GLOBALS['compositionModuleCalls'])], 'Workflow construction stays lazy for persistence/configuration/mail');
    file_put_contents($ownedRoot.'/includes/config/modules/register.xml', '<config><verify_email>0</verify_email><send_welcome_email>1</send_welcome_email><automatic_login>1</automatic_login></config>');
    $kernel->config()->forget('register');
    $responseSnapshot = $GLOBALS['compositionResponses'];
    $one = $first->registerAccount('ServiceOne','Secret8','Secret8','one@example.test');
    $two = $second->registerAccount('ServiceTwo','Secret9','Secret9','two@example.test');
    compositionCheck($one['message'] === 'success_1' && $one['verification'] === false
        && $one['configuration']['automatic_login'] === '1' && $two['message'] === 'success_1', 'Direct services return registration outcomes even with automatic login enabled');
    compositionCheck($GLOBALS['compositionResponses'] === $responseSnapshot, 'Direct service registration performs no messages/login/redirects');
    compositionCheck(count($GLOBALS['compositionEmails']) === 3
        && $GLOBALS['compositionEmails'][1] !== $GLOBALS['compositionEmails'][2], 'Every factory-produced workflow delivery creates a fresh Email');
    compositionCheck($GLOBALS['compositionEmails'][1]->addresses === ['one@example.test']
        && $GLOBALS['compositionEmails'][2]->addresses === ['two@example.test']
        && $GLOBALS['compositionEmails'][1]->variables === ['{USERNAME}'=>'ServiceOne'], 'Delivery variables and recipients do not leak across sends');
    compositionCheck($first->changePasswordProcess(42,'Existing','Original7','NextPass7','NextPass7') === 'success_2', 'Direct password workflow returns its preserved success outcome');
    compositionCheck($GLOBALS['compositionResponses'] === $responseSnapshot, 'Direct password workflow emits no presentation or login actions');
    $lastWrite = $owner->writes[count($owner->writes)-1];
    compositionCheck(strpos($lastWrite[0], '[dbo].[fn_md5](?, ?)') !== false
        && $lastWrite[1] === ['NextPass7','Existing',42,'Existing'], 'Inherited credential mutation keeps the same owner and canonical original codec');
    compositionCheck($GLOBALS['compositionConnections'] === ['Me_MuOnline']
        && $GLOBALS['compositionKernelConnections'] === 0, 'Multiple direct workflows do not resolve a second database');

    $GLOBALS['compositionConfig']['season_1_support'] = true;
    $beforeSeason = count($owner->writes);
    ob_start(); $season = $first->registerAccount('SeasonOne','Secret7','Secret7','season@example.test'); $seasonBody = ob_get_clean();
    compositionCheck($season['message'] === 'success_1' && $seasonBody === '1'
        && count($owner->writes) === $beforeSeason+1, 'Factory preserves legacy no-return configuration quirk rather than enabling a Season 1 insert');
    compositionCheck(in_array(['season_1_support',false],$GLOBALS['compositionConfigurationCalls'],true), 'Factory uses config(key) without changing the return flag');
    $GLOBALS['compositionConfig']['season_1_support'] = false;

    $GLOBALS['compositionMailFailure'] = new Exception('Synthetic mail exception.');
    compositionCheck($first->registerAccount('MailFails','Secret7','Secret7','fails@example.test')['message'] === 'success_1', 'Factory retains captured Account debug mode after globals change');
    $engineFailure = new Error('Synthetic mail engine failure.'); $GLOBALS['compositionMailFailure'] = $engineFailure;
    compositionCheck(compositionFailure(static function () use ($first) {
        $first->registerAccount('MailError','Secret7','Secret7','error@example.test');
    }) === $engineFailure, 'Unexpected mail Error propagates unchanged through factory-produced service');
    $GLOBALS['compositionMailFailure'] = null;
    compositionCheck($GLOBALS['compositionResponses'] === $responseSnapshot, 'All direct service outcomes and failures leave response adapters untouched');

    $created = 0; $emailCount = count($GLOBALS['compositionEmails']);
    $mailer = new LegacyWorkflowMailer(static function () use (&$created) { ++$created; return new CompositionEmail(); });
    compositionCheck($created === 0 && count($GLOBALS['compositionEmails']) === $emailCount, 'Injected Email factory remains lazy');
    compositionCheck($mailer->send('CHANGE_PASSWORD',['{USERNAME}'=>'Fixture','{NEW_PASSWORD}'=>12345678],null) === null,
        'Legacy mail adapter ignores false send results and forwards untyped recipient/password inputs');
    $sent = $GLOBALS['compositionEmails'][count($GLOBALS['compositionEmails'])-1];
    compositionCheck($sent->calls === [['template',['CHANGE_PASSWORD']], ['variable',['{USERNAME}','Fixture']],
        ['variable',['{NEW_PASSWORD}',12345678]], ['address',[null]], ['send',[]]], 'Mail adapter retains template/variable/address/send ordering and scalar values');
    $mailer->send('WELCOME_EMAIL',['{USERNAME}'=>'Second'],'second@example.test');
    compositionCheck($created === 2 && $sent !== $GLOBALS['compositionEmails'][count($GLOBALS['compositionEmails'])-1], 'Injected Email factory runs once per delivery');
    foreach (['exception','error'] as $kind) {
        foreach (['factory','template','variable','address','send'] as $stage) {
            $failure = $kind === 'exception' ? new Exception('Synthetic adapter exception.') : new Error('Synthetic adapter Error.');
            $stageMailer = new LegacyWorkflowMailer(static function () use ($stage,$failure) {
                if ($stage === 'factory') throw $failure;
                $email = new CompositionEmail(); $email->failure = $failure; $email->failureStage = $stage; return $email;
            });
            compositionCheck(compositionFailure(static function () use ($stageMailer) {
                $stageMailer->send('WELCOME_EMAIL',['{USERNAME}'=>'Fixture'],'fixture@example.test');
            }) === $failure, 'Mail adapter preserves '.$kind.' identity from '.$stage);
        }
    }

    // Deferred date/row fields are sampled at their original ordered Email stages.
    $deferredTrace = []; $syntheticInstant = 'before-construction'; $recipientRow = null;
    $deferredMailer = new LegacyWorkflowMailer(static function () use (&$deferredTrace,&$syntheticInstant,&$recipientRow) {
        return new CompositionOrderedEmail(static function ($stage,$arguments) use (&$deferredTrace,&$syntheticInstant,&$recipientRow) {
            $deferredTrace[] = [$stage,$arguments];
            if ($stage === 'construct') $syntheticInstant = 'after-construction';
            if ($stage === 'template') $syntheticInstant = 'after-template';
            if ($stage === 'variable' && $arguments[0] === '{USERNAME}') {
                $syntheticInstant = 'after-username'; $recipientRow = ['Email'=>'deferred@example.test'];
            }
        });
    });
    compositionCheck($deferredTrace === [], 'Deferred mail construction and fields remain lazy until send');
    $deferredMailer->send('PASSWORD_RECOVERY_REQUEST', [
        '{USERNAME}'=>'Fixture',
        '{DATE}'=>static function () use (&$deferredTrace,&$syntheticInstant) {
            $deferredTrace[] = ['date-read',[$syntheticInstant]]; return $syntheticInstant;
        },
        '{ROW}'=>static function () use (&$deferredTrace,&$recipientRow) {
            $deferredTrace[] = ['row-read',[]]; return $recipientRow['Email'];
        },
        '{CALLABLE_NAME}'=>'strlen'
    ], static function () use (&$deferredTrace,&$recipientRow) {
        $deferredTrace[] = ['recipient-read',[]]; return $recipientRow['Email'];
    });
    compositionCheck($deferredTrace === [
        ['construct',[]], ['template',['PASSWORD_RECOVERY_REQUEST']], ['variable',['{USERNAME}','Fixture']],
        ['date-read',['after-username']], ['variable',['{DATE}','after-username']], ['row-read',[]],
        ['variable',['{ROW}','deferred@example.test']], ['variable',['{CALLABLE_NAME}','strlen']],
        ['recipient-read',[]], ['address',['deferred@example.test']], ['send',[]]
    ], 'Deferred date/row/recipient sampling retains constructor/template/ordered-variable/address/send timing');
    compositionCheck(count(array_filter($deferredTrace, static function ($entry) { return $entry[0] === 'date-read'; })) === 1,
        'Each deferred field resolves once and callable strings remain ordinary values');

    foreach (['exception','error'] as $kind) {
        foreach (['variable','recipient'] as $field) {
            $fieldFailure = $kind === 'exception' ? new Exception('Synthetic deferred-field exception.') : new Error('Synthetic deferred-field Error.');
            $fieldTrace = [];
            $fieldMailer = new LegacyWorkflowMailer(static function () use (&$fieldTrace) {
                return new CompositionOrderedEmail(static function ($stage,$arguments) use (&$fieldTrace) { $fieldTrace[] = [$stage,$arguments]; });
            });
            $supplier = static function () use (&$fieldTrace,$field,$fieldFailure) {
                $fieldTrace[] = [$field.'-read',[]]; throw $fieldFailure;
            };
            $variables = ['{USERNAME}'=>'Fixture','{DATE}'=>$field === 'variable' ? $supplier : 'sampled'];
            $address = $field === 'recipient' ? $supplier : 'unused@example.test';
            compositionCheck(compositionFailure(static function () use ($fieldMailer,$variables,$address) {
                $fieldMailer->send('PASSWORD_RECOVERY_REQUEST',$variables,$address);
            }) === $fieldFailure, 'Deferred '.$field.' preserves '.$kind.' identity');
            $expected = [['construct',[]], ['template',['PASSWORD_RECOVERY_REQUEST']], ['variable',['{USERNAME}','Fixture']]];
            if ($field === 'recipient') $expected[] = ['variable',['{DATE}','sampled']];
            $expected[] = [$field.'-read',[]];
            compositionCheck($fieldTrace === $expected, 'Deferred '.$field.' failure stops only at its original field stage');
        }
    }
    foreach (['construct','template'] as $earlyStage) {
        $earlyTrace = []; $earlyFailure = new Exception('Synthetic early mail failure.'); $evaluated = 0;
        $earlyMailer = new LegacyWorkflowMailer(static function () use (&$earlyTrace,$earlyStage,$earlyFailure) {
            return new CompositionOrderedEmail(static function ($stage,$arguments) use (&$earlyTrace,$earlyStage,$earlyFailure) {
                $earlyTrace[] = [$stage,$arguments]; if ($stage === $earlyStage) throw $earlyFailure;
            });
        });
        $unused = static function () use (&$evaluated) { ++$evaluated; return 'unused'; };
        compositionCheck(compositionFailure(static function () use ($earlyMailer,$unused) {
            $earlyMailer->send('PASSWORD_RECOVERY_REQUEST',['{DATE}'=>$unused],$unused);
        }) === $earlyFailure && $evaluated === 0, 'Failure at '.$earlyStage.' does not evaluate deferred values');
    }
} finally {
    while (ob_get_level() > $initialBufferLevel) ob_end_clean();
    if ($previousIp === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $previousIp;
    $resolved = realpath($ownedRoot); $temporaryBase = realpath(sys_get_temp_dir());
    if ($resolved === false || $temporaryBase === false
        || strpos($resolved, $temporaryBase.DIRECTORY_SEPARATOR) !== 0
        || strpos(basename($resolved), 'webengine-workflow-composition-') !== 0)
        throw new RuntimeException('Unsafe workflow fixture cleanup.');
    unlink($resolved.'/includes/config/modules/register.xml');
    rmdir($resolved.'/includes/config/modules'); rmdir($resolved.'/includes/config');
    rmdir($resolved.'/includes'); rmdir($resolved);
}
echo "PASS: $checks account workflow composition, owner, lazy delivery and pure outcome contracts. No installed configuration, database or mail transport.\n";
