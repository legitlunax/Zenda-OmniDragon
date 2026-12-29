<?php
if(!defined('__PATH_CLASSES__')) exit;
$messages=array_slice($home['chat'],0,30);
$older=count($home['chat'])>30;
$oldest=$messages ? end($messages)['Id'] : 0;
echo '<section class="wg-chat-window" data-chat-key="'.$ge($gid.':'.$character).'" data-chat-url="'.$ge($url('chat')).'" data-history="'.($scalar($_GET,'before')!==''?'true':'false').'">';
echo '<header class="wg-chat-titlebar"><div><i class="fa-solid fa-comments" aria-hidden="true"></i><h3>'.GuildsLanguage::html('Chat de').' '.$ge($home['guild']['G_Name']).'</h3><span class="wg-badge">'.count($home['members']).' '.GuildsLanguage::html('Miembros').'</span></div><div class="wg-window-controls" hidden><button type="button" data-chat-control="minimize" aria-expanded="true" aria-controls="wg-chat-body" aria-label="'.GuildsLanguage::html('Minimizar').'" title="'.GuildsLanguage::html('Minimizar').'">&#8722;</button><button type="button" data-chat-control="maximize" aria-pressed="false" aria-label="'.GuildsLanguage::html('Maximizar').'" title="'.GuildsLanguage::html('Maximizar').'">&#9633;</button><a href="'.$ge($url('home')).'" aria-label="'.GuildsLanguage::html('Cerrar chat').'" title="'.GuildsLanguage::html('Cerrar chat').'">&#215;</a></div></header>';
echo '<div id="wg-chat-body"><div class="wg-chat-toolbar"><span class="wg-muted">'.GuildsLanguage::html('Chat privado de miembros. Fechas en UTC.').'</span><a href="'.$ge($url('chat')).'">'.GuildsLanguage::html('Actualizar mensajes').'</a></div><div id="wg-chat-history">';
if($older) echo '<a class="wg-chat-older" href="'.$ge($url('chat',array('before'=>$oldest))).'">'.GuildsLanguage::html('Mensajes anteriores →').'</a>';
echo '</div><div class="wg-chat" id="wg-chat-log" role="log" aria-live="polite" aria-relevant="additions" tabindex="0" aria-label="'.GuildsLanguage::html('Chat privado').'">';
if(!$messages) echo '<div class="wg-empty">'.GuildsLanguage::html('No hay mensajes en esta página. ¡Iniciá la conversación!').'</div>';
foreach(array_reverse($messages) as $msg) {
    $own=strcasecmp($msg['AccountId'],$_SESSION['username'])===0 && strcasecmp($msg['CharacterName'],$character)===0;
    echo '<article class="wg-message'.($own?' wg-message-own':'').'" data-message-id="'.(int)$msg['Id'].'"><header><strong>'.$ge($msg['CharacterName']).'</strong><time>'.$ge($msg['CreatedAt']).' UTC</time></header><p>'.nl2br($ge($msg['Body'])).'</p>';
    if($home['master'] || $own) { $form('delete_chat',$gid,array('id'=>$msg['Id'])); echo '<button class="wg-small wg-secondary">'.GuildsLanguage::html('Eliminar mensaje').'</button></form>'; }
    echo '</article>';
}
echo '</div><div class="wg-chat-compose">';
$form('chat',$gid);
echo '<label for="wg-message">'.GuildsLanguage::html('Mensaje').'</label><div class="wg-compose-row"><textarea id="wg-message" name="body" maxlength="500" rows="2" required placeholder="'.GuildsLanguage::html('Escribí para tu guild…').'">'.$ge($scalar($_POST,'body')).'</textarea><button type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> '.GuildsLanguage::html('Enviar mensaje').'</button></div><p class="wg-muted" data-chat-hint hidden>'.GuildsLanguage::html('Enter para enviar · Shift+Enter para una nueva línea').'</p></form><p class="wg-chat-status wg-muted" role="status" data-live="'.GuildsLanguage::html('Actualización automática').'" data-paused="'.GuildsLanguage::html('Sin conexión. Reintentando…').'" data-new="'.GuildsLanguage::html('Mensajes nuevos').'" hidden></p><button type="button" class="wg-chat-jump" hidden>'.GuildsLanguage::html('Mensajes nuevos').'</button></div></div></section>';
