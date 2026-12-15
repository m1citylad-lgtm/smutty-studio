<?php
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
class WP_Error { public $code; public $message; function __construct($c,$m,$d=null){$this->code=$c;$this->message=$m;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v){return json_encode($v);}
function get_option($k,$d=null){return $GLOBALS['options'][$k]??$d;}
function add_option($k,$v,$x='',$a='yes'){if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['options'][$k]);}
function get_transient($k){return $GLOBALS['transients'][$k]??false;}
function set_transient($k,$v,$seconds){$GLOBALS['transients'][$k]=$v;}
function wp_generate_password($n,$special=false,$extra=false){return str_repeat('x',$n);}
function wp_remote_retrieve_response_code($r){return $r['code'];}
function wp_remote_retrieve_body($r){return $r['body']??'';}
class SBS_Crypto { static function decrypt($v){return $v;} }
class SBS_Finishing { static function error($c,$m,$s=400){return new WP_Error($c,$m);}}
function response($code,$value=array()){return array('code'=>$code,'body'=>json_encode($value));}
function wp_remote_request($url,$args){
    if(strpos($url,'generateIds')!==false)return response(200,array('ids'=>array('test-id')));
    if(strpos($url,'test-folder')!==false)return response(200,array('mimeType'=>'application/vnd.google-apps.folder','capabilities'=>array('canAddChildren'=>empty($GLOBALS['deny']))));
    if(($args['method']??'')==='POST' && strpos($url,'uploadType=multipart')!==false){$GLOBALS['uploads']++;$GLOBALS['stored']=true;return response(200);}
    if(strpos($url,'files/test-id?')!==false){if(empty($GLOBALS['stored']))return response(404);return response(200,array('id'=>'test-id','name'=>'preview.png','mimeType'=>'image/png','size'=>strlen($GLOBALS['bytes']),'md5Checksum'=>md5($GLOBALS['bytes']),'parents'=>array('test-folder')));}
    throw new Exception('Unexpected mocked request');
}
require dirname(__DIR__).'/includes/class-sbs-google-drive.php';
$GLOBALS['options']=array('sbs_v4_intake_folder'=>'test-folder','sbs_google_tokens'=>json_encode(array('refresh_token'=>'test','access_token'=>'test','expires_at'=>time()+3600)));
$GLOBALS['transients']=array(); $GLOBALS['uploads']=0; $GLOBALS['bytes']='test png bytes';
$path=tempnam(sys_get_temp_dir(),'v4drive');file_put_contents($path,$GLOBALS['bytes']);
try {
    $first=SBS_Google_Drive::save_v4_preview($path,'preview.png');
    if(is_wp_error($first)||empty($first['saved'])||$GLOBALS['uploads']!==1)throw new Exception('First upload was not verified');
    $again=SBS_Google_Drive::save_v4_preview($path,'preview.png');
    if(is_wp_error($again)||$GLOBALS['uploads']!==1)throw new Exception('Retry created another file');
    $GLOBALS['deny']=true;
    $denied=SBS_Google_Drive::save_v4_preview($path,'preview.png');
    if(!is_wp_error($denied)||$denied->code!=='mockup_drive_access')throw new Exception('Denied folder was not reported');
    echo "V4 Drive export verifies output, reuses retries and reports folder access errors.\n";
} finally { unlink($path); }
