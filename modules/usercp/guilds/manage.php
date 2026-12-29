<?php
if(!defined('__PATH_CLASSES__')) exit;
$advancedRanks=\WebEngine\Backend\Game\Features::supports('guild_ranks');
$moduleTabs('manage',array('settings'=>'Configuración','recruitment'=>'Solicitudes e invitaciones','ranks'=>'Miembros y rangos','activity'=>'Actividad reciente de la web'));
echo '<div data-module-panel="settings" id="wg-module-settings">';
echo ('<h3>'.GuildsLanguage::html('Administrar').' '.'').$ge($home['guild']['G_Name']).('</h3><section class="wg-card"><h4>'.GuildsLanguage::html('Reclutamiento y avisos').'</h4>');
        $form('settings',$gid); echo ('<label>'.GuildsLanguage::html('Admisión').'<select name="admission">');
        foreach($modes as $mode=>$label) echo '<option value="'.$ge($mode).'"'.($home['settings']['Admission']===$mode?' selected':'').'>'.$ge($label).'</option>';
        echo ('</select></label><label>'.GuildsLanguage::html('Presentación pública').'<textarea name="description" maxlength="500" rows="3">').$ge($home['settings']['Description']).('</textarea></label><label>'.GuildsLanguage::html('Aviso privado de la web').'<textarea name="bulletin" maxlength="1000" rows="4">').$ge($home['settings']['Bulletin']).('</textarea></label><p class="wg-muted">'.GuildsLanguage::html('Al elegir sólo invitación se cancelan las solicitudes de ingreso pendientes. Este ajuste controla los ingresos desde la web.').'</p><button>'.GuildsLanguage::html('Guardar configuración').'</button></form></section>');
        echo '</div><div data-module-panel="recruitment" id="wg-module-recruitment">';
        if($recruitmentEnabled) {
            echo ('<section class="wg-card"><h4>'.GuildsLanguage::html('Invitar personaje').'</h4>'); $form('invite',$gid); echo ('<label>'.GuildsLanguage::html('Nombre del personaje').'<input name="target" maxlength="10" required></label><label>'.GuildsLanguage::html('Mensaje').'<input name="note" maxlength="300"></label><button>'.GuildsLanguage::html('Enviar invitación').'</button></form></section>');
        }
        echo ('<section class="wg-card"><h4>'.GuildsLanguage::html('Solicitudes e invitaciones').'</h4>');
        if(!$home['requests']) echo ('<p>'.GuildsLanguage::html('No hay pendientes.').'</p>');
        foreach($home['requests'] as $r) {
            echo '<div class="wg-request"><strong>'.$ge($r['CharacterName']).'</strong> · '.($r['Kind']==='invite'?(GuildsLanguage::text('Invitación enviada')):(GuildsLanguage::text('Solicitud recibida'))).'<p>'.$ge($r['Note']).('</p><small>'.GuildsLanguage::html('Vence:').' '.'').$ge($r['ExpiresAt']).' UTC</small><div class="wg-actions">';
            foreach(($r['Kind']==='request'?array('accept'=>(GuildsLanguage::text('Aceptar')),'reject'=>(GuildsLanguage::text('Rechazar'))):array('cancel'=>(GuildsLanguage::text('Retirar invitación')))) as $action=>$label) { if($action==='accept' && !$recruitmentEnabled) continue; $form($action,$gid,array('id'=>$r['Id'])); echo '<button>'.$ge($label).'</button></form>'; }
            echo '</div></div>';
        }
        echo ('</section></div><div data-module-panel="ranks" id="wg-module-ranks"><section class="wg-card"><h4>'.GuildsLanguage::html('Miembros y rangos').'</h4><p class="wg-muted">');
        if($advancedRanks)echo GuildsLanguage::html('Los cambios requieren que las cuentas de toda la guild estén desconectadas. Máximo un Assistant Master y').' '.(int)$guilds->config('max_battle_masters').' '.GuildsLanguage::html('Battle Masters.');
        else echo GuildsLanguage::html('Para modificar la guild, las cuentas de todos sus miembros y del personaje afectado deben estar desconectadas del juego.');
        echo '</p>';
        foreach($home['members'] as $m) {
            echo '<div class="wg-request"><strong>'.$ge($m['Name']).'</strong> · '.$ge(Guilds::role($m['G_Status']));
            if(strcasecmp($m['Name'],$home['guild']['G_Master'])!==0) {
                echo '<div class="wg-actions">'; $form('rank',$gid,array('target'=>$m['Name'])); echo ('<label>'.GuildsLanguage::html('Rango').'<select name="rank">');
                foreach(($advancedRanks?array(0,32,64):array(0)) as $rank) echo '<option value="'.$rank.'"'.((int)$m['G_Status']===$rank?' selected':'').'>'.$ge(Guilds::role($rank)).'</option>';
                echo ('</select></label><button>'.GuildsLanguage::html('Guardar rango').'</button></form><details><summary>'.GuildsLanguage::html('Expulsar').'</summary><p>'.GuildsLanguage::html('Se quitará a').' '.'').$ge($m['Name']).(''.' '.GuildsLanguage::html('de la guild.').'</p>'); $form('kick',$gid,array('target'=>$m['Name'])); echo ('<button class="wg-danger">'.GuildsLanguage::html('Confirmar expulsión').'</button></form></details></div>');
            }
            echo '</div>';
        }
        echo ('</section></div><div data-module-panel="activity" id="wg-module-activity"><section class="wg-card"><h4>'.GuildsLanguage::html('Actividad reciente de la web').'</h4><div class="wg-table"><table><thead><tr><th>'.GuildsLanguage::html('Fecha UTC').'</th><th>'.GuildsLanguage::html('Actor').'</th><th>'.GuildsLanguage::html('Acción').'</th><th>'.GuildsLanguage::html('Personaje').'</th></tr></thead><tbody>');
        foreach($home['audit'] as $a) echo '<tr><td>'.$ge($a['CreatedAt']).'</td><td>'.$ge($a['Actor']).'</td><td>'.$ge($actionLabels[$a['Action']] ?? $a['Action']).'</td><td>'.$ge($a['Target']).'</td></tr>';
        echo '</tbody></table></div></section>';

echo '</div>';
