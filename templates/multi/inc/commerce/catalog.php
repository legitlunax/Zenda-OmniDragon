<?php if(!defined('access'))exit;
$firstProduct=true;
foreach($catalogGroups as $type=>$products):
if(!$products)continue;
?>
<section class="commerce-category" aria-labelledby="commerce-<?php echo $type; ?>-heading">
    <div class="commerce-section-heading"><div><span class="commerce-eyebrow"><?php echo $type==='vip'?'01 / VIP':'02 / COINS'; ?></span><h2 id="commerce-<?php echo $type; ?>-heading"><?php echo $e($t($type)); ?></h2><p><?php echo $e($t($type==='vip'?'vipHint':'coinHint')); ?></p></div><i class="fa-solid <?php echo $type==='vip'?'fa-crown':'fa-coins'; ?>" aria-hidden="true"></i></div>
    <div class="commerce-product-grid">
    <?php foreach($products as $product):
        $code=(string)$product['code'];$isVip=$type==='vip';$locked=!empty($product['locked']);
        $level=$isVip?(int)$product['level']:0;
        $vipDetails=$isVip?\WebEngine\Backend\Commerce\VipPerks::presentation($product):null;
        $description=$isVip?$vipDetails['description']:(string)($product['description']??'');
        $name=$isVip?(string)$product['name']:preg_replace('/\s*x[\d,.]+$/i','',$displayProductName($product['name'],$product['credit_type']??null));
        $baseDays=max(1,(int)($shopMode==='store'?($product['days']??30):($product['base_days']??30)));
        $basePrice=(float)($shopMode==='store'?($product['price']??0):($isVip?($product['base_cost']??0):($product['cost']??0)));
        $nominal=$isVip?$basePrice*$defaultDays/$baseDays:$basePrice;
        $discount=$shopMode==='store'?($isVip?$commerceVipDiscount($defaultDays):$commerceCoinsDiscount(1)):0;
        $price=$shopMode==='store'?round($nominal*(1-$discount/100),2):(int)ceil($nominal);
        $checked=$firstProduct&&!$locked;if($checked)$firstProduct=false;
        $id='commerce-product-'.bin2hex($code);
    ?>
    <article class="commerce-product commerce-tier-<?php echo $level; ?><?php echo $locked?' commerce-product-locked':''; ?>" data-commerce-product>
        <input class="commerce-product-radio" type="radio" name="product" id="<?php echo $e($id); ?>" value="<?php echo $e($code); ?>" data-type="<?php echo $type; ?>" data-name="<?php echo $e($name); ?>" data-base="<?php echo $e($basePrice); ?>" data-days="<?php echo $baseDays; ?>" data-amount="<?php echo (int)($product['amount']??0); ?>" <?php echo $checked?'checked ':'';echo $locked?'disabled':'required'; ?>>
        <div class="commerce-product-inner">
            <label class="commerce-product-heading" for="<?php echo $e($id); ?>"><span class="commerce-crest"><i class="fa-solid <?php echo $locked?'fa-lock':($isVip?($level===3?'fa-crown':'fa-shield-halved'):($coinIcons[$product['credit_type']??'']??'fa-coins')); ?>" aria-hidden="true"></i></span><span><small><?php echo $isVip?'VIP / '.str_pad((string)$level,2,'0',STR_PAD_LEFT):$e($product['currency_title']??$t('coins')); ?></small><strong><?php echo $e($name); ?></strong></span><i class="fa-solid fa-circle-check commerce-selection-check" aria-hidden="true"></i></label>
            <?php if(trim($description)!==''): ?><p class="commerce-product-description"><?php echo nl2br($e($displayProductName($description))); ?></p><?php endif; ?>
            <?php if($isVip&&$vipDetails['perks']): ?>
            <div class="commerce-perks-block"><span class="commerce-perks-heading"><?php echo $e($t('perks')); ?></span><ul class="commerce-perks" aria-label="<?php echo $e($t('perks')); ?>">
                <?php foreach($vipDetails['perks'] as $perk): ?><li class="commerce-perk"><i class="fa-solid fa-check" aria-hidden="true"></i><span class="commerce-perk-text"><?php echo $e($displayProductName($perk)); ?></span></li><?php endforeach; ?>
            </ul></div>
            <?php endif; ?>
            <?php if($locked): ?><p class="commerce-lock-note"><i class="fa-solid fa-lock" aria-hidden="true"></i> <?php echo $e($t('locked')); ?></p><?php else: ?>
            <label class="commerce-field" for="<?php echo $e($id.'-variant'); ?>"><span><?php echo $e($t($isVip?'duration':'quantity')); ?></span><select id="<?php echo $e($id.'-variant'); ?>" data-commerce-variant disabled>
                <?php if($isVip):foreach($durationsList as $days): ?><option value="<?php echo (int)$days; ?>" <?php echo (int)$days===$defaultDays?'selected':''; ?>><?php echo (int)$days.' '.$e($t('days')); ?></option><?php endforeach;else:for($mult=1;$mult<=$maxMult;$mult++): ?><option value="<?php echo $mult; ?>">×<?php echo $mult; ?> · <?php echo number_format((int)$product['amount']*$mult); ?></option><?php endfor;endif; ?>
            </select></label>
            <?php endif; ?>
            <div class="commerce-product-receive"><span><?php echo $e($t('receive')); ?></span><strong data-commerce-receive><?php echo $isVip?$defaultDays.' '.$e($t('days')):number_format((int)$product['amount']).' '.$e($name); ?></strong></div>
            <div class="commerce-product-footer"><div><small><?php echo $e($t($shopMode==='store'?'total':'cost')); ?></small><strong data-commerce-price><?php echo $shopMode==='store'?$e(($shopSymbol??'').$commercePrice($price,$shopCurrency??'')):number_format($price).' <span>'.$e($pointsName).'</span>'; ?></strong><del data-commerce-old <?php echo $discount>0?'':'hidden'; ?>><?php echo $shopMode==='store'?$e(($shopSymbol??'').$commercePrice($nominal,$shopCurrency??'')):''; ?></del></div><span class="commerce-discount" data-commerce-discount <?php echo $discount>0?'':'hidden'; ?>>−<?php echo $discount; ?>%</span></div>
            <?php if(!$locked): ?><label class="commerce-select-product" for="<?php echo $e($id); ?>"><span><?php echo $e($t('select')); ?></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></label><?php endif; ?>
        </div>
    </article>
    <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
