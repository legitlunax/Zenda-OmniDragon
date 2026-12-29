<?php
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Isolated controller checks with a fake service: never touches real tickets.
if(isset($argv[1])) {
    define('__BASE_URL__','http://localhost/');
    $_SESSION=array('username'=>'tester','userid'=>1);
    $_GET=array('action'=>'list','ticket'=>0,'status'=>null);
    $_POST=array_fill_keys(array('submit_ticket','submit_reply','submit_admin_reply','submit_admin_status','submit_admin_delete'),null);
    $_POST[$argv[1]]='1'; $_POST['ticket']=7; $_POST['admin_status']='closed';
    function isLoggedIn() { return true; }
    function check_value($v) { return $v!==null && $v!==''; }
    function csrf_validate() { return true; }
    function message($type,$text) { echo $text; }
    class SupportTickets {
        public function isActive() {return true;}
        public function isAdminAccount($name) {return true;}
        public function createTicket(...$args) {$GLOBALS['operation']='create';}
        public function addReply(...$args) {$GLOBALS['operation']='reply';}
        public function setStatus(...$args) {$GLOBALS['operation']='status';}
        public function deleteTicket(...$args) {$GLOBALS['operation']='delete';}
    }
    ob_start();
    register_shutdown_function(function() {
        ob_end_clean(); echo json_encode(array('code'=>http_response_code(),'flash'=>$_SESSION['supporttickets_flash'] ?? null,'operation'=>$GLOBALS['operation'] ?? null));
    });
    include dirname(__DIR__, 2).'/modules/usercp/supporttickets.php';
    exit;
}
foreach(array('submit_ticket'=>'create','submit_reply'=>'reply','submit_admin_reply'=>'reply','submit_admin_status'=>'status','submit_admin_delete'=>'delete') as $action=>$operation) {
    $process=proc_open(array(PHP_BINARY,__FILE__,$action),array(1=>array('pipe','w'),2=>array('pipe','w')),$pipes);
    $output=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit=proc_close($process); $result=json_decode($output,true);
    if($exit!==0 || $error || !$result || $result['code']!==303 || !$result['flash'] || $result['operation']!==$operation) throw new RuntimeException($action.': '.$error.$output);
    echo 'OK: '.$action." uses POST/303/GET and preserves its success notice.\n";
}
echo "5 redirect checks passed.\n";
