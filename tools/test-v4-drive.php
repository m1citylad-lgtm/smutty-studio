<?php
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
class WP_Error { public $code; public $message; function __construct($c,$m,$d=null){$this->code=$c;$this->message=$m;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_json_encode($v){return json_encode($v);}
function get_option($k,$d=null){return $GLOBALS['options'][$k]??$d;}
function add_option($k,$v,$x='',$a='yes'){if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;}
function update_option($k,$v,$a=false){$GLOBALS['options'][$k]=$v;return true;}
class SBS_Auth {static $privileged=false; static function is_authenticated(){return true;} static function is_update_authenticated(){return self::$privileged;}}
function is_ssl(){return true;}
class FixtureResponse {public $data;public $headers=array();function __construct($data){$this->data=$data;}function header($key,$value){$this->headers[$key]=$value;}}
function rest_ensure_response($data){return new FixtureResponse($data);}
function rest_url($path){return 'https://studio.test/wp-json/'.$path;}
class SBS_REST { const NS='smutty-bear/v1'; }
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
    if(strpos($url,'1_hOrq7rpnZHn5T2-eGWDNiT4hXNguRRV')!==false)return response(200,array('mimeType'=>'application/vnd.google-apps.folder','capabilities'=>array('canAddChildren'=>true)));
    if(strpos($url,'1TYZWbDSIGtYmjELVJWkKtZ96SybZ-8fz')!==false)return response(200,array('id'=>'1TYZWbDSIGtYmjELVJWkKtZ96SybZ-8fz','mimeType'=>'application/vnd.google-apps.folder','capabilities'=>array('canAddChildren'=>empty($GLOBALS['deny']))));
    if(($args['method']??'')==='POST' && strpos($url,'uploadType=multipart')!==false){$GLOBALS['uploads']++;$GLOBALS['stored']=true;return response(200);}
    if(strpos($url,'files/test-id?')!==false){if(empty($GLOBALS['stored']))return response(404);return response(200,array('id'=>'test-id','name'=>'preview.png','mimeType'=>'image/png','size'=>strlen($GLOBALS['bytes']),'md5Checksum'=>md5($GLOBALS['bytes']),'parents'=>array('1TYZWbDSIGtYmjELVJWkKtZ96SybZ-8fz')));}
    throw new Exception('Unexpected mocked request');
}
require dirname(__DIR__).'/includes/class-sbs-google-drive.php';
$GLOBALS['options']=array('sbs_v4_intake_folder'=>'1TYZWbDSIGtYmjELVJWkKtZ96SybZ-8fz','sbs_google_tokens'=>json_encode(array('refresh_token'=>'test','access_token'=>'test','expires_at'=>time()+3600)));
$GLOBALS['transients']=array(); $GLOBALS['uploads']=0; $GLOBALS['bytes']='test png bytes';
$path=tempnam(sys_get_temp_dir(),'v4drive');file_put_contents($path,$GLOBALS['bytes']);
try {
    $missing=SBS_Google_Drive::v4_connection_check();
    if($missing['configured']||$missing['intake_writable'])throw new Exception('Missing configuration not reported');
    $GLOBALS['options']['sbs_google_client_id']='fixture.apps.googleusercontent.com';
    $GLOBALS['options']['sbs_google_client_secret']='fixture-secret';
    if(!is_wp_error(SBS_Google_Drive::v4_picker_session()))throw new Exception('Unprivileged Picker token exposed');
    SBS_Auth::$privileged=true;
    if(!is_wp_error(SBS_Google_Drive::v4_picker_session()))throw new Exception('Wrong Cloud project accepted');
    $GLOBALS['options']['sbs_google_client_id']='1046651834062-fixture.apps.googleusercontent.com';
    $picker=SBS_Google_Drive::v4_picker_session();
    if(is_wp_error($picker)||$picker->data!==array('access_token'=>'test','app_id'=>'1046651834062','folder_id'=>SBS_Google_Drive::V4_INTAKE_FOLDER))throw new Exception('Picker response contains wrong data');
    if(strpos($picker->headers['Cache-Control']??'','no-store')===false)throw new Exception('Picker token cache allowed');
    if(strpos(json_encode($picker),'fixture-secret')!==false||isset($picker->data['refresh_token']))throw new Exception('Long-lived credentials exposed');
    $ready=SBS_Google_Drive::v4_connection_check();
    if(!$ready['configured']||!$ready['connected']||!$ready['intake_writable']||!$ready['archive_writable'])throw new Exception('Existing connection not verified');
    if(strpos(json_encode($ready),'fixture-secret')!==false)throw new Exception('Secret exposed');
    $request=new class { function get_param($name){return '../invalid';} };
    if(!is_wp_error(SBS_Google_Drive::v4_set_intake($request)))throw new Exception('Invalid destination accepted');
    if(get_option('sbs_v4_intake_folder')!=='1TYZWbDSIGtYmjELVJWkKtZ96SybZ-8fz')throw new Exception('Invalid request changed destination');
    $wrong=new class {function get_param($name){return 'other-valid-folder';}};
    if(!is_wp_error(SBS_Google_Drive::v4_set_intake($wrong)))throw new Exception('Different folder accepted');
    $GLOBALS['options']['sbs_v4_intake_folder']='legacy-wrong-folder';
    if(SBS_Google_Drive::v4_connection_check()['intake_folder']!==SBS_Google_Drive::V4_INTAKE_FOLDER)throw new Exception('Legacy option redirected export');
    $first=SBS_Google_Drive::save_v4_preview($path,'preview.png');
    if(is_wp_error($first)||empty($first['saved'])||$GLOBALS['uploads']!==1)throw new Exception('First upload was not verified');
    $again=SBS_Google_Drive::save_v4_preview($path,'preview.png');
    if(is_wp_error($again)||$GLOBALS['uploads']!==1)throw new Exception('Retry created another file');
    $GLOBALS['deny']=true;
    $check=SBS_Google_Drive::v4_connection_check();
    if($check['intake_writable']||!$check['archive_writable'])throw new Exception('Folder denial not distinguished from archive access');
    $denied=SBS_Google_Drive::save_v4_preview($path,'preview.png');
    if(!is_wp_error($denied)||$denied->code!=='mockup_drive_access')throw new Exception('Denied folder was not reported');
    echo "V4 Drive export verifies output, reuses retries and reports folder access errors.\n";
} finally { unlink($path); }
