<?php
declare(strict_types=1);
namespace WebEngine\Backend\PublicSite;
require_once dirname(__DIR__).'/Localization/Catalog.php';

/** Shared template dictionaries use the installed language directory and English fallback. */
final class Copy
{
    public static function all(string $group): array
    {
        $result = [];
        $locales=['en','es','pt'];
        if(defined('__PATH_LANGUAGES__'))foreach(glob(rtrim(__PATH_LANGUAGES__,'/\\').'/*',GLOB_ONLYDIR)?:[] as $path){
            $locale=basename($path);if(preg_match('/^[a-z]{2}$/D',$locale))$locales[]=$locale;
        }
        foreach (array_unique($locales) as $locale) $result[$locale] = self::get($group, $locale);
        return $result;
    }
    public static function get(string $group, string $locale): array
    {
        $copy=\WebEngine\Backend\Localization\Catalog::runtime()->group('public',$locale)[$group]??[];
        if($group==='downloads'){
            $platformCopy=[
                'en'=>['pc'=>'PC game client','android'=>'Android APK','androidInfo'=>'Play on mobile. Download the Android package provided by the server.'],
                'es'=>['pc'=>'Cliente para PC','android'=>'APK para Android','androidInfo'=>'Juega en tu móvil. Descarga el paquete Android del servidor.'],
                'pt'=>['pc'=>'Cliente para PC','android'=>'APK para Android','androidInfo'=>'Jogue no celular. Baixe o pacote Android do servidor.'],
            ];
            $copy=array_replace($platformCopy[$locale]??$platformCopy['en'],$copy);
        }
        return $copy;
    }
}
