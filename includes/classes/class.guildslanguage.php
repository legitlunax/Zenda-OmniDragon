<?php
/** Uses the language catalog loaded by WebEngine, with English fallback. */
class GuildsLanguage {
    public static function text($phrase) {
        global $lang;
        static $english;
        if($english === null) $english = require dirname(__DIR__).'/languages/en/guilds.php';
        return isset($lang['guilds'][$phrase]) ? $lang['guilds'][$phrase] : ($english[$phrase] ?? $phrase);
    }
    public static function html($phrase) {
        return htmlspecialchars(self::text($phrase),ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
    }
}
