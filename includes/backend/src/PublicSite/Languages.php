<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;

final class Languages
{
    public static function installed(string $directory): array
    {
        require_once dirname(__DIR__).'/Localization/Catalog.php';
        $labels=[];foreach(\WebEngine\Backend\Localization\Catalog::locales() as $code=>$details)$labels[$code]=$details[1];
        $flags = ['en'=>'en.png','es'=>'ar.png','pt'=>'br.png','cn'=>'cn.png','ru'=>'ru.png','ro'=>'ro.png',
            'ja'=>'flags/jp.gif','vi'=>'flags/vn.gif','hi'=>'flags/in.gif','ph'=>'flags/ph.gif','lt'=>'flags/lt.gif'];
        $result = [];
        foreach (glob(rtrim($directory, '/\\').'/*', GLOB_ONLYDIR) ?: [] as $path) {
            $code = basename($path);
            if (preg_match('/^[a-z]{2}$/D', $code) && is_file($path.'/language.php')) $result[$code] = [$labels[$code] ?? strtoupper($code), $flags[$code] ?? 'flags/default.gif'];
        }
        ksort($result);
        return $result;
    }
}
