<?php
declare(strict_types=1);
/** Isolated AdminCP controller/view fixture: no installed config, connection or HTTP. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
if(($argv[1]??'')==='--worker'){
    require_once $root.'/includes/backend/autoload.php';
    define('access','admincp');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_ADMINCP_HOME__',__BASE_URL__.'admincp/');
    $_SESSION=['username'=>$argv[3]??'Owner'];$_GET=['module'=>'supporttickets'];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
    $mode=$argv[2]??'list';$GLOBALS['calls']=[];$GLOBALS['notices']=[];$GLOBALS['saved']=[];$GLOBALS['validToken']=true;
    $GLOBALS['settings']=['active'=>true,'module_title'=>'Support Tickets','categories'=>['General'],'max_open_tickets'=>3,'reply_min_length'=>3,'reply_max_length'=>1000];
    function config($name,$private=false){return $name==='admins'?['Owner'=>100,'Admin'=>50,'Moderator'=>1]:null;}
    function loadConfig($name){return $GLOBALS['settings'];}
    function check_value($value){return $value!==null&&$value!=='';}
    function csrf_validate(){return $GLOBALS['validToken'];}
    function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
    function message($type,$content){$GLOBALS['notices'][]=[$type,$content];echo '<div class="notice">'.htmlspecialchars($content,ENT_QUOTES).'</div>';}
    function redirect($type=1,$target=null,$delay=0){$GLOBALS['calls'][]=['redirect',$target];}
    final class SupportInboxFixture{
        public $deleted=false;public $closed=false;
        private function row():array{return ['id'=>7,'user_id'=>19,'username'=>'Player','subject'=>'Subject <script>alert(1)</script>','category'=>'General','status'=>$this->closed?'closed':'open','message'=>'Original <b>message</b>','created_at'=>'2026-10-03 15:00:00','updated_at'=>'2026-10-03 15:05:00','reply_count'=>1,'last_reply_is_admin'=>1];}
        public function isActive(){return true;}public function replyMinLength(){return 3;}public function replyMaxLength(){return 1000;}
        public function adminCounts(){return ['total'=>1,'open_count'=>1,'closed_count'=>0];}
        public function getAllTickets($filter,$limit){$GLOBALS['calls'][]=['list',$filter,$limit];return $filter==='closed'?[]:[$this->row()];}
        public function displayName($name){return $name;}
        public function getTicketById($id){$GLOBALS['calls'][]=['ticket',$id];return $this->deleted?null:$this->row();}
        public function getTicketReplies($id){$GLOBALS['calls'][]=['replies',$id];return [['is_admin'=>1,'username'=>'Administrator','message'=>'Staff <img src=x>','created_at'=>'2026-10-03 15:05:00']];}
        public function addReply($id,$owner,$name,$reply,$staff){$GLOBALS['calls'][]=['reply',$id,$owner,$name,$reply,$staff];return true;}
        public function setStatus($id,$status){$GLOBALS['calls'][]=['status',$id,$status];$this->closed=$status==='closed';return true;}
        public function deleteTicket($id){$GLOBALS['calls'][]=['delete',$id];$this->deleted=true;return true;}
    }
    $GLOBALS['service']=new SupportInboxFixture();
    function backend(){return new class{
        function services(){return new class{function get($id){if($id!=='legacy.support')throw new RuntimeException('Unexpected service');return $GLOBALS['service'];}};}
        function config(){return new class{function save($id,$value){$GLOBALS['saved'][]=[$id,$value];$GLOBALS['settings']=$value;}};}
    };}
    require_once $root.'/admincp/inc/functions.php';
    switch($mode){
        case 'closed-filter':$_GET['status']='closed';break;
        case 'view':$_GET+=['action'=>'view','ticket'=>'7'];break;
        case 'closed-view':$_GET+=['action'=>'view','ticket'=>'7'];$GLOBALS['service']->closed=true;break;
        case 'reply':$_GET+=['action'=>'view','ticket'=>'7','do'=>'reply'];$_POST=['submit_admin_reply'=>'1','reply'=>'Staff answer'];$_SERVER['REQUEST_METHOD']='POST';break;
        case 'bad-token':$_GET+=['action'=>'view','ticket'=>'7','do'=>'reply'];$_POST=['submit_admin_reply'=>'1','reply'=>'Staff answer'];$_SERVER['REQUEST_METHOD']='POST';$GLOBALS['validToken']=false;break;
        case 'close':$_GET+=['action'=>'view','ticket'=>'7','do'=>'setstatus','status'=>'closed'];$_POST=['submit_status'=>'1'];$_SERVER['REQUEST_METHOD']='POST';break;
        case 'delete':$_GET+=['action'=>'view','ticket'=>'7','do'=>'delete'];$_POST=['submit_delete'=>'1','admin_confirm'=>'1'];$_SERVER['REQUEST_METHOD']='POST';break;
        case 'bad-delete':$_GET+=['action'=>'view','ticket'=>'7','do'=>'delete'];$_POST=['submit_delete'=>'1'];$_SERVER['REQUEST_METHOD']='POST';break;
        case 'settings':$_POST=['submit_changes'=>'1','setting_active'=>'1','setting_title'=>'Help desk','setting_max_open'=>'3','setting_min_len'=>'3','setting_max_len'=>'1000','setting_categories'=>'General'];$_SERVER['REQUEST_METHOD']='POST';break;
    }
    ob_start();require $root.'/admincp/modules/supporttickets.php';$html=ob_get_clean();
    echo json_encode(['html'=>$html,'calls'=>$GLOBALS['calls'],'notices'=>$GLOBALS['notices'],'saved'=>$GLOBALS['saved']],JSON_THROW_ON_ERROR);exit;
}
function inboxRun(string $mode,string $actor='Owner'):array{
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--worker',$mode,$actor],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    if($exit!==0||trim($error)!=='')throw new RuntimeException('Inbox fixture failed: '.$error);
    return json_decode($output,true,512,JSON_THROW_ON_ERROR);
}
function inboxDom(string $html):DOMXPath{
    $doc=new DOMDocument();$old=libxml_use_internal_errors(true);$doc->loadHTML('<!doctype html><meta charset="utf-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($doc);
}
$checks=0;function inboxCheck($ok,string $label){global $checks;if(!$ok)throw new RuntimeException($label);$checks++;}
$list=inboxRun('list');$dom=inboxDom($list['html']);
inboxCheck($dom->query('//section[contains(@class,"st-admin-inbox")]//table[contains(@class,"st-table")]//tbody/tr')->length===1,'Staff list renders as Team Inbox.');
inboxCheck($dom->query('//a[contains(@href,"status=open")]')->length===1&&$dom->query('//a[contains(@href,"status=closed")]')->length===1,'Status filters are links.');
inboxCheck(strpos($list['html'],'<script>alert(1)</script>')===false&&strpos($list['html'],'&lt;script&gt;')!==false,'Ticket subject is escaped.');
inboxCheck(in_array(['list',null,500],$list['calls'],true),'List uses the shared support service and 500-ticket limit.');
$filtered=inboxRun('closed-filter');inboxCheck(in_array(['list','closed',500],$filtered['calls'],true)&&strpos($filtered['html'],'No tickets match this filter.')!==false,'Closed filter has its own empty state.');
$view=inboxRun('view');$dom=inboxDom($view['html']);
inboxCheck($dom->query('//article[contains(@class,"st-message")]')->length===2,'Original and reply form a conversation.');
inboxCheck(strpos($view['html'],'<b>message</b>')===false&&strpos($view['html'],'&lt;b&gt;message&lt;/b&gt;')!==false,'Messages are escaped.');
inboxCheck($dom->query('//form[.//button[@name="submit_admin_reply"]]/input[@name="csrf_token"]')->length===1,'Open reply is protected by CSRF.');
inboxCheck($dom->query('//textarea[@name="reply" and @minlength="3" and @maxlength="1000"]')->length===1,'Reply honors configured bounds.');
inboxCheck($dom->query('//form[.//button[contains(text(),"Close ticket")]]/input[@name="submit_status"]')->length===1,'Status action is an independent POST form.');
inboxCheck($dom->query('//form[.//button[contains(text(),"Delete ticket")]]/label/input[@name="admin_confirm" and @required]')->length===1,'Delete requires native confirmation.');
$closed=inboxRun('closed-view');inboxCheck(inboxDom($closed['html'])->query('//textarea[@name="reply"]')->length===0&&strpos($closed['html'],'Reopen ticket')!==false,'Closed conversation has no reply form and can reopen.');
$mod=inboxRun('view','Moderator');$dom=inboxDom($mod['html']);inboxCheck($dom->query('//button[@name="submit_admin_reply"]')->length===1&&$dom->query('//*[@id="support-settings"]')->length===0,'Moderator can respond but cannot configure support.');
$reply=inboxRun('reply');inboxCheck(in_array(['reply',7,null,'Owner','Staff answer',true],$reply['calls'],true),'Staff reply uses the shared service.');
$bad=inboxRun('bad-token');inboxCheck(!in_array(['reply',7,null,'Owner','Staff answer',true],$bad['calls'],true),'Invalid CSRF prevents a reply.');
$close=inboxRun('close');inboxCheck(in_array(['status',7,'closed'],$close['calls'],true),'Close submits the selected status.');
$bad=inboxRun('bad-delete');inboxCheck(!in_array(['delete',7],$bad['calls'],true),'Unchecked deletion is rejected.');
$delete=inboxRun('delete');inboxCheck(in_array(['delete',7],$delete['calls'],true)&&strpos($delete['html'],'Ticket not found.')===false,'Successful deletion returns directly to inbox.');
$moderatorSettings=inboxRun('settings','Moderator');inboxCheck($moderatorSettings['saved']===[],'Moderator cannot save support configuration.');
$adminSettings=inboxRun('settings','Admin');inboxCheck(count($adminSettings['saved'])===1&&$adminSettings['saved'][0][1]['module_title']==='Help desk','Administrator can save support configuration.');
echo "PASS: $checks isolated staff inbox, conversation, permission and action checks. No installed config or database access.\n";
