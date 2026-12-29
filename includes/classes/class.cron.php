<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.1
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2020 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

class CronManager {
	# PHP 8.2 no longer allows undeclared properties; these were created dynamically.
	public $memuonline;
	
	private $_api = 'cron.php';
	
	protected $_id;
	protected $_name;
	protected $_desc;
	protected $_file;
	protected $_interval;
	
	protected $_commonIntervals = array(
		60 => '1 minute',
		300 => '5 minutes',
		600 => '10 minutes',
		900 => '15 minutes',
		1800 => '30 minutes',
		3600 => '1 hour',
		7200 => '2 hours',
		14400 => '4 hours',
		21600 => '6 hours',
		43200 => '12 hours',
		86400 => '1 day ',
		604800 => '7 days',
		1296000 => '15 days',
		2592000 => '1 month',
		7776000 => '3 months',
		15552000 => '6 months',
		31104000 => '1 year',
	);
	
	function __construct() {
		
		// Persistence and schedule invalidation belong to the SDK-owned task service.
	}
	
	public function setId($id) {
		if(!Validator::UnsignedNumber($id)) throw new Exception(lang('error_49'));
		$this->_id = $id;
	}
	
	public function setName($name) {
		$this->_name = $name;
	}
	
	public function setDescription($desc) {
		$this->_desc = $desc;
	}
	
	public function setFile($file) {
		if(!$this->_cronFileExists($file)) throw new Exception(lang('error_50'));
		$this->_file = $file;
	}
	
	public function setInterval($interval) {
		$this->_interval = $interval;
	}
	
	public function getCronList() {
		$result = $this->tasks()->registeredTasks();
		if(!is_array($result)) return;
		return $result;
	}
	
	public function enableCron() {
		$this->_setCronStatus(1);
	}
	
	public function disableCron() {
		$this->_setCronStatus(0);
	}
	
	public function resetCronLastRun() {
		if(!check_value($this->_id)) return;
		$this->tasks()->resetTaskLastRun((int)$this->_id);
		return true;
	}
	
	public function deleteCron() {
		if(!check_value($this->_id)) return;
		$this->tasks()->deleteTask((int)$this->_id);
		return true;
	}
	
	public function getCronApiUrl($id=null) {
		if(check_value($id)) return __PATH_API__ . $this->_api . '?key=' . config('cron_api_key',true) . '&id=' . $id;
		return __PATH_API__ . $this->_api . '?key=' . config('cron_api_key',true);
	}
	
	public function addCron() {
		if(!check_value($this->_name)) throw new Exception(lang('error_106'));
		if(!check_value($this->_file)) throw new Exception(lang('error_106'));
		if(!check_value($this->_interval)) throw new Exception(lang('error_106'));
		if($this->_cronAlreadyExists($this->_file)) throw new Exception(lang('error_107'));
		
		$this->tasks()->registerTask((string)$this->_name,(string)$this->_file,(int)$this->_interval);
		return true;
	}
	
	public function enableAll() {
		$this->tasks()->setAllTasksEnabled(true);
		return true;
	}
	
	public function disableAll() {
		$this->tasks()->setAllTasksEnabled(false);
		return true;
	}
	
	public function resetAllLastRun() {
		$this->tasks()->resetAllTaskLastRuns();
		return true;
	}
	
	public function getCommonIntervals() {
		return $this->_commonIntervals;
	}
	
	public function listCronFiles($selected="") {
		$dir = opendir(__PATH_CRON__);
		while(($file = readdir($dir)) !== false) {
			if(filetype(__PATH_CRON__ . $file) == "file" && $file != ".htaccess" && $file != "cron.php") {
				
				if(check_value($selected) && $selected == $file) {
					$return[] = "<option value=\"$file\" selected=\"selected\">$file</option>";
				} else {
					$return[] = "<option value=\"$file\">$file</option>";
				}
			}
		}
		closedir($dir);
		return join('', $return);
	}
	
	protected function _cronFileExists($file) {
		if(!is_string($file)||!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_-]*\.php\z/D',$file)||strtolower($file)==='cron.php')return false;
		$path=realpath(__PATH_CRON__.$file);
		return $path!==false&&is_file($path)&&dirname($path)===realpath(__PATH_CRON__);
	}

	public function taskAvailable($file) { return $this->_cronFileExists($file); }
	/** Register the shared Rankings producer without changing an existing task. */
	public function ensureRankingsTask() {
		$rows = $this->tasks()->registeredTasks();
		foreach((array)$rows as $task) {
			if(($task['cron_file_run'] ?? '') === 'rankings.php') return true;
		}
		$this->setName('Rankings');
		$this->setFile('rankings.php');
		$this->setInterval(60);
		return $this->addCron();
	}
	public function getTaskState($id) { return backend()->services()->get('tasks')->state((int)$id); }
	public function runTask($id) { return backend()->services()->get('tasks')->runNow((int)$id); }
	public function updateInterval() {
		if(!check_value($this->_id)||!array_key_exists((int)$this->_interval,$this->_commonIntervals))throw new Exception('Select a valid refresh interval.');
		$this->tasks()->setTaskInterval((int)$this->_id,(int)$this->_interval);
		return true;
	}
	private function tasks() { return backend()->services()->get('tasks'); }
	
	protected function _setCronStatus($status=1) {
		if(!check_value($this->_id)) return;
		$this->tasks()->setTaskEnabled((int)$this->_id,(bool)$status);
		return true;
	}
	
	protected function _cronAlreadyExists($file) {
		$result = $this->tasks()->registeredTask((string)$file);
		if(!is_array($result)) return;
		return true;
	}
	
	protected function _cronFileMd5($file) {
		return md5_file(__PATH_CRON__ . $file);
	}
	
}
