<?php
declare(strict_types=1);
namespace WebEngine\Backend\Licensing;

/** Ed25519 compatibility without a required native Sodium extension. */
final class Crypto
{
    public static function initialize(): void
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            require_once dirname(__DIR__, 2).'/vendor/sodium_compat/autoload.php';
        }
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            throw new \RuntimeException('The bundled license verification library is unavailable.');
        }
    }

    public static function release(string &$secret): void
    {
        // PHP cannot promise secure memory erasure without the native extension.
        if (extension_loaded('sodium')) sodium_memzero($secret);
        else $secret = '';
    }
}
