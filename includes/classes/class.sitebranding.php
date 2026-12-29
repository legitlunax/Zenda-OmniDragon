<?php
/** Public identity shared by templates; never derives a brand from a request host. */
final class SiteBranding
{
    public static function asset(string $purpose): string
    {
        $assets = function_exists('config') ? config('brand_assets', true) : [];
        $filename = is_array($assets) ? ($assets[$purpose]['filename'] ?? null) : null;
        if (!is_string($filename) || !preg_match('/\A[a-f0-9]{64}\.png\z/D', $filename)) return '';
        $path = dirname(__DIR__, 2).'/assets/brand/'.$filename;
        if (!is_file($path) || is_link($path) || !defined('__BASE_URL__')) return '';
        return rtrim(__BASE_URL__, '/').'/assets/brand/'.$filename;
    }

    public static function logoSize(array $fallback): array
    {
        if (self::asset('logo') === '') return $fallback;
        $assets = config('brand_assets', true);
        $filename = $assets['logo']['filename'];
        $info = @getimagesize(dirname(__DIR__, 2).'/assets/brand/'.$filename);
        return is_array($info) ? $info : $fallback;
    }

    public static function style(): string
    {
        $color = self::setting('brand_accent');
        $css = '';
        if (preg_match('/\A#[a-f0-9]{6}\z/Di', $color)) {
            require_once dirname(__DIR__).'/backend/src/PublicSite/Branding.php';
            $text = \WebEngine\Backend\PublicSite\Branding::contrast($color);
            $css .= ':root{--gb-blue:'.$color.';--gb-cyan:'.$color.';--theme-button-text:'.$text.'}';
            $css .= '.btn-primary,.mu-usercp-btn{background:'.$color.'!important;color:'.$text.'!important;border-color:'.$color.'!important}';
            $css .= '.btn-primary:focus-visible,.mu-usercp-btn:focus-visible{outline:3px solid currentColor;outline-offset:3px}';
        }
        $background = self::asset('background');
        if ($background !== '') {
            // Encode URL syntax as CSS escapes; configuration cannot terminate this string.
            $url = preg_replace_callback('/[^a-zA-Z0-9\/:._-]/', static function($m) { return '\\'.dechex(ord($m[0])).' '; }, $background);
            $css .= 'body.muex-body{background-image:linear-gradient(#0009,#0009),url("'.$url.'")!important;background-size:cover!important;background-position:center top!important;background-attachment:fixed!important}';
        }
        return $css === '' ? '' : '<style>'.$css.'</style>';
    }

    public static function setting(string $key): string
    {
        $value = function_exists('config') ? config($key, true) : null;
        return is_string($value) || is_numeric($value) ? trim((string)$value) : '';
    }

    public static function name(): string
    {
        $value = function_exists('config') ? config('server_name', true) : null;
        return is_string($value) && trim($value) !== '' ? trim($value) : 'MU Online';
    }

    public static function html(): string
    {
        return htmlspecialchars(self::name(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function url(string $key): string
    {
        if ($key === 'website_logo_url' && self::asset('logo') !== '') return self::asset('logo');
        $value = function_exists('config') ? config($key, true) : null;
        if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_URL)) return '';
        $parts = parse_url($value);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20\x7f]/', $value)) return '';
        return $value;
    }
}
