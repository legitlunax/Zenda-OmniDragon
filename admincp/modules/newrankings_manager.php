<?php
/**
 * WebEngine CMS - NewRankings AdminCP Manager
 * Simplified: select ranking type, pick columns, done.
 */

require_once dirname(__DIR__).'/inc/module-config.php';
$NewRankings = backend()->services()->get('rankings.reader');
$canManageRankingTask = admincp_allowed('cronmanager', 'POST');
if(isset($_POST['ranking_task_action'])) {
    try {
        admincp_require_post();
        if(!$canManageRankingTask) throw new DomainException('Only the site owner can manage automatic tasks.');
        $taskAction = admincfg_choice($_POST['ranking_task_action'], 'Rankings task action', ['setup','run']);
        $taskManager = new CronManager();
        if($taskAction === 'setup') {
            $taskManager->ensureRankingsTask();
            message('success', 'Rankings automatic task is configured.');
        } else {
            $task = backend()->services()->get('tasks')->taskByFile('rankings.php');
            if(!$task) throw new DomainException('Configure the Rankings automatic task first.');
            if(!$taskManager->runTask((int)$task['cron_id'])) throw new DomainException('Rankings could not refresh. Check Automatic Tasks for its status; existing snapshots were retained.');
            message('success', 'Active ranking snapshots refreshed.');
        }
    } catch(Throwable $error) { message('error', admincp_e($error->getMessage())); }
}
$action=is_string($_GET['action']??null)&&in_array($_GET['action'],['list','add','edit'],true)?$_GET['action']:'list';
$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])?:0;
if(isset($_POST['ranking_action'])){
    try{
        $mutation=admincfg_choice($_POST['ranking_action'],'Ranking action',['toggle','delete']);
        admincp_require_post($mutation==='delete');
        $target=admincfg_integer($_POST['ranking_id']??null,'Ranking ID',1,2100000000);
        if(!$NewRankings->getById($target))throw new DomainException('Ranking not found.');
        $result=$mutation==='delete'?$NewRankings->delete($target):$NewRankings->toggleActive($target);
        if($result===false)throw new DomainException('The ranking could not be changed.');
        message('success',$mutation==='delete'?'Ranking deleted.':'Ranking status changed.');
    }catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
    $action='list';
}

// Presets follow the committed Server Mode mapping. Existing saved SQL remains available.
$rankingTypes=\WebEngine\Backend\Game\RankingPresets::definitions();
$generalColumns=\WebEngine\Backend\Game\RankingPresets::generalColumns();
$rankingFilters=\WebEngine\Backend\Game\RankingPresets::filters();
$rankingSorts=\WebEngine\Backend\Game\RankingPresets::sorts();
if(isset($_POST['save_ranking'])){
    try{
        admincp_require_post();
        $edit=($_POST['edit_id']??'')===''?0:admincfg_integer($_POST['edit_id'],'Ranking ID',1,2100000000);
        $existing=$edit?$NewRankings->getById($edit):null;
        if($edit&&!is_array($existing))throw new DomainException('Ranking not found.');
        $allowed=array_keys($rankingTypes);if($existing)$allowed[]='saved';
        $rankingType=admincfg_choice($_POST['ranking_type']??null,'Ranking type',$allowed);
        $common=[
            'title'=>admincfg_text($_POST['title']??null,'Ranking title',100),
            'slug'=>admincfg_text($_POST['slug']??null,'Ranking URL key',50),
            'results_limit'=>admincfg_integer($_POST['results_limit']??null,'Result limit',1,max(1000,(int)($existing['results_limit']??0))),
            'cache_ttl'=>admincfg_integer($_POST['cache_ttl']??null,'Cache interval',0,max(31536000,(int)($existing['cache_ttl']??0))),
            'is_active'=>admincfg_bool($_POST['is_active']??'0','Ranking visibility')?1:0,
            'sort_order'=>admincfg_integer($_POST['sort_order']??0,'Display order',-100000,100000)
        ];
        if(!preg_match('/\\A[a-zA-Z0-9][a-zA-Z0-9_-]*\\z/',$common['slug']))throw new DomainException('Ranking URL keys use letters, numbers, dashes and underscores.');
        if($rankingType==='saved'){
            $data=array_replace($existing,$common);
        }elseif($rankingType==='general'){
            $selected=$_POST['gen_columns']??null;
            if(!is_array($selected)||!count($selected)||count($selected)>count($generalColumns))throw new DomainException('Select at least one supported ranking column.');
            $parts=$definitions=[];
            foreach($selected as $column){
                $column=admincfg_choice($column,'Ranking column',array_keys($generalColumns));
                $info=$generalColumns[$column];$expression=\WebEngine\Backend\Game\RankingPresets::expression($info);
                if(in_array($expression,$parts,true))continue;$parts[]=$expression;$name=$info[3];
                $definition=['col'=>$name,'label'=>$info[0],'type'=>$info[1]];
                if($info[1]==='number')$definition['format']='0,,,.';$definitions[]=$definition;
            }
            $filters=array_keys($rankingFilters);$sorts=array_keys($rankingSorts);
            if($existing){$filters[]=(string)$existing['query_where'];$sorts[]=(string)$existing['query_orderby'];}
            $data=array_replace($common,[
                'query_type'=>'table','query_select'=>implode(', ',$parts),'query_from'=>$rankingTypes['general']['from'],'query_join'=>$rankingTypes['general']['join'],
                'query_where'=>admincfg_choice($_POST['query_where']??'','Ranking filter',$filters),
                'query_orderby'=>admincfg_choice($_POST['query_orderby']??$rankingTypes['general']['orderby'],'Ranking order',$sorts),
                'display_template'=>'character_simple','columns_definition'=>json_encode($definitions,JSON_THROW_ON_ERROR)
            ]);
        }else{
            $type=$rankingTypes[$rankingType];
            $data=array_replace($common,['query_type'=>$type['query_type']??'table','query_select'=>$type['select'],'query_from'=>$type['from'],'query_join'=>$type['join'],'query_where'=>$type['where'],'query_orderby'=>$type['orderby'],'display_template'=>$type['template'],'columns_definition'=>$type['columns']]);
        }
        if($rankingType!=='saved')foreach(['query_select'=>500,'query_from'=>200,'query_join'=>500,'query_where'=>500,'query_orderby'=>200] as $field=>$maximum)if(strlen((string)($data[$field]??''))>$maximum)throw new DomainException('The generated ranking '.$field.' exceeds the current ranking storage limit. Choose fewer columns or shorter mapped names.');
        $result=$edit?$NewRankings->update($edit,$data):$NewRankings->create($data);
        if($result===false)throw new DomainException('The ranking could not be saved.');
        message('success',$edit?'Ranking updated.':'Ranking created.');$action='list';
    }catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
}
?>

<h2>Rankings Manager</h2>
<p>Create and manage dynamic rankings. New presets use the active Server Mode tables and columns. Existing queries remain saved; select a new preset explicitly to rebuild one after changing server files.</p>
<p>Available event presets: <?php echo admincp_e(implode(', ',array_column(\WebEngine\Backend\Game\RankingPresets::eventDefinitions(),'name'))); ?>. Select one to use its native score columns and sorting. These presets require the matching game-server ranking tables.</p>
<p><a href="<?php echo __BASE_URL__; ?>admincp/?module=rankings_manager&action=add" class="btn btn-primary"><i class="fa fa-plus"></i> Add New Ranking</a></p>

<?php
try {
    $rankingTasks = backend()->services()->get('tasks');
    $rankingTask = $rankingTasks->taskByFile('rankings.php');
    echo '<div class="card admin-config-card"><h3>Automatic ranking updates</h3>';
    if($rankingTask) {
        $taskState = $rankingTasks->state((int)$rankingTask['cron_id']);
        $taskStatus = (int)$rankingTask['cron_status'] !== 1 ? 'Paused' : (in_array($taskState['status'] ?? '', ['failed','stale-cache'], true) ? 'Retry pending' : 'Automatic');
        echo '<p>Status: <strong>'.admincp_e($taskStatus).'</strong>. Checks run every '.max(60,(int)$rankingTask['cron_run_time']).' seconds on website visits. Each ranking keeps its own refresh interval.</p>';
        echo '<p>Last completed: '.((int)$rankingTask['cron_last_run'] > 0 ? admincp_e(date('Y/m/d H:i',(int)$rankingTask['cron_last_run'])) : 'Never').'. Pausing retains the current snapshots. Run now rebuilds all active rankings, including fresh snapshots.</p>';
        if($canManageRankingTask) echo admincp_action_form('rankings_manager', ['ranking_task_action'=>'run'], 'Refresh rankings now', 'btn btn-primary');
    } else {
        echo '<p>No Rankings automatic task is configured. Rankings currently refresh when viewed. Enable automatic updates to refresh all active rankings on website visits and control them from Automatic Tasks.</p>';
        if($canManageRankingTask) echo admincp_action_form('rankings_manager', ['ranking_task_action'=>'setup'], 'Enable automatic ranking updates', 'btn btn-success');
    }
    if($canManageRankingTask) echo '<a class="btn btn-info" href="'.admincp_e(admincp_base('cronmanager')).'">Manage Automatic Tasks</a>';
    echo '</div>';
} catch(Throwable $error) { message('error', 'Automatic ranking task status is unavailable. Check the task database and storage.'); }

if($action == 'add' || $action == 'edit') {
	$ranking = null;
	$editType = '';$selectedGeneral=[];
	if($action == 'edit' && $id > 0) {
		$ranking = $NewRankings->getById($id);
		if(!$ranking) {
			message('error', 'Ranking not found.');
			$action = 'list';
		}
	}
	
	if($ranking){
        $editType='saved';
        if($ranking['query_from']===$rankingTypes['general']['from']&&($ranking['query_join']??'')===$rankingTypes['general']['join']){
            $savedColumns=array_map('trim',explode(',',$ranking['query_select']));
            foreach($generalColumns as $key=>$info)if(in_array(\WebEngine\Backend\Game\RankingPresets::expression($info),$savedColumns,true))$selectedGeneral[]=$key;
        }
    }
	if($action == 'add' || $action == 'edit') {
	?>
	<form action="" method="post">
        <?php echo csrf_field(); ?>
		<input type="hidden" name="edit_id" value="<?php echo $action == 'edit' ? $ranking['id'] : ''; ?>"/>
		<table class="table table-striped table-bordered table-hover">
			<tr>
				<th class="mu-admin-inline-style-019" >Ranking Type<br/><span class="small">Select the type of ranking</span></th>
				<td>
					<select class="form-control" name="ranking_type" id="ranking_type" required>
						<option value="">Choose a ranking</option>
                        <?php if($ranking): ?><option value="saved"<?php echo $editType==='saved'?' selected':''; ?>>Keep the saved ranking query and columns</option><?php endif; ?>
						<?php foreach($rankingTypes as $key => $type): ?>
						<option value="<?php echo $key; ?>" <?php echo ($editType == $key) ? 'selected' : ''; ?>><?php echo $type['name']; ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th>Title<br/><span class="small">Display name (e.g., "Top Levels")</span></th>
				<td><input class="form-control" type="text" name="title" value="<?php echo $ranking ? htmlspecialchars($ranking['title']) : ''; ?>" required/></td>
			</tr>
			<tr>
				<th>Slug<br/><span class="small">URL key (e.g., top-levels)</span></th>
				<td><input class="form-control" type="text" name="slug" value="<?php echo $ranking ? htmlspecialchars($ranking['slug']) : ''; ?>" required/></td>
			</tr>
			<tr>
				<th>Results Limit<br/><span class="small">Max results to show (TOP N)</span></th>
				<td><input class="form-control" type="number" min="1" max="<?php echo max(1000,(int)($ranking['results_limit']??0)); ?>" step="1" name="results_limit" value="<?php echo $ranking ? $ranking['results_limit'] : '25'; ?>" required/></td>
			</tr>
			<tr>
				<th>Refresh interval (seconds)<br/><span class="small">Snapshot lifetime (300 = 5 min; 0 uses 300). Automatic Tasks checks for expired snapshots; viewing an expired ranking also requests a task run. Paused tasks keep existing snapshots.</span></th>
				<td><input class="form-control" type="number" min="0" max="<?php echo max(31536000,(int)($ranking['cache_ttl']??0)); ?>" step="1" name="cache_ttl" value="<?php echo $ranking ? $ranking['cache_ttl'] : '300'; ?>" required/></td>
			</tr>
			
			<!-- General Ranking custom options (hidden by default) -->
			<tbody id="general_options"<?php echo $editType==='general'?'':' hidden'; ?>>
				<tr>
					<th>Select Columns<br/><span class="small">Check which columns to display</span></th>
					<td>
						<div class="mu-admin-inline-style-017" >
						<?php foreach($generalColumns as $colKey => $colInfo): ?>
							<label class="mu-admin-inline-style-016" >
								<input type="checkbox" name="gen_columns[]" value="<?php echo admincp_e($colKey); ?>"<?php echo in_array($colKey,$selectedGeneral,true)?' checked':''; ?>/> <?php echo $colInfo[0]; ?>
							</label>
						<?php endforeach; ?>
						</div>
					</td>
				</tr>
				<tr>
					<th>Filter<br/><span class="small">Choose a supported condition. Saved custom filters remain available.</span></th>
					<td><?php echo admincfg_select('query_where',$rankingFilters,$ranking['query_where']??'',true); ?></td>
				</tr>
				<tr>
					<th>Sort results<br/><span class="small">Choose a statistic and direction. Existing custom orders can be preserved.</span></th>
					<td><?php echo admincfg_select('query_orderby',$rankingSorts,$ranking['query_orderby']??$rankingTypes['general']['orderby'],true); ?></td>
				</tr>
			</tbody>
			
			<tr>
				<th>Active<br/><span class="small">Show/hide from public</span></th>
				<td>
					<select class="form-control" name="is_active">
					<?php $activeValue = $ranking ? ((string)$ranking['is_active'] === '1' ? '1' : '0') : '1'; ?>
					<option value="1"<?php echo $activeValue === '1' ? ' selected' : ''; ?>>Enabled</option>
					<option value="0"<?php echo $activeValue === '0' ? ' selected' : ''; ?>>Disabled</option>
					</select>
				</td>
			</tr>
			<tr>
				<th>Sort Order<br/><span class="small">Display order (lower = first)</span></th>
				<td><input class="form-control" type="number" min="-100000" max="100000" step="1" name="sort_order" value="<?php echo $ranking ? $ranking['sort_order'] : '0'; ?>"/></td>
			</tr>
			<tr>
				<td colspan="2">
					<input type="submit" name="save_ranking" value="Save Ranking" class="btn btn-success"/>
					<a href="<?php echo __BASE_URL__; ?>admincp/?module=rankings_manager" class="btn btn-default">Cancel</a>
				</td>
			</tr>
		</table>
	</form>
	
	<?php
	}
}

// List all rankings
if($action == 'list') {
	$rankings = $NewRankings->loadAllAdmin();
	
	if(!empty($rankings)) {
		echo '<table class="table table-striped table-bordered table-hover">';
		echo '<thead><tr>';
		echo '<th>ID</th><th>Title</th><th>Slug</th><th>Results</th><th>Refresh interval</th><th>Active</th><th>Order</th><th>Actions</th>';
		echo '</tr></thead><tbody>';
		
		foreach($rankings as $r) {
			$statusLabel = $r['is_active'] == 1 ? '<span class="label label-success">Active</span>' : '<span class="label label-danger">Inactive</span>';
			echo '<tr>';
			echo '<td>'.(int)$r['id'].'</td>';
			echo '<td>'.htmlspecialchars($r['title']).'</td>';
			echo '<td>'.htmlspecialchars($r['slug']).'</td>';
			echo '<td>'.(int)$r['results_limit'].'</td>';
			echo '<td>'.((int)$r['cache_ttl'] > 0 ? (int)$r['cache_ttl'] : 300).'s</td>';
			echo '<td>'.$statusLabel.'</td>';
			echo '<td>'.(int)$r['sort_order'].'</td>';
			echo '<td>';
			echo '<a href="'.__BASE_URL__.'admincp/?module=rankings_manager&action=edit&id='.(int)$r['id'].'" class="btn btn-xs btn-primary"><i class="fa fa-edit"></i> Edit</a> ';
			echo admincp_action_form('rankings_manager',['ranking_action'=>'toggle','ranking_id'=>(int)$r['id']],'Toggle','btn btn-xs btn-info');
			echo admincp_action_form('rankings_manager',['ranking_action'=>'delete','ranking_id'=>(int)$r['id']],'Delete','btn btn-xs btn-danger','Delete this ranking');
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	} else {
		message('warning', 'No rankings found. Click "Add New Ranking" to create one.');
	}
}
