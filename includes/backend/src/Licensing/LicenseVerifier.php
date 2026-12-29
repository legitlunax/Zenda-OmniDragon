<?php
declare(strict_types=1);
namespace WebEngine\Backend\Licensing;

require_once __DIR__.'/Crypto.php';

final class LicenseVerifier
{
    public const CONTEXT = "ZendaMU/offline-license/v1\0";
    public const PRODUCT = 'zendamu-cms';
    public const EDITIONS = ['standard', 'professional', 'enterprise'];
    private const KEYS = ['format', 'id', 'product', 'edition', 'domain', 'allow_www', 'issued_at', 'permanent', 'revision'];

    public static function canonical(array $data): string
    {
        if (count($data) !== count(self::KEYS) || array_diff(self::KEYS, array_keys($data))) throw new \RuntimeException('Invalid license fields.');
        $ordered = []; foreach (self::KEYS as $key) $ordered[$key] = $data[$key];
        if ($ordered['format'] !== 1 || !is_string($ordered['id']) || !preg_match('/^ZM-[0-9]{6,12}$/D', $ordered['id']) || $ordered['product'] !== self::PRODUCT || !in_array($ordered['edition'], self::EDITIONS, true) || !is_string($ordered['domain']) || Domain::normalize($ordered['domain']) !== $ordered['domain'] || !is_bool($ordered['allow_www']) || $ordered['permanent'] !== true || !is_int($ordered['revision']) || $ordered['revision'] < 1 || !is_string($ordered['issued_at'])) throw new \RuntimeException('Invalid license format.');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $ordered['issued_at'], new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $ordered['issued_at']) throw new \RuntimeException('Invalid license issue date.');
        return json_encode($ordered, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function verify(string $document, string $publicKey, string $host, ?string $edition = null, ?string $id = null): array
    {
        Crypto::initialize();
        if (strlen($document) > 16384 || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) throw new \RuntimeException('Invalid license envelope.');
        $envelope = json_decode($document, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($envelope) || count($envelope) !== 2 || !isset($envelope['payload'], $envelope['signature']) || !is_string($envelope['payload']) || !is_string($envelope['signature'])) throw new \RuntimeException('Invalid license envelope.');
        $payload = base64_decode($envelope['payload'], true); $signature = base64_decode($envelope['signature'], true);
        if ($payload === false || $signature === false || base64_encode($payload) !== $envelope['payload'] || base64_encode($signature) !== $envelope['signature'] || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || !sodium_crypto_sign_verify_detached($signature, self::CONTEXT.$payload, $publicKey)) throw new \RuntimeException('License signature is invalid.');
        $data = json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !hash_equals(self::canonical($data), $payload)) throw new \RuntimeException('License payload is not canonical.');
        if (($edition !== null && $data['edition'] !== $edition) || ($id !== null && $data['id'] !== $id)) throw new \RuntimeException('License product policy is incompatible.');
        if (!Domain::allows($data['domain'], $data['allow_www'], Domain::requestHost($host))) throw new \RuntimeException('This domain is not authorized.');
        return $data;
    }
}
