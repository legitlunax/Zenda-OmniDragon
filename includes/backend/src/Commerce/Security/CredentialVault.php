<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Security;

/** Optional overrides only. The normal Core connection inherits CMS credentials. */
final class CredentialVault
{
    private string $key;
    public function __construct(?string $encodedKey = null)
    {
        $encodedKey = $encodedKey ?? (string)getenv('ZENDAMOD_COMMERCE_KEY');
        $key = base64_decode($encodedKey, true);
        if (!is_string($key) || strlen($key) !== 32 || !extension_loaded('openssl')) {
            throw new \RuntimeException('An independent 32-byte Commerce encryption key and OpenSSL are required for credential overrides.');
        }
        $this->key = $key;
    }
    public function encrypt(string $plaintext): string
    {
        if (strlen($plaintext) > 8192) throw new \DomainException('The credential is too long.');
        $nonce = random_bytes(12); $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, 'ZendaMod.CommerceCore.v1', 16);
        if (!is_string($ciphertext) || strlen($tag) !== 16) throw new \RuntimeException('Credential encryption failed.');
        return 'v1.'.base64_encode($nonce.$tag.$ciphertext);
    }
    public function decrypt(string $envelope): string
    {
        if (strpos($envelope, 'v1.') !== 0 || strlen($envelope) > 12000) throw new \DomainException('The encrypted credential is invalid.');
        $data = base64_decode(substr($envelope, 3), true);
        if (!is_string($data) || strlen($data) < 28) throw new \DomainException('The encrypted credential is invalid.');
        $plaintext = openssl_decrypt(substr($data, 28), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16), 'ZendaMod.CommerceCore.v1');
        if (!is_string($plaintext)) throw new \DomainException('The encrypted credential could not be authenticated.');
        return $plaintext;
    }
}
