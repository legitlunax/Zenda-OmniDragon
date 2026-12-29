<?php
if(!defined('access'))exit;
$cardName=(string)($card['full_name']??$card['name']??'Configured item');
$cardQuality=in_array($card['quality']??'', ['normal','excellent','ancient','currency','source'],true)?$card['quality']:'normal';
$cardClass=(!empty($cardOptions['compact'])?' is-compact':'').(!empty($cardOptions['inline'])?' is-inline':'');
$cardQuantity=$card['quantity']??null;
$hasRequirements=!empty($card['requirements'])&&is_array($card['requirements']);
$cardAsset=$card['image_asset']??\WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::deploymentDefault()->asset((int)($card['group']??$card['rule']['group']??-1),(int)($card['index']??$card['rule']['index']??-1));
$isItem=empty($card['rule'])&&!in_array($cardQuality,['currency','source'],true)&&(isset($card['durability'])||isset($card['serial_hex'])||isset($card['group'])||!empty($card['options'])||!empty($card['exc_options'])||$hasRequirements);
?>
<details class="workshop-item-card workshop-quality-<?php echo $cardQuality.$cardClass; ?>" data-workshop-card>
    <summary class="workshop-item-summary" aria-controls="<?php echo $esc($cardId); ?>-details" aria-label="<?php echo $esc('Inspect '.$cardName); ?>">
        <span class="workshop-item-art">
            <?php if(!empty($card['image'])): ?><img class="workshop-item-image" src="<?php echo $esc($card['image']); ?>" alt="" loading="lazy" width="64" height="78"<?php echo \WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver::attributes($cardAsset); ?>><?php else: ?><span class="workshop-item-glyph" aria-hidden="true"><?php echo $cardQuality==='currency'?'&#9672;':($cardQuality==='source'?'&#10023;':'&#9874;'); ?></span><?php endif; ?>
            <?php if($cardQuantity!==null&&(int)$cardQuantity>1): ?><b class="workshop-item-quantity">&times;<?php echo (int)$cardQuantity; ?></b><?php endif; ?>
            <span class="workshop-inspect-mark" aria-hidden="true">+</span>
        </span>
        <span class="workshop-item-caption"><strong><?php echo $esc($cardName); ?></strong><?php if(!empty($card['subtitle'])): ?><small><?php echo $esc($card['subtitle']); ?></small><?php endif; ?></span>
    </summary>
    <div id="<?php echo $esc($cardId); ?>-details" class="workshop-item-tooltip" role="region" aria-label="<?php echo $esc($cardName.' details'); ?>">
        <div class="mu-tt-title <?php echo $cardQuality; ?>"><?php echo $esc($cardName); ?></div>
        <?php if(!empty($card['subtitle'])): ?><p class="workshop-tooltip-subtitle"><?php echo $esc($card['subtitle']); ?></p><?php endif; ?>
        <?php /*
            A card that has no item stats of its own carries its whole story in
            the configured outcome the presenter prepared: which source it
            inherits from, what the mix sets, increments and adds, which donors
            it fuses with and how each field merges. That is the disclosure a
            player needs before committing a mix, and nothing else on the page
            says it. Cards that do have item stats render those fields below
            instead, so the same detail is never printed twice.
        */ ?>
        <?php if(!$isItem&&!empty($card['tooltip'])&&is_array($card['tooltip'])): ?>
            <div class="workshop-tt-config">
                <?php foreach($card['tooltip'] as $tip): if(!is_array($tip)||!isset($tip['value']))continue; ?>
                    <div class="workshop-tt-line is-<?php echo $esc((string)($tip['tone']??'normal')); ?>">
                        <?php if(($tip['label']??'')!==''): ?><b><?php echo $esc((string)$tip['label']); ?></b><?php endif; ?>
                        <span><?php echo $esc((string)$tip['value']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if(!empty($card['durability'])&&empty($card['rule'])): ?>
            <div class="mu-tt-durability">Durability: [<?php echo (int)$card['durability']; ?> / 255]</div>
        <?php endif; ?>
        <?php if(!empty($card['options'])): ?>
            <?php foreach($card['options'] as $opt): ?>
                <div class="mu-tt-option"><?php echo $esc($opt); ?></div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php if(!empty($card['exc_options'])): ?>
            <?php foreach($card['exc_options'] as $exc): ?>
                <div class="mu-tt-excellent"><?php echo $esc($exc); ?></div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php if(!empty($card['option380_data'])): ?>
            <?php foreach($card['option380_data'] as $opt380): ?>
                <div class="mu-tt-380"><?php echo $esc($opt380); ?></div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php if(!empty($card['harmony_data']['text'])): ?>
            <div class="mu-tt-harmony">[Jewel of Harmony] <?php echo $esc($card['harmony_data']['text']); ?></div>
        <?php endif; ?>
        <?php if(!empty($card['socket_data'])): ?>
            <div class="mu-tt-sockets">
                <?php foreach($card['socket_data'] as $sock): ?>
                    <div class="mu-tt-socket" style="color:<?php echo $esc($sock['color']??'#94a3b8'); ?>;">
                        <span class="mu-socket-icon"><?php echo $sock['icon']; ?></span>
                        <span class="mu-socket-text"><?php echo $esc($sock['text']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if($hasRequirements): ?>
            <div class="mu-tt-requirements" style="margin-top:6px;border-top:1px dashed rgba(56,189,248,.3);padding-top:4px;">
                <?php foreach($card['requirements'] as $req): ?>
                    <div class="mu-tt-requirement <?php echo ($req['type']==='bonus'?'is-bonus':($req['type']==='failure'?'is-failure':'')); ?>"><?php echo $esc($req['text']); ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if(!empty($card['serial_hex'])&&$card['serial_hex']!=='N/A'): ?>
            <div class="mu-tt-serial">Serial: <?php echo $esc($card['serial_hex']); ?></div>
        <?php endif; ?>
        <?php if(isset($card['chance'])): ?>
            <div class="workshop-stat-muted" style="margin-top:6px;border-top:1px dashed rgba(148,163,184,.25);padding-top:4px;">Chance: <?php echo $esc(number_format((float)$card['chance'],2)); ?>%</div>
        <?php endif; ?>
        <?php if(!empty($cardOptions['note'])): ?><p class="workshop-tooltip-note"><?php echo $esc($cardOptions['note']); ?></p><?php endif; ?>
    </div>
</details>
