<?php
declare(strict_types=1);
namespace WebEngine\Backend\Licensing;

final class Domain
{
    public static function normalize(string $domain): string
    {
        $domain = strtolower(trim($domain));
        if(substr($domain,-1)==='.')$domain=substr($domain,0,-1);
        if ($domain === '' || strlen($domain) > 253 || preg_match('/[\s\x00-\x1f\x7f\/:@?#\\\\]/', $domain)) throw new \InvalidArgumentException('Enter a DNS domain without a URL, port or path.');
        if ($domain === 'localhost') return $domain;
        if (preg_match('/[^\x20-\x7e]/', $domain)) {
            if (!function_exists('idn_to_ascii')) throw new \InvalidArgumentException('Use the punycode form of international domains.');
            $domain = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (!is_string($domain)) throw new \InvalidArgumentException('Invalid international domain.');
        }
        if (filter_var($domain, FILTER_VALIDATE_IP) || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $domain)) throw new \InvalidArgumentException('A valid DNS domain is required.');
        return $domain;
    }

    public static function requestHost(string $authority): string
    {
        if(preg_match('/[\s\x00-\x1f\x7f]/',$authority))throw new \InvalidArgumentException('Invalid request host.');
        if (!preg_match('/^([^:]+)(?::([0-9]{1,5}))?$/D', $authority, $match)) throw new \InvalidArgumentException('Invalid request host.');
        if (isset($match[2]) && ((int)$match[2] < 1 || (int)$match[2] > 65535)) throw new \InvalidArgumentException('Invalid request port.');
        return self::normalize($match[1]);
    }

    public static function allows(string $licensed, bool $www, string $actual): bool
    {
        $licensed = self::normalize($licensed); $actual = self::normalize($actual);
        return hash_equals($licensed, $actual) || ($www && substr($licensed, 0, 4) !== 'www.' && hash_equals('www.'.$licensed, $actual));
    }
}
