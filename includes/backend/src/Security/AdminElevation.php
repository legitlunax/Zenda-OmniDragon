<?php
declare(strict_types=1);
namespace WebEngine\Backend\Security;

/** Short administrative authorization independent of the persistent player login. */
final class AdminElevation
{
    /**
     * How long one password confirmation keeps the administration unlocked.
     *
     * The elevation stays bound to the administrator session and to the IP
     * that opened it, and the Lock button ends it at once. Ten hours is the
     * working day of an administrator who does not want to confirm the
     * password again between the sections of a maintenance task.
     */
    public const LIFETIME=36000;

    /** The lifetime as the administrator reads it: ten hours. */
    public static function lifetimeLabel(): string
    {
        $hours=(int)round(self::LIFETIME/3600);
        if ($hours<1) return max(1,(int)round(self::LIFETIME/60)).' minutes';
        return $hours===1 ? 'one hour' : $hours.' hours';
    }
    public static function valid(array $session,?int $now=null): bool
    {
        $now=$now??time();$at=$session['admincp_verified_at']??null;
        return is_int($at)&&$at<=$now&&$now-$at<self::LIFETIME
            &&is_string($session['username']??null)
            &&($session['admincp_verified_user']??null)===$session['username'];
    }
    public static function grant(?int $now=null): void
    {
        if(!is_string($_SESSION['username']??null)||$_SESSION['username']==='')throw new \LogicException('An authenticated account is required.');
        // The confirmation rotates the security token, never the session
        // identity. A rotation here would leave any request already in flight
        // - a page that asks the server a question while the administrator
        // works - holding the previous identity, and its answer would hand the
        // browser that previous identity back. The elevation would be gone and
        // the administrator would confirm the password again, and again. The
        // session identity is rotated where the account authenticates.
        $_SESSION['csrf_token']=bin2hex(random_bytes(32));
        $_SESSION['admincp_verified_at']=$now??time();
        $_SESSION['admincp_verified_user']=$_SESSION['username'];
    }
    /**
     * Ends the elevation.
     *
     * Only the authorization is ended. The session identity and the address
     * it is bound to belong to the session, not to the elevation: a lost
     * elevation must not make the workspace rotate the session identity
     * again, because every rotation is another chance for a request already in
     * flight to hand the browser a previous identity.
     */
    public static function clear(): void
    {
        unset($_SESSION['admincp_verified_at'],$_SESSION['admincp_verified_user']);
    }
    /**
     * Ends the elevation and forgets the administrative binding of the
     * session.
     *
     * A new identity owns neither: it starts its own session identity and
     * binds it to its own address.
     */
    public static function clearBinding(): void
    {
        self::clear();
        unset($_SESSION['admincp_rotated'],$_SESSION['admincp_bound_ip']);
    }
}
