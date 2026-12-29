<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

use WebEngine\Backend\Game\PasswordCodec;

/** Builds a workflow for an already initialized Account; never resolves a new connection. */
final class WorkflowFactory
{
    public function forAccount($account, $database, PasswordCodec $codec, $debug, string $serial): Workflows
    {
        return new Workflows(new LegacyWorkflowRepository($account, $database, $codec), new LegacyWorkflowMailer(),
            static function ($module) { return \loadConfigurations($module); },
            static function ($key) { return \config($key); },
            static function ($key) { return \lang($key, true); },
            static function () { return $_SERVER['REMOTE_ADDR']; },
            static function () { return \__BASE_URL__; }, $debug, $serial,
            static function ($id, $code) use ($account) { return $account->generatePasswordChangeVerificationURL($id, $code); },
            static function ($id, $username) use ($account) { return $account->generateAccountRecoveryCode($id, $username); });
    }
}
