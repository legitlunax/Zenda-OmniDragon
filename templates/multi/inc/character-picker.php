<?php
/** Shared, server-rendered account character picker. GET forms work without JS. */
if(!defined('access'))exit;
$pickerEscape=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
?>
<div class="cp-picker"><div class="cp-section-heading"><span><?php echo $pickerEscape($pickerLabel); ?></span><small><?php echo count($pickerCharacters); ?></small></div><div class="cp-character-grid">
<?php foreach($pickerCharacters as $pickerCharacter):
    $pickerActive=$pickerSelected===$pickerCharacter['Name'];
    $pickerAvatar=getPlayerClassAvatar($pickerCharacter['Class'],false);
    $pickerClass=\WebEngine\Backend\Game\CharacterClasses::name((int)$pickerCharacter['Class'],is_array(custom('character_class'))?custom('character_class'):[]);
?>
<form method="get" action="<?php echo $pickerEscape($pickerAction); ?>" <?php echo $pickerContext==='guild'?'data-guild-character-picker':'data-character-picker'; ?>>
    <?php foreach($pickerQuery as $pickerKey=>$pickerValue): ?><input type="hidden" name="<?php echo $pickerEscape($pickerKey); ?>" value="<?php echo $pickerEscape($pickerValue); ?>"><?php endforeach; ?>
    <input type="hidden" name="<?php echo $pickerContext==='guild'?'character':'char'; ?>" value="<?php echo $pickerEscape($pickerCharacter['Name']); ?>">
    <button type="submit" class="cp-character<?php echo $pickerActive?' active':''; ?>" aria-pressed="<?php echo $pickerActive?'true':'false'; ?>" <?php echo $pickerActive&&$pickerContext==='guild'?'id="wg-character-active"':''; ?>>
        <img src="<?php echo $pickerEscape($pickerAvatar); ?>" alt=""><span><strong><?php echo $pickerEscape($pickerCharacter['Name']); ?></strong><small><?php echo $pickerEscape($pickerClass); ?></small><em>Lv. <?php echo number_format((int)$pickerCharacter['cLevel']); ?> · <?php echo $pickerContext==='guild'?$pickerEscape($pickerCharacter['G_Name']?:$pickerNoGuild):'RR '.number_format((int)$pickerCharacter['ResetCount']); ?></em></span><i class="fa-solid <?php echo $pickerActive?'fa-circle-check':'fa-chevron-right'; ?>" aria-hidden="true"></i>
    </button>
</form>
<?php endforeach; ?>
</div></div>
