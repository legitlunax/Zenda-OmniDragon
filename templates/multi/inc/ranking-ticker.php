<?php
if(!defined('access')||!access)exit;
$tickerLanguage=$_SESSION['language_display']??'en';

$tickerCopy=\WebEngine\Backend\Localization\Catalog::runtime()->group('ranking-ticker');
$tickerEscape=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
$tickerTones=\WebEngine\Backend\PublicSite\Presentation::instance()->tickerTones();
if(!$tickerLeaders)return;
?>
<aside id="ranking-ticker" class="ranking-ticker" aria-label="<?php echo $tickerEscape($tickerCopy['title']); ?>" data-ranking-ticker>
    <div class="ranking-ticker-viewport"><div class="ranking-ticker-track">
    <?php for($tickerCopyIndex=0;$tickerCopyIndex<2;$tickerCopyIndex++): ?>
    <div class="ranking-ticker-group"<?php echo $tickerCopyIndex===1?' aria-hidden="true"':''; ?>>
        <?php foreach($tickerLeaders as $tickerIndex=>$tickerEntry): ?>
        <a class="ranking-ticker-item ranking-ticker-tone-<?php echo !empty($tickerEntry['honor'])?'gold':$tickerTones[$tickerIndex%count($tickerTones)]; ?><?php echo !empty($tickerEntry['honor'])?' ranking-ticker-honor':($tickerEntry['fame']?' ranking-ticker-fame':''); ?>" href="<?php echo $tickerEscape(__BASE_URL__.'rankings/'.rawurlencode($tickerEntry['slug']).'/'); ?>"<?php echo $tickerCopyIndex===1?' tabindex="-1"':''; ?>>
            <i class="fa-solid <?php echo !empty($tickerEntry['honor'])?'fa-medal':($tickerEntry['fame']?'fa-crown':($tickerEntry['guild']?'fa-shield-halved':'fa-trophy')); ?>" aria-hidden="true"></i>
            <span><?php echo $tickerEscape(($tickerEntry['fame']?$tickerCopy['fame'].' · ':'').$tickerEntry['title']); ?></span><b>#1</b><strong><?php echo $tickerEscape($tickerEntry['name']); ?></strong>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endfor; ?>
    </div></div>
</aside>
