<?php
if(!defined('access'))exit;
if(!is_array($profileDiscord??null)||!is_string($profileDiscord['discord_username']??null)||$profileDiscord['discord_username']==='')return;
$publicDiscordName=$profileDiscord['discord_username'];
$publicDiscordUrl=(string)($profileDiscord['profile_url']??'');
$publicDiscordSafe=preg_match('/^https:\/\/discord\.com\/users\/[0-9]{17,20}$/D',$publicDiscordUrl)===1;
$publicDiscordEscape=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
?>
<div class="pp-discord-identity"><i class="fa-brands fa-discord" aria-hidden="true"></i><span><small>Discord</small><?php if($publicDiscordSafe): ?><a href="<?php echo $publicDiscordEscape($publicDiscordUrl); ?>" target="_blank" rel="noopener noreferrer">@<?php echo $publicDiscordEscape($publicDiscordName); ?><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a><?php else: ?><strong>@<?php echo $publicDiscordEscape($publicDiscordName); ?></strong><?php endif; ?></span></div>
