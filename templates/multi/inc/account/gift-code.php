<?php
if(!defined('access'))exit;
$giftText=\WebEngine\Backend\Localization\Catalog::runtime()->group('gift');


$giftSelectionText=\WebEngine\Backend\Localization\Catalog::runtime()->group('gift-selection');

$giftRetryCode=$_SESSION['gift_retry_code']??'';
unset($_SESSION['gift_retry_code']);
?>
<section id="gift-code" class="ma-panel gift-code-panel">
 <header class="ma-panel-heading"><span class="ma-heading-icon"><i class="fa-solid fa-gift" aria-hidden="true"></i></span><div><h2><?php echo $ae($giftText['title']); ?></h2><p><?php echo $ae($giftText['hint']); ?></p></div><?php if(($giftReturnTo??'myaccount')==='myaccount'): ?><a class="gift-history-link" href="<?php echo $ae(__BASE_URL__.'usercp/giftcode/'); ?>"><?php echo $ae($giftText['historyLink']); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?></header>
 <?php if(isset($_SESSION['gift_flash'])): list($giftType,$giftMessage)=$_SESSION['gift_flash'];unset($_SESSION['gift_flash']);message($giftType,$ae($giftRetryCode!==''?$giftSelectionText['required']:$giftMessage));endif; ?>
 <?php if(!empty($giftUnavailable)): ?>
 <p class="gift-code-note"><?php echo $ae($giftUnavailableText??'Gift code redemption is unavailable.'); ?></p>
 <?php else: ?>
 <form class="gift-code-form" method="post" action="<?php echo $ae(__BASE_URL__.'usercp/giftcode/'); ?>">
  <?php echo csrf_field(); ?>
  <input type="hidden" name="request_id" value="<?php echo $ae($_SESSION['gift_request_id']); ?>">
  <input type="hidden" name="return_to" value="<?php echo $ae($giftReturnTo??'myaccount'); ?>">
  <label class="gift-code-entry"><span><i class="fa-solid fa-ticket" aria-hidden="true"></i> <?php echo $ae($giftText['code']); ?></span><input class="form-control" name="gift_code" minlength="8" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9-]{7,63}" autocomplete="off" required spellcheck="false" placeholder="XXXX-XXXX-XXXX-XXXX" value="<?php echo $ae($giftRetryCode); ?>"<?php if($giftRetryCode!=='')echo ' readonly'; ?>></label>
  <label class="gift-character-entry"><span><i class="fa-solid fa-user" aria-hidden="true"></i> <?php echo $ae($giftText['character']); ?></span><select class="form-control" name="character" aria-describedby="gift-character-help"<?php if($giftRetryCode!=='')echo ' required autofocus'; ?>><option value=""><?php echo $ae($giftRetryCode!==''?$giftSelectionText['select']:$giftText['account']); ?></option><?php foreach($giftCharacters as $giftCharacter): ?><option value="<?php echo $ae($giftCharacter['Name']); ?>"><?php echo $ae($giftCharacter['Name']); ?></option><?php endforeach; ?></select></label>
  <button class="btn btn-primary" type="submit"><?php echo $ae($giftText['redeem']); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>
  <p class="gift-code-note" id="gift-character-help"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?php echo $ae($giftRetryCode!==''?$giftSelectionText['required']:$giftText['optional']); ?><?php if($giftRetryCode!==''): ?> <a href="<?php echo $ae(__BASE_URL__.'usercp/'.(($giftReturnTo??'myaccount')==='myaccount'?'myaccount':'giftcode').'/#gift-code'); ?>"><?php echo $ae($giftSelectionText['change']); ?></a><?php endif; ?></p>
 </form>
 <?php endif; ?>
</section>
