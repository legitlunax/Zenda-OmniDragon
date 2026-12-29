<?php
require_once dirname(__DIR__, 1).'/includes/backend/src/PublicSite/Copy.php';
require_once dirname(__DIR__, 1).'/includes/classes/class.sitebranding.php';
/** WebEngine CMS - Downloads */
$language = isset($_SESSION['language_display']) ? strtolower((string)$_SESSION['language_display']) : 'en';
$t = \WebEngine\Backend\PublicSite\Copy::get('downloads', $language);
$e = function($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
try {
    if(!mconfig('active')) throw new Exception(lang('error_47',true));
    $downloads = loadCache('downloads.cache');
    $groups = array_fill_keys(array_keys(\WebEngine\Backend\PublicSite\DownloadCatalog::types()), []);
    if(is_array($downloads)) {
        foreach($downloads as $download) {
            if(!is_array($download))continue;
            $type = isset($download['download_type']) ? (int)$download['download_type'] : 0;
            if($type===1&&\WebEngine\Backend\PublicSite\DownloadCatalog::platform($download)==='Android APK')$type=4;
            if(isset($groups[$type])) $groups[$type][] = $download;
        }
    }
    $sections = array();
    foreach(\WebEngine\Backend\PublicSite\Presentation::instance()->downloadSections() as $section)
        $sections[] = array('enabled'=>$section['enabled'],'type'=>$section['type'],'id'=>$section['id'],'title'=>$t[$section['title']]??$section['title'],'info'=>$t[$section['info']]??$section['info'],'icon'=>$section['icon']);
    $sections = array_values(array_filter($sections, function($section) {
        $enabled=mconfig($section['enabled']);
        if($section['enabled']==='show_apk_downloads'&&$enabled===null)$enabled=mconfig('show_client_downloads');
        return in_array($enabled,[true,1,'1'],true);
    }));
    echo '<div class="dg-page"><header class="dg-hero"><div class="dg-hero-copy"><div class="dg-hero-title"><span class="dg-eyebrow">'.$e($t['eyebrow']).'</span><h1>'.$e($t['title']).'</h1></div><div class="dg-hero-meta"><p>'.$e($t['intro']).'</p><div class="dg-platforms"><span class="dg-platform"><i class="fa-brands fa-windows" aria-hidden="true"></i>'.$e($t['windows']).'</span><span class="dg-platform"><i class="fa-brands fa-android" aria-hidden="true"></i>'.$e($t['android']).'</span></div></div></div></header>';
    if($sections) {
        echo '<nav class="dg-nav" aria-label="'.$e($t['archive']).'">';
        foreach($sections as $section) {
            echo '<a href="#dg-'.$e($section['id']).'"><i class="'.$e($section['icon']).'" aria-hidden="true"></i><span>'.$e($section['title']).'</span><b>'.count($groups[$section['type']]).'</b><i class="fa-solid fa-arrow-down dg-nav-arrow" aria-hidden="true"></i></a>';
        }
        echo '</nav>';
    }
    echo '<div class="dg-library">';
    foreach($sections as $section) {
        $list = $groups[$section['type']];
        echo '<section class="dg-section dg-section-'.$e($section['id']).'" id="dg-'.$e($section['id']).'" aria-labelledby="dg-heading-'.$e($section['id']).'"><header class="dg-section-heading"><div><h2 id="dg-heading-'.$e($section['id']).'">'.$e($section['title']).'</h2><p>'.$e($section['info']).'</p></div><span class="dg-count">'.count($list).' '.$e($t['files']).'</span></header>';
        if(!$list) {
            echo '<div class="dg-empty"><i class="'.$e($section['icon']).'" aria-hidden="true"></i><p>'.$e($t['empty']).'</p></div>';
        } else {
            echo '<div class="dg-grid">';
            foreach($list as $download) {
                $title = isset($download['download_title']) ? $download['download_title'] : '';
                $description = isset($download['download_description']) ? strip_tags($download['download_description']) : '';
                $size = isset($download['download_size']) ? round((float)$download['download_size'], 2) : 0;
                $link = isset($download['download_link']) ? trim((string)$download['download_link']) : '';
                $host = parse_url($link, PHP_URL_HOST);
                $validLink = filter_var($link, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($link, PHP_URL_SCHEME)), array('http','https'), true);
                $platform=\WebEngine\Backend\PublicSite\DownloadCatalog::platform($download);
                echo '<article class="dg-card"><div class="dg-card-top"><span class="dg-card-glyph"><i class="'.$e($section['icon']).'" aria-hidden="true"></i></span><span class="dg-card-kind">'.$e($section['title']).'</span></div><h3>'.$e($title).'</h3><span class="dg-device">'.$e($platform).'</span><p class="dg-description">'.$e($description).'</p><dl class="dg-file-details"><div><dt>'.$e($t['size']).'</dt><dd>'.$e($size).' '.$e(lang('downloads_txt_4',true)).'</dd></div>';
                if($validLink && $host) echo '<div><dt>'.$e($t['host']).'</dt><dd>'.$e(preg_replace('/^www\./i', '', $host)).'</dd></div>';
                echo '</dl>';
                if($validLink) {
                    echo '<a class="dg-download" href="'.$e($link).'" target="_blank" rel="noopener noreferrer" aria-label="'.$e($t['open'].': '.$title).'"><i class="fa-solid fa-download" aria-hidden="true"></i><span>'.$e(lang('downloads_txt_5',true)).'</span><i class="fa-solid fa-arrow-up-right-from-square dg-external" aria-hidden="true"></i></a>';
                } else {
                    echo '<span class="dg-download dg-unavailable">'.$e($t['unavailable']).'</span>';
                }
                echo '</article>';
            }
            echo '</div>';
        }
        echo '</section>';
    }
    echo '</div>';
    if($sections) {
        echo '<aside class="dg-guide" aria-labelledby="dg-guide-title"><h2 id="dg-guide-title"><i class="fa-regular fa-circle-question" aria-hidden="true"></i>'.$e($t['guide']).'</h2><ol>';
        for($step=1; $step<=3; $step++) echo '<li><span class="dg-step">0'.$step.'</span><div><h3>'.$e($t['step'.$step]).'</h3><p>'.$e($t['step'.$step.'Info']).'</p></div></li>';
        echo '</ol></aside>';
    }
    echo '</div>';
} catch(Exception $ex) {
    message('error', $ex->getMessage());
}
