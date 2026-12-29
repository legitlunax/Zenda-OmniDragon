<?php
declare(strict_types=1);
namespace WebEngine\Backend\CastleSiege;

/** Website copy and safe presentation helpers; no emulator or persistence access. */
final class Copy
{
    public static function text(string $key): string
    {
        require_once dirname(__DIR__).'/Localization/Catalog.php';
        return \WebEngine\Backend\Localization\Catalog::runtime()->group('castlesiege')[$key]??$key;
    }

    public static function html(string $key): string { return self::escape(self::text($key)); }
    public static function escape($value): string
    {
        return htmlspecialchars(is_scalar($value) ? (string)$value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function date($timestamp, string $timezone = 'UTC'): string
    {
        if (!is_numeric($timestamp) || (int)$timestamp <= 0) return '—';
        try {
            $date = new \DateTimeImmutable('@'.(int)$timestamp);
            return $date->setTimezone(new \DateTimeZone($timezone))->format('d/m/Y H:i T');
        } catch (\Exception $error) { return '—'; }
    }

    public static function rewardLabel(array $reward): string
    {
        if (isset($reward['label']) && is_string($reward['label'])) return $reward['label'];
        if (($reward['type'] ?? '') === 'vip') {
            return 'VIP '.(int)($reward['level'] ?? 0).' · '.(int)($reward['days'] ?? 0).' '.self::text('days');
        }
        $name = $reward['title'] ?? $reward['currency_title'] ?? $reward['reference'] ?? self::text('Currency');
        return number_format((float)($reward['amount'] ?? 0), 0, '.', ',').' '.(is_scalar($name) ? (string)$name : self::text('Currency'));
    }

}
