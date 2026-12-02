<?php
declare(strict_types=1);
const ROOT=__DIR__.'/..';
final class ApiError extends RuntimeException { public function __construct(public int $status,public string $codeName,string $message=''){parent::__construct($message?:$codeName);} }
function fail(int $status,string $code,string $message=''):never {throw new ApiError($status,$code,$message);}
function env(string $key,string $default=''):string {static $cfg=null; if($cfg===null){$cfg=is_file(ROOT.'/.env')?parse_ini_file(ROOT.'/.env',false,INI_SCANNER_RAW):[];if(!is_array($cfg))throw new RuntimeException('Invalid env');}$value=getenv($key);return (string)($value!==false?$value:($cfg[$key]??$default));}
function db():PDO {static $db; if(!$db){$db=new PDO(env('DB_DSN'),env('DB_USER'),env('DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec("SET time_zone = '+00:00'");}return $db;}
function q(string $sql,array $p=[]):PDOStatement {$s=db()->prepare($sql);foreach(array_values($p) as $i=>$v)$s->bindValue($i+1,$v,is_int($v)?PDO::PARAM_INT:($v===null?PDO::PARAM_NULL:PDO::PARAM_STR));$s->execute();return $s;}
function one(string $s,array $p=[]):?array {return q($s,$p)->fetch()?:null;}
function rows(string $s,array $p=[]):array{return q($s,$p)->fetchAll();}
function tx(callable $f):mixed {db()->beginTransaction();try{$r=$f();db()->commit();return $r;}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}}
function keyBytes():string {$k=env('APP_KEY');if(!preg_match('/^[a-f0-9]{64}$/i',$k))throw new RuntimeException('Configure APP_KEY');return hex2bin($k);}
function lookup(string $s):string{return hash_hmac('sha256','lookup:'.$s,keyBytes(),true);}
function enc(?string $s):?string {if($s===null||$s==='')return null;$n=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return $n.sodium_crypto_secretbox($s,$n,keyBytes());}
function dec(?string $s):?string {if($s===null)return null;$v=sodium_crypto_secretbox_open(substr($s,24),substr($s,0,24),keyBytes());if($v===false)throw new RuntimeException('Decryption failed');return $v;}
function body():array {$raw=file_get_contents('php://input',false,null,0,131073);if(strlen($raw)>131072)fail(413,'BODY_TOO_LARGE');try{$b=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(JsonException){fail(400,'INVALID_JSON');}if(!is_array($b))fail(400,'INVALID_BODY');return $b;}
function str(array $b,string $k,int $max=150,bool $required=false):string {$v=$b[$k]??'';if(!is_string($v)&&!is_int($v)&&!is_float($v))fail(422,'INVALID_FIELD',$k);$v=trim((string)$v);if(strlen($v)>$max*4||($required&&$v==='')||!preg_match('//u',$v)||(function_exists('mb_strlen')&&mb_strlen($v)>$max))fail(422,'INVALID_FIELD',$k);return $v;}
function validCitizenId(string $id):bool {if(!preg_match('/^[0-9]{13}$/D',$id)||$id==='0000000000000')return false;$sum=0;for($i=0;$i<12;$i++)$sum+=(int)$id[$i]*(13-$i);return ((11-($sum%11))%10)===(int)$id[12];}
function phoneValue(array $body,string $key):string {$phone=str($body,$key,20);if($phone!==''&&!preg_match('/^[0-9]+$/D',$phone))fail(422,'INVALID_PHONE','กรุณากรอกเบอร์โทรเป็นตัวเลขเท่านั้น');return $phone;}
function intv(array $b,string $k,int $min=1,int $max=PHP_INT_MAX):int {$v=filter_var($b[$k]??null,FILTER_VALIDATE_INT);if($v===false||$v<$min||$v>$max)fail(422,'INVALID_FIELD',$k);return $v;}
function dateValue(string $v):string {if(preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~',$v,$m)){$y=(int)$m[3];if($y>2400)$y-=543;$v=sprintf('%04d-%02d-%02d',$y,$m[2],$m[1]);} $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v||$v>gmdate('Y-m-d'))fail(422,'INVALID_BIRTH_DATE');return $v;}
function sessionStart():void {
    if(session_status()===PHP_SESSION_ACTIVE)return;
    ini_set('session.use_strict_mode','1');
    session_name('KNW_'.substr(hash('sha256',strtolower(str_replace('\\','/',realpath(ROOT)?:ROOT))),0,16));
    $script=str_replace('\\','/',$_SERVER['SCRIPT_NAME']??'');
    $base=preg_match('~/(?:public/)?api/index\.php$~',$script)?preg_replace('~/(?:public/)?api/index\.php$~','',$script):rtrim((string)parse_url(env('APP_URL'),PHP_URL_PATH),'/');
    session_set_cookie_params(['secure'=>env('COOKIE_SECURE','1')==='1','httponly'=>true,'samesite'=>'Strict','path'=>rtrim($base,'/').'/']);session_start();
}
function actor(bool $super=false):array {sessionStart();$id=$_SESSION['uid']??0;if($id&&time()-(int)($_SESSION['staff_last_activity']??time())>=1800){$_SESSION=[];session_regenerate_id(true);fail(401,'LOGIN_REQUIRED','หมดเวลาใช้งาน กรุณาเข้าสู่ระบบใหม่');}$u=one('SELECT id,username,role FROM users WHERE id=? AND active=1',[(int)$id]);if(!$u)fail(401,'LOGIN_REQUIRED');$_SESSION['staff_last_activity']=time();if($super&&$u['role']!=='SUPER_ADMIN')fail(403,'FORBIDDEN');return $u;}
function csrf():void {sessionStart();if(!isset($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??''))fail(403,'CSRF');}
function audit(?int $actor,string $action,string $type,string $id):void {q('INSERT INTO audit_logs(actor_id,action,entity_type,entity_id) VALUES(?,?,?,?)',[$actor,$action,$type,$id]);}
function limitRate(string $scope,int $max):void {$bucket=lookup($scope.':'.($_SERVER['REMOTE_ADDR']??'cli').':'.gmdate('YmdHi'));q('INSERT INTO rate_limits(bucket,hits,expires_at) VALUES(?,1,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 MINUTE)) ON DUPLICATE KEY UPDATE hits=hits+1',[$bucket]);if((int)one('SELECT hits FROM rate_limits WHERE bucket=?',[$bucket])['hits']>$max)fail(429,'RATE_LIMIT');}
function jsonOut(mixed $data,int $status=200):never {http_response_code($status);echo json_encode(['success'=>true,'data'=>$data],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
function pagination():array {$n=max(1,min(100,(int)($_GET['limit']??25)));$p=max(1,min(100000,(int)($_GET['page']??1)));return [$n,($p-1)*$n,$p];}
