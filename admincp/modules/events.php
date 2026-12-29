<h1 class="page-header">Events Calendar</h1>
<?php
require_once dirname(__DIR__).'/inc/module-workspace.php';
if(defined('__PATH_ADMINCP_MODULES__')&&empty($GLOBALS['admin_module_workspace_rendering'])){adminmodules_render('events');return;}
require_once dirname(__DIR__).'/inc/module-config.php';
// The event mechanism is reached through the Omniversal SDK, so this page has
// no private path to the calendar.
$events=backend()->omniversalSdk()->events();
if(isset($_POST['save_events'])){
    try{
        admincp_require_post();
        if(!is_array($_POST['event_name']??null)||count($_POST['event_name'])>100)throw new DomainException('Configure up to 100 events.');
        foreach(['event_active','event_category','event_icon','event_art','event_times'] as $field)if(isset($_POST[$field])&&!is_array($_POST[$field]))throw new DomainException('Invalid event fields.');
        $rows=[];
        foreach($_POST['event_name'] as $i=>$name){
            $times=$_POST['event_times'][$i]??'';
            if(is_array($times)){
                if(count($times)>1440)throw new DomainException('Too many daily event times.');
                foreach($times as &$time)$time=admincfg_text($time,'Daily event time',5);unset($time);$times=implode(',',$times);
            }
            $rows[]=[
            'active'=>admincfg_bool($_POST['event_active'][$i]??'0','Event status'),
            'name'=>admincfg_text($name,'Event name',40),
            'category'=>admincfg_choice($_POST['event_category'][$i]??'event','Event category',['event','invasion','boss']),
            'icon'=>admincfg_text($_POST['event_icon'][$i]??'fa-shield-halved','Event icon',60),
            'art'=>admincfg_choice($_POST['event_art'][$i]??'battle','Artwork',['blood','devil','chaos','battle','king','skeleton','dragon','golden','wizard','rabbits','kundun']),
            'times'=>admincfg_text($times,'Daily times',10000)
        ];}
        $events->save(['active'=>admincfg_bool($_POST['active']??'0','Calendar status'),'timezone'=>admincfg_text($_POST['timezone']??'','Timezone',100),'homepage_limit'=>admincfg_integer($_POST['homepage_limit']??6,'Homepage event count',1,12),'events'=>$rows]);
        message('success','Events calendar saved.');
    }catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
}
$cfg=$events->configuration();
$categories=['event'=>'Event','invasion'=>'Invasion','boss'=>'Boss'];
$arts=['blood'=>'Blood Castle','devil'=>'Devil Square','chaos'=>'Chaos Castle','battle'=>'Battle','king'=>'King','skeleton'=>'Skeleton','dragon'=>'Dragon','golden'=>'Golden','wizard'=>'Wizard','rabbits'=>'Rabbits','kundun'=>'Kundun'];
$icons=['fa-shield-halved'=>'Shield','fa-fire'=>'Fire','fa-skull'=>'Skull','fa-dragon'=>'Dragon','fa-crown'=>'Crown','fa-trophy'=>'Trophy','fa-khanda'=>'Sword','fa-coins'=>'Coins','fa-bolt'=>'Lightning','fa-crosshairs'=>'Target','fa-hat-wizard'=>'Wizard','fa-ghost'=>'Ghost','fa-calendar-days'=>'Calendar','fa-person-running'=>'Race'];
$zones=[];foreach(DateTimeZone::listIdentifiers() as $zone)$zones[$zone]=str_replace('_',' ',$zone);
$renderRow=static function($index,array $event)use($categories,$arts,$icons):void{
?>
<tr>
    <td><input type="checkbox" name="event_active[<?php echo admincp_e($index); ?>]" value="1"<?php echo !empty($event['active'])?' checked':''; ?> aria-label="Enable event"></td>
    <td><input class="form-control" name="event_name[<?php echo admincp_e($index); ?>]" maxlength="40" required value="<?php echo admincp_e($event['name']); ?>" placeholder="Event name"></td>
    <td><?php echo admincfg_select('event_category['.$index.']',$categories,$event['category'],false); ?></td>
    <td><?php echo admincfg_select('event_icon['.$index.']',$icons,$event['icon'],true); ?></td>
    <td><?php echo admincfg_select('event_art['.$index.']',$arts,$event['art'],false); ?></td>
    <td><div data-event-time-list><?php foreach($event['times']?:[''] as $time): ?><div class="input-group mb-1"><input class="form-control" type="time" step="60" name="event_times[<?php echo admincp_e($index); ?>][]" value="<?php echo admincp_e($time); ?>" required aria-label="Daily event time"><button class="btn btn-outline-danger" type="button" data-event-time-remove aria-label="Remove time">×</button></div><?php endforeach; ?></div><button class="btn btn-default btn-sm" type="button" data-event-time-add>Add time</button></td>
    <td><button type="button" class="btn btn-danger btn-sm" data-admin-remove-row>Remove</button></td>
</tr>
<?php
};
?>
<form method="post">
<?php echo csrf_field(); ?>
<table class="table table-striped table-bordered module_config_tables">
    <tr><th>Status<br><span>Show the calendar on the website.</span></th><td><?php enabledisableCheckboxes('active',!empty($cfg['active']),'Enabled','Disabled'); ?></td></tr>
    <tr><th>Timezone<br><span>Event times use this timezone. Search by region or city.</span></th><td><?php echo admincfg_select('timezone',$zones,$cfg['timezone'],true); ?></td></tr>
    <tr><th>Homepage events<br><span>Number of upcoming events shown on the homepage.</span></th><td><input class="form-control" type="number" min="1" max="12" step="1" name="homepage_limit" value="<?php echo (int)$cfg['homepage_limit']; ?>"></td></tr>
</table>
<h3>Events, invasions and bosses</h3>
<p>Choose each daily start with the time controls. Add more times for repeating events. Events are saved in the displayed order.</p>
<div class="table-responsive"><table class="table table-striped table-bordered" id="event-config-table"><thead><tr><th>On</th><th>Name</th><th>Category</th><th>Icon</th><th>Artwork</th><th>Daily times</th><th></th></tr></thead><tbody>
<?php foreach($cfg['events'] as $index=>$event)$renderRow($index,$event); ?>
</tbody></table></div>
<button type="button" class="btn btn-info" id="add-event-row">Add event</button>
<button type="submit" class="btn btn-success" name="save_events" value="1">Save calendar</button>
</form>
<template id="event-config-row-template"><table><tbody><?php $renderRow('__INDEX__',['active'=>true,'name'=>'','category'=>'event','icon'=>'fa-shield-halved','art'=>'battle','times'=>[]]); ?></tbody></table></template>
