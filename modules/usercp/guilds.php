<?php
if(!isLoggedIn()) { \WebEngine\Backend\PublicSite\VisitorMode::render('guilds'); return; }
require_once __PATH_CLASSES__.'class.guilds.php';

$ge = function($s) { return htmlspecialchars((string)$s,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); };
$scalar = function($array,$key,$default='') { return isset($array[$key]) && is_scalar($array[$key]) ? (string)$array[$key] : $default; };
$base = __BASE_URL__ . (strpos($_SERVER['REQUEST_URI'] ?? '', 'usercp/guilds') !== false ? 'usercp/guilds/' : 'guilds/');
$tab = $scalar($_GET,'tab','home');
if(!in_array($tab,array('home','directory','inbox','chat','manage','create','castlesiege'),true)) $tab = 'home';
$siegeSettings = function_exists('loadConfig') ? loadConfig('castlesiege') : backend()->config()->json('castlesiege',array());
$siegeModuleEnabled = is_array($siegeSettings) && in_array($siegeSettings['active'] ?? false,array(true,1,'1'),true);
$siegeModuleEnabled = $siegeModuleEnabled && \WebEngine\Backend\Game\Features::supports('castle_siege');
if(function_exists('backend')) $siegeModuleEnabled = $siegeModuleEnabled && backend()->legacyEnabled('castlesiege');
$character = $scalar($_POST,'character',$scalar($_GET,'character'));
$modes = array('open'=>(GuildsLanguage::text('Ingreso libre')),'approval'=>(GuildsLanguage::text('Con aprobación')),'invite'=>(GuildsLanguage::text('Sólo invitación')));
$actionLabels = array('join'=>(GuildsLanguage::text('Ingresó')),'accept'=>(GuildsLanguage::text('Aceptó ingreso')),'reject'=>(GuildsLanguage::text('Rechazó')),'cancel'=>(GuildsLanguage::text('Canceló')),'request'=>(GuildsLanguage::text('Solicitó ingreso')),'invite'=>(GuildsLanguage::text('Invitó')),'settings'=>(GuildsLanguage::text('Actualizó configuración')),'leave'=>(GuildsLanguage::text('Abandonó')),'kick'=>(GuildsLanguage::text('Expulsó')),'rank'=>(GuildsLanguage::text('Cambió rango')),'delete_chat'=>(GuildsLanguage::text('Moderó el chat')));
$actionLabels['create'] = (GuildsLanguage::text('Creó la guild'));
$url = function($next, $extra=array()) use ($base,&$character) { return $base.'?'.http_build_query(array_merge(array('tab'=>$next,'character'=>$character),$extra)); };
$form = function($action,$guild,$extra=array()) use ($ge,&$character,$url,$tab) {
    echo '<form method="post" action="'.$ge($url($tab)).'">'.csrf_field();
    foreach(array_merge(array('action'=>$action,'guild'=>$guild,'character'=>$character),$extra) as $key=>$value) echo '<input type="hidden" name="'.$ge($key).'" value="'.$ge($value).'">';
};
$mark = function($hex) use ($ge) {
    $colors = array('transparent','#000','#808080','#fff','#fe0000','#ff8000','#ffff00','#80ff00','#00ff00','#00ff80','#00ffff','#0080ff','#0000ff','#8000ff','#ff00ff','#ff0080');
    echo ('<span class="wg-mark" role="img" aria-label="'.GuildsLanguage::html('Emblema de la guild').'">');
    $hex = preg_match('/^[a-f0-9]{64}$/i',(string)$hex) ? $hex : str_repeat('0',64);
    foreach(str_split($hex) as $pixel) echo '<i class="mu-usercp-guilds-style-001" data-css-background="'.$ge($colors[hexdec($pixel)]).'"></i>';
    echo '</span>';
};
$moduleTabs = function($group,$items) use ($ge) {
    echo '<div class="wg-module-tabs" data-module-tabs="'.$ge($group).'" hidden role="tablist" aria-label="'.GuildsLanguage::html('Secciones de guilds').'">';
    foreach($items as $key=>$label) echo '<button type="button" role="tab" id="wg-tab-'.$ge($key).'" aria-controls="wg-module-'.$ge($key).'" data-module-tab="'.$ge($key).'">'.GuildsLanguage::html($label).'</button>';
    echo '</div>';
};
$wgLang = isset($_SESSION['language_display']) ? strtolower((string)$_SESSION['language_display']) : 'en';

$wgHero=\WebEngine\Backend\Localization\Catalog::runtime()->group('guild-hero');
echo '<section class="wg-hero"><div><span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> '.$ge($wgHero['eyebrow']).'</span><h1>'.$ge($wgHero['title']).'</h1><p>'.$ge($wgHero['text']).'</p></div></section>';
echo '<div class="wg" id="wg-panel" data-base="'.$ge($base).'" data-loading="'.GuildsLanguage::html('Cargando…').'" data-error="'.GuildsLanguage::html('No se pudo actualizar. Revisá tu conexión e intentá nuevamente.').'" data-uncertain="'.GuildsLanguage::html('No se pudo confirmar el resultado. Actualizá antes de repetir la acción.').'">';
try {
    $guilds = backend()->services()->get('legacy.guilds');
    $recruitmentEnabled = (bool)$guilds->config('recruitment_enabled');
    $characters = $guilds->characters($_SESSION['username']);
    if(!$characters && $tab !== 'castlesiege') throw new DomainException((GuildsLanguage::text('Creá un personaje dentro del juego para utilizar las guilds.')));
    if($characters && $character === '') {
        $remembered = is_string($_SESSION['character_selected'] ?? null) ? $_SESSION['character_selected'] : '';
        foreach($characters as $c) if($c['Name'] === $remembered) { $character = $remembered; break; }
        if($character === '') $character = $characters[0]['Name'];
    }
    $selected = null;
    foreach($characters as $c) if(strcasecmp($c['Name'],$character) === 0) { $selected=$c; $character=$c['Name']; break; }
    if(!$selected && ($characters || $tab !== 'castlesiege')) throw new DomainException((GuildsLanguage::text('Elegí un personaje de tu cuenta.')));
    if($selected) $_SESSION['character_selected'] = $character;
    else $character = '';
    if($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if(!is_string($_POST['csrf_token'] ?? null) || !is_string($_SESSION['csrf_token'] ?? null) || !csrf_validate()) throw new DomainException((GuildsLanguage::text('La sesión del formulario venció. Actualizá la página e intentá otra vez.')));
            $input = array();
            foreach(array('guild','id','target','rank','note','body','admission','description','bulletin','guild_name','emblem') as $key) $input[$key] = $scalar($_POST,$key);
            $guildAction = $scalar($_POST,'action');
            if(in_array($guildAction,array('siege_claim','siege_register'),true)) {
                if(!$siegeModuleEnabled) throw new DomainException(\WebEngine\Backend\CastleSiege\Copy::text('The Castle Siege module is disabled.'));
                $tab = 'castlesiege';
                $siegeService = backend()->services()->get('castle.siege');
                if($guildAction === 'siege_claim') {
                    $awardId = $scalar($_POST,'award_id');
                    if(!ctype_digit($awardId) || (int)$awardId < 1 || (float)$awardId > 2147483647) throw new DomainException('Invalid Castle Siege award.');
                    $siegeService->claim((int)$_SESSION['userid'],(string)$_SESSION['username'],(int)$awardId,$character === '' ? null : $character);
                    $_SESSION['guild_flash'] = \WebEngine\Backend\CastleSiege\Copy::text('Castle Siege reward claimed.');
                } else {
                    $siegeService->requestRegistration((int)$_SESSION['userid'],(string)$_SESSION['username'],$character);
                    $_SESSION['guild_flash'] = \WebEngine\Backend\CastleSiege\Copy::text('Website request sent.');
                }
                header('Location: '.$url('castlesiege'),true,303);
                exit;
            }
            $guilds->act($_SESSION['username'],$character,$guildAction,$input);
            $nativeAction = in_array($scalar($_POST,'action'),array('create','join','accept','leave','kick','rank'),true);
            $_SESSION['guild_flash'] = ($nativeAction && $guilds->config('dataserver_restart_required'))
                ? (GuildsLanguage::text('El cambio quedó guardado en la base nativa. Será visible dentro del juego después de reiniciar DataServer.'))
                : (GuildsLanguage::text('La acción se completó correctamente.'));
            header('Location: '.$url($scalar($_POST,'action') === 'create' ? 'home' : $tab),true,303);
            exit;
        } catch(DomainException $e) { echo '<div class="wg-alert" role="alert">'.$ge($e->getMessage()).'</div>'; }
        catch(Exception $e) {
            if(in_array($scalar($_POST,'action'),array('siege_claim','siege_register'),true)) {
                $reference = \WebEngine\Backend\Support\ErrorHandler::report($e,'castle.siege','guild-command','CASTLE_SIEGE_COMMAND_FAILED');
                echo '<div class="wg-alert" role="alert">'.\WebEngine\Backend\CastleSiege\Copy::html('Castle Siege could not complete this action.').' '.\WebEngine\Backend\CastleSiege\Copy::html('Reference').': '.$ge($reference).'</div>';
            } else { error_log('Guilds command: '.$e->getMessage()); echo ('<div class="wg-alert" role="alert">'.GuildsLanguage::html('No se pudo completar la acción. No se guardaron cambios. Intentá nuevamente.').'</div>'); }
        }
    }
    if(isset($_SESSION['guild_flash'])) { echo '<div class="wg-success" role="status">'.$ge($_SESSION['guild_flash']).'</div>'; unset($_SESSION['guild_flash']); }
    $home = $selected ? $guilds->home($_SESSION['username'],$character,max(0,(int)$scalar($_GET,'before','0'))) : null;
    $inbox = $selected ? $guilds->inbox($_SESSION['username'],$character) : array();
    $gid = $home ? $home['guild']['Number'] : 0;
    $selectedRole = GuildsLanguage::text('Sin guild');
    if($home) {
        $selectedRole = $home['master'] ? 'Guild Master' : Guilds::role(0);
        foreach($home['members'] as $member) {
            if(strcasecmp($member['Name'],$character) === 0) { $selectedRole = Guilds::role($member['G_Status']); break; }
        }
    }
    echo ('<div class="wg-header"><div><span class="wg-eyebrow">'.GuildsLanguage::html('COMUNIDAD · MU ONLINE').'</span><h2>'.GuildsLanguage::html('Tu guild, tu equipo').'</h2><p>'.GuildsLanguage::html('Organizá tu grupo y mantenete en contacto con tus compañeros.').'</p></div>');
    echo '<div class="wg-header-identity"><i class="fa-solid fa-user" aria-hidden="true"></i><span>'.$ge($character).'</span><span class="wg-badge">'.$ge($selectedRole).'</span></div></div>';
    $pickerCharacters=$characters;$pickerSelected=$character;$pickerAction=$base;$pickerContext='guild';
    $pickerQuery=array('tab'=>in_array($tab,array('directory','inbox','castlesiege'),true)?$tab:'home');
    $pickerLabel=GuildsLanguage::text('Personaje');$pickerNoGuild=GuildsLanguage::text('Sin guild');
    if($characters) require __PATH_TEMPLATE_ROOT__.'inc/character-picker.php';
    echo ('<nav class="wg-tabs" aria-label="'.GuildsLanguage::html('Secciones de guilds').'">');
    $tabs = array('home'=>(GuildsLanguage::text('Mi guild')),'directory'=>(GuildsLanguage::text('Buscar guild')),'inbox'=>(GuildsLanguage::text('Solicitudes (')).count($inbox).')');
    if(!$home && $guilds->config('creation_enabled')) $tabs['create']=(GuildsLanguage::text('Crear guild'));
    if($home) $tabs['chat']=(GuildsLanguage::text('Chat privado'));
    if($home && $home['master']) $tabs['manage']=(GuildsLanguage::text('Administrar'));
    if($siegeModuleEnabled) $tabs['castlesiege']='Castle Siege';
    $tabIcons = array('home'=>'fa-shield-halved','directory'=>'fa-compass','inbox'=>'fa-envelope','create'=>'fa-plus','chat'=>'fa-comments','manage'=>'fa-sliders','castlesiege'=>'fa-chess-rook');
    foreach($tabs as $key=>$label) echo '<a '.($tab===$key?'aria-current="page" ':'').'href="'.$ge($url($key)).'"><i class="fa-solid '.$tabIcons[$key].'" aria-hidden="true"></i><span>'.$ge($label).'</span></a>';
    echo '</nav>';
    if(!$recruitmentEnabled) echo '<div class="wg-notice">'.GuildsLanguage::html('El ingreso y las invitaciones a guilds desde la web están desactivados.').'</div>';
    if(!$guilds->config('native_writes_enabled') && $recruitmentEnabled) echo ('<div class="wg-notice">'.GuildsLanguage::html('El ingreso y los cambios de miembros dentro del juego aún no están habilitados por el servidor. Podés enviar solicitudes, recibir invitaciones y usar el chat de tu guild.').'</div>');
    elseif($guilds->config('native_writes_enabled') && $guilds->config('dataserver_restart_required')) echo ('<div class="wg-notice">'.GuildsLanguage::html('Los cambios de guild se guardan en las tablas nativas de MU Online y aparecen dentro del juego después de reiniciar DataServer. Los personajes y miembros permanecen guardados.').'</div>');

    if($tab === 'create') {
        if($home) echo ('<div class="wg-notice">'.GuildsLanguage::html('Este personaje ya pertenece a una guild.').'</div>');
        elseif(!$guilds->config('creation_enabled')) echo ('<div class="wg-notice">'.GuildsLanguage::html('La creación de guilds está desactivada.').'</div>');
        else {
            echo ('<section class="wg-card"><span class="wg-eyebrow">'.GuildsLanguage::html('FUNDÁ TU EQUIPO').'</span><h3>'.GuildsLanguage::html('Crear tu propia guild').'</h3><p>'.GuildsLanguage::html('Serás el Guild Master. Necesitás nivel').' '.'').(int)$guilds->config('min_create_level').(''.' '.GuildsLanguage::html('y tener tu cuenta desconectada del juego.').'</p>');
            $form('create',0);
            echo ('<label>'.GuildsLanguage::html('Nombre de la guild').'<input name="guild_name" minlength="2" maxlength="8" pattern="[A-Za-z0-9]{2,8}" value="').$ge($scalar($_POST,'guild_name')).('" required placeholder="'.GuildsLanguage::html('2 a 8 letras o números').'"></label><label>'.GuildsLanguage::html('Presentación pública').'<textarea name="description" maxlength="500" rows="3">').$ge($scalar($_POST,'description')).('</textarea></label><fieldset class="wg-emblems"><legend>'.GuildsLanguage::html('Elegí tu emblema').'</legend>');
            foreach(Guilds::emblems() as $key=>$emblem) { echo '<label class="wg-emblem-choice"><input type="radio" name="emblem" value="'.$ge($key).'"'.($key===$scalar($_POST,'emblem','blue')?' checked':'').'>'; $mark($emblem[1]); echo '<span>'.$ge($emblem[0]).'</span></label>'; }
            echo ('</fieldset><label>'.GuildsLanguage::html('Forma de ingreso').'<select name="admission">');
            foreach($modes as $mode=>$label) echo '<option value="'.$ge($mode).'"'.($mode===$scalar($_POST,'admission','open')?' selected':'').'>'.$ge($label).($mode==='open'?(' '.GuildsLanguage::text('(por defecto)')):'').'</option>';
            echo ('</select></label><p class="wg-muted">'.GuildsLanguage::html('Ingreso libre: los jugadores entran sin invitación. Sólo invitación: vos elegís a quién invitar. Podés cambiarlo desde Administrar.').'</p><button type="submit">'.GuildsLanguage::html('Crear mi guild').'</button></form></section>');
        }
    } elseif($tab === 'directory') {
        $search = $scalar($_GET,'q'); $page = max(1,min(10000,(int)$scalar($_GET,'p','1')));
        $list = $guilds->directory($search,$page); $more = count($list)>12; $list=array_slice($list,0,12);
        echo '<form class="wg-search" method="get" action="'.$ge($base).'"><input type="hidden" name="tab" value="directory"><input type="hidden" name="character" value="'.$ge($character).('"><label for="wg-search">'.GuildsLanguage::html('Buscar por nombre').'</label><input id="wg-search" type="search" name="q" maxlength="30" value="').$ge($search).('"><button><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> '.GuildsLanguage::html('Buscar').'</button></form><div class="wg-grid wg-directory">');
        foreach($list as $g) {
            echo '<article class="wg-card"><div class="wg-identity">'; $mark($g['Mark']);
            echo '<div><h3><a href="'.$ge(__BASE_URL__.'profile/guild/req/'.rawurlencode($g['G_Name']).'/').'">'.$ge($g['G_Name']).'</a></h3><span class="wg-badge">'.$ge($modes[$g['Admission']]).'</span></div></div><p>'.$ge($g['Description'] ?: (GuildsLanguage::text('Esta guild todavía no agregó una presentación.'))).'</p><dl><dt>Guild Master</dt><dd>'.$ge($g['G_Master']).('</dd><dt>'.GuildsLanguage::html('Miembros').'</dt><dd>').(int)$g['Members'].' / '.(int)$guilds->config('max_members').('</dd><dt>'.GuildsLanguage::html('Puntuación').'</dt><dd>').number_format($g['G_Score']).'</dd></dl>';
            if($home) echo ('<p class="wg-muted">'.GuildsLanguage::html('Ya pertenecés a una guild con este personaje.').'</p>');
            elseif(!$recruitmentEnabled) echo '<p class="wg-muted">'.GuildsLanguage::html('El ingreso y las invitaciones a guilds desde la web están desactivados.').'</p>';
            elseif($g['Members'] >= $guilds->config('max_members')) echo ('<p class="wg-muted">'.GuildsLanguage::html('Guild completa').'</p>');
            elseif($g['Admission'] === 'invite') echo ('<p class="wg-muted">'.GuildsLanguage::html('Necesitás una invitación de').' '.'').$ge($g['G_Master']).'.</p>';
            else {
                if($g['Admission'] === 'open' && $guilds->config('native_writes_enabled')) { $form('join',$g['Number']); echo ('<button>'.GuildsLanguage::html('Entrar a la guild').'</button></form>'); }
                if($g['Admission'] === 'approval' || !$guilds->config('native_writes_enabled')) { $form('request',$g['Number']); echo ('<label>'.GuildsLanguage::html('Mensaje de presentación').'<input name="note" maxlength="300" placeholder="'.GuildsLanguage::html('Opcional').'"></label><button class="wg-secondary">'.GuildsLanguage::html('Solicitar ingreso').'</button></form>'); }
            }
            echo '</article>';
        }
        echo '</div>'; if(!$list) echo ('<div class="wg-empty">'.GuildsLanguage::html('No se encontraron guilds.').'</div>');
        echo '<div class="wg-pager">';
        if($page>1) echo '<a href="'.$ge($url('directory',array('q'=>$search,'p'=>$page-1))).('">'.GuildsLanguage::html('← Anterior').'</a>');
        if($more) echo '<a href="'.$ge($url('directory',array('q'=>$search,'p'=>$page+1))).('">'.GuildsLanguage::html('Siguiente →').'</a>');
        echo '</div>';
    } elseif($tab === 'inbox') {
        echo ('<h3>'.GuildsLanguage::html('Invitaciones y solicitudes pendientes').'</h3><p class="wg-muted">'.GuildsLanguage::html('Vencen a los').' '.'').(int)$guilds->config('request_days').(''.' '.GuildsLanguage::html('días. Las fechas se muestran en UTC.').'</p>');
        if(!$inbox) echo ('<div class="wg-empty">'.GuildsLanguage::html('No tenés invitaciones ni solicitudes pendientes.').'</div>');
        foreach($inbox as $r) {
            echo '<article class="wg-card"><h3>'.$ge($r['GuildName']).' · '.($r['Kind']==='invite'?(GuildsLanguage::text('Invitación recibida')):(GuildsLanguage::text('Solicitud enviada'))).'</h3><p>'.$ge($r['Note']).('</p><p class="wg-muted">'.GuildsLanguage::html('Vence:').' '.'').$ge($r['ExpiresAt']).' UTC</p><div class="wg-actions">';
            foreach(($r['Kind']==='invite'?array('accept'=>(GuildsLanguage::text('Aceptar invitación')),'reject'=>(GuildsLanguage::text('Rechazar'))):array('cancel'=>(GuildsLanguage::text('Cancelar solicitud')))) as $action=>$label) { if($action==='accept' && !$recruitmentEnabled) continue; $form($action,$r['GuildId'],array('id'=>$r['Id'])); echo '<button>'.$ge($label).'</button></form>'; }
            echo '</div></article>';
        }
    } elseif($tab === 'castlesiege') {
        require __DIR__.'/guilds/castlesiege.php';
    } elseif(!$home) {
        echo ('<div class="wg-empty"><i class="fa-solid fa-shield-halved wg-empty-icon" aria-hidden="true"></i><h3>'.GuildsLanguage::html('Todavía no tenés guild').'</h3><p>'.GuildsLanguage::html('Buscá un equipo para tu personaje o fundá tu propia guild.').'</p><a class="wg-link" href="').$ge($url('directory')).('">'.GuildsLanguage::html('Explorar guilds →').'</a> ');
        if($guilds->config('creation_enabled')) echo '<a class="wg-link" href="'.$ge($url('create')).('">'.GuildsLanguage::html('Crear mi guild').'</a>');
        echo '</div>';
    } elseif($tab === 'chat') {
        require __DIR__.'/guilds/chat.php';
    } elseif($tab === 'manage' && $home['master']) {
        require __DIR__.'/guilds/manage.php';
    } elseif($tab === 'manage') {
        echo ('<div class="wg-alert">'.GuildsLanguage::html('Sólo el Guild Master puede administrar la guild.').'</div>');
    } else {
        require __DIR__.'/guilds/home.php';

    }
} catch(DomainException $e) { echo '<div class="wg-alert" role="alert">'.$ge($e->getMessage()).'</div>'; }
catch(RuntimeException $e) {
    if($e instanceof PDOException) { error_log('Guilds read: '.$e->getMessage()); echo ('<div class="wg-alert">'.GuildsLanguage::html('No se pudo cargar Guilds. Revisá la instalación del módulo o intentá nuevamente.').'</div>'); }
    else echo '<div class="wg-alert">'.$ge($e->getMessage()).'</div>';
} catch(Exception $e) { error_log('Guilds: '.$e->getMessage()); echo ('<div class="wg-alert">'.GuildsLanguage::html('Guilds no está disponible en este momento.').'</div>'); }
echo '</div>';
