<?php
require_once dirname(__DIR__, 2).'/includes/classes/class.sitebranding.php';
class LegalPages {
    public static function language() {
        $lang = isset($_SESSION['language_display']) ? strtolower($_SESSION['language_display']) : 'en';
        return isset(\WebEngine\Backend\Localization\Catalog::locales()[$lang]) ? $lang : 'en';
    }
    public static function render($icon,$eyebrow,$title,$intro,$sections) {
        echo '<article class="zl-page"><header class="zl-hero"><div><span>'.htmlspecialchars($eyebrow).'</span><h1>'.htmlspecialchars($title).'</h1><p>'.htmlspecialchars($intro).'</p></div><i class="fa-solid '.htmlspecialchars($icon).'"></i></header><div class="zl-layout"><nav>';
        foreach($sections as $i=>$section) echo '<a href="#legal-'.$i.'"><b>'.str_pad($i+1,2,'0',STR_PAD_LEFT).'</b>'.htmlspecialchars($section[0]).'</a>';
        echo '</nav><main>';
        foreach($sections as $i=>$section) echo '<section id="legal-'.$i.'"><h2><span>'.str_pad($i+1,2,'0',STR_PAD_LEFT).'</span>'.htmlspecialchars($section[0]).'</h2><p>'.nl2br(htmlspecialchars($section[1])).'</p></section>';
        echo '</main></div><footer><i class="fa-solid fa-circle-info"></i> ' . SiteBranding::html() . ' · '.date('Y').'</footer></article>';
    }
}
