<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Security;

use WebEngine\Backend\Security\AdminElevation;
use WebEngine\Backend\Security\AdminPolicy;

/** Use the CMS identity and short-lived elevation; never introduce another login. */
final class Guard
{
    public static function owner(array $administrators, array $session, ?int $now = null): string
    {
        $actor = $session['username'] ?? null;
        if (empty($session['valid']) || !isset($session['userid']) || !is_string($actor) || !AdminPolicy::isOwner($administrators, $actor) || !AdminElevation::valid($session, $now)) {
            throw new \DomainException('Owner access and current AdminCP password confirmation are required.');
        }
        return $actor;
    }

    public static function mutation(array $administrators, array $session, array $server, array $input, ?int $now = null): string
    {
        $actor = self::owner($administrators, $session, $now);
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST') throw new \DomainException('Submit this action using its administration form.');
        $token = $input['csrf_token'] ?? null;
        $expected = $session['csrf_token'] ?? null;
        if (!is_string($token) || !is_string($expected) || strlen($expected) !== 64 || !hash_equals($expected, $token)) {
            throw new \DomainException('The security token has expired. Refresh the page and try again.');
        }
        if (($input['commerce_complete'] ?? null) !== '1') throw new \DomainException('The form is incomplete. Reload this page before submitting.');
        return $actor;
    }
}
