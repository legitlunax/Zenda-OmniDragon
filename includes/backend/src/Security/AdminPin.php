<?php
declare(strict_types=1);
namespace WebEngine\Backend\Security;

use DomainException;

/** Optional per-administrator custom PIN (letters, numbers, symbols) for AdminCP unlock. */
final class AdminPin
{
    public const MIN_LENGTH = 4;
    public const MAX_LENGTH = 64;

    public static function validateFormat(string $pin): void
    {
        $length = strlen($pin);
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new DomainException('Security PIN must be between ' . self::MIN_LENGTH . ' and ' . self::MAX_LENGTH . ' characters.');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $pin) === 1) {
            throw new DomainException('Security PIN contains invalid control characters.');
        }
    }

    public static function hash(string $pin): string
    {
        self::validateFormat($pin);
        return password_hash($pin, PASSWORD_DEFAULT);
    }

    public static function verify(string $pin, ?string $storedHash): bool
    {
        if (!is_string($storedHash) || $storedHash === '') {
            return false;
        }
        if ($pin === '' || strlen($pin) > self::MAX_LENGTH) {
            return false;
        }
        return password_verify($pin, $storedHash);
    }

    public static function configuredHash(array $config, string $username): ?string
    {
        $pins = $config['admin_pins'] ?? null;
        if (!is_array($pins)) {
            return null;
        }
        $hash = $pins[$username] ?? null;
        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    public static function isEnabled(array $config, string $username): bool
    {
        return self::configuredHash($config, $username) !== null;
    }

    public static function setForUser(array $storedConfig, string $username, string $newPin, string $confirmPin, ?string $currentPin = null): array
    {
        if ($username === '') {
            throw new DomainException('An administrator account is required.');
        }
        if (!hash_equals($newPin, $confirmPin)) {
            throw new DomainException('The new security PIN and confirmation do not match.');
        }
        self::validateFormat($newPin);

        $existingHash = self::configuredHash($storedConfig, $username);
        if ($existingHash !== null) {
            if (!is_string($currentPin) || !self::verify($currentPin, $existingHash)) {
                throw new DomainException('The current security PIN is incorrect.');
            }
        }

        if (!isset($storedConfig['admin_pins']) || !is_array($storedConfig['admin_pins'])) {
            $storedConfig['admin_pins'] = [];
        }
        $storedConfig['admin_pins'][$username] = self::hash($newPin);
        return $storedConfig;
    }

    public static function removeForUser(array $storedConfig, string $username, ?string $currentPin = null, bool $bypassCurrentCheck = false): array
    {
        if ($username === '') {
            throw new DomainException('An administrator account is required.');
        }
        $existingHash = self::configuredHash($storedConfig, $username);
        if ($existingHash === null) {
            throw new DomainException('No security PIN is currently configured for this account.');
        }
        if (!$bypassCurrentCheck) {
            if (!is_string($currentPin) || !self::verify($currentPin, $existingHash)) {
                throw new DomainException('The current security PIN is incorrect.');
            }
        }

        unset($storedConfig['admin_pins'][$username]);
        if (empty($storedConfig['admin_pins'])) {
            unset($storedConfig['admin_pins']);
        }
        return $storedConfig;
    }
}
