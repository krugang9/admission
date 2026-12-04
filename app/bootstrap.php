<?php
declare(strict_types=1);
const ROOT=__DIR__.'/..';
require_once __DIR__.'/Exceptions/ApiError.php';
if(!class_exists('ApiError',false))class_alias(\App\Exceptions\ApiError::class,'ApiError');
function fail(int $status,string $code,string $message=''):never {throw new ApiError($status,$code,$message);}
function admissionEnv(string $key,string $default=''):string {if(defined('KNW_LARAVEL')){if($key==='APP_KEY')return (string)config('admission.data_key',$default);if($key==='APP_URL')return (string)config('app.url',$default);$map=['BACKUP_PASSPHRASE'=>'backup_passphrase','MYSQL_DUMP_CONFIG'=>'mysql_dump_config','MYSQL_DUMP_BIN'=>'mysql_dump_bin','MYSQL_BIN'=>'mysql_bin','MYSQL_DATABASE'=>'mysql_database'];if(isset($map[$key]))return (string)config('admission.'.$map[$key],$default);}static $cfg=null;if($cfg===null){$cfg=is_file(ROOT.'/.env')?parse_ini_file(ROOT.'/.env',false,INI_SCANNER_RAW):[];if(!is_array($cfg))throw new RuntimeException('Invalid env');}$value=getenv($key);return (string)($value!==false?$value:($cfg[$key]??$default));}
function db():PDO {if(defined('KNW_LARAVEL')){$pdo=\Illuminate\Support\Facades\DB::connection()->getPdo();$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);return $pdo;}static $db;if(!$db){$parts=[];foreach(explode(';',preg_replace('/^mysql:/','',admissionEnv('DB_DSN'))) as $part)if(str_contains($part,'=')){[$key,$value]=explode('=',$part,2);$parts[$key]=$value;}$dsn='mysql:host='.admissionEnv('DB_HOST',$parts['host']??'127.0.0.1').';port='.admissionEnv('DB_PORT',$parts['port']??'3306').';dbname='.admissionEnv('DB_DATABASE',$parts['dbname']??'admission').';charset=utf8mb4';$socket=admissionEnv('DB_SOCKET',$parts['unix_socket']??'');if($socket!=='')$dsn.=';unix_socket='.$socket;$db=new PDO($dsn,admissionEnv('DB_USERNAME',admissionEnv('DB_USER','root')),admissionEnv('DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec("SET time_zone = '+00:00'");}return $db;}
function databaseFailureContext(PDOException $error,string $sql):string {
    $info=$error->errorInfo??[];
    $state=(string)($info[0]??$error->getCode());
    $state=preg_match('/^[A-Z0-9]{5}$/D',$state)?$state:'unknown';
    $driver=isset($info[1])&&is_numeric($info[1])?(string)(int)$info[1]:'unknown';
    preg_match('/^\s*([A-Z]+)/i',$sql,$operation);
    preg_match_all('/\b(?:FROM|JOIN|INTO|UPDATE)\s+`?([a-z_][a-z0-9_]*)`?/i',$sql,$tables);
    $context='DB failure SQLSTATE '.$state.' driver='.$driver.' operation='.strtoupper($operation[1]??'unknown').' tables='.implode(',',array_unique($tables[1]));
    // Only schema identifiers are useful here; messages may contain applicant values.
    if(in_array((int)($info[1]??0),[1054,1146],true)&&preg_match("/(?:Unknown column|Table) '([a-zA-Z0-9_.]+)'/",(string)($info[2]??''),$identifier))$context.=' identifier='.$identifier[1];
    return $context;
}
function q(string $sql,array $p=[]):PDOStatement {try{$s=db()->prepare($sql);foreach(array_values($p) as $i=>$v)$s->bindValue($i+1,$v,is_int($v)?PDO::PARAM_INT:($v===null?PDO::PARAM_NULL:PDO::PARAM_STR));$s->execute();return $s;}catch(PDOException $error){error_log(databaseFailureContext($error,$sql));throw $error;}}
function one(string $s,array $p=[]):?array {return q($s,$p)->fetch()?:null;}
function rows(string $s,array $p=[]):array{return q($s,$p)->fetchAll();}
function tx(callable $f):mixed {if(defined('KNW_LARAVEL'))return \Illuminate\Support\Facades\DB::transaction($f,3);db()->beginTransaction();try{$r=$f();db()->commit();return $r;}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}}
function keyBytes():string {$k=defined('KNW_LARAVEL')?(string)config('admission.data_key'):(admissionEnv('APP_DATA_KEY')?:admissionEnv('APP_KEY'));if(preg_match('/^[a-f0-9]{64}$/i',$k))return hex2bin($k);if(str_starts_with($k,'base64:')){$bytes=base64_decode(substr($k,7),true);if($bytes!==false&&strlen($bytes)===32)return $bytes;}throw new RuntimeException('Configure the original APP_DATA_KEY or APP_KEY');}
function lookup(string $s):string{return hash_hmac('sha256','lookup:'.$s,keyBytes(),true);}
function enc(?string $s):?string {if($s===null||$s==='')return null;$n=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return $n.sodium_crypto_secretbox($s,$n,keyBytes());}
function dec(?string $s):?string {if($s===null)return null;$v=sodium_crypto_secretbox_open(substr($s,24),substr($s,0,24),keyBytes());if($v===false)throw new RuntimeException('Decryption failed');return $v;}
function body():array {if(defined('KNW_LARAVEL')){if(strlen(request()->getContent())>131072)fail(413,'BODY_TOO_LARGE');return request()->isJson()?request()->json()->all():request()->except(['_token']);}$raw=file_get_contents('php://input',false,null,0,131073);if(strlen($raw)>131072)fail(413,'BODY_TOO_LARGE');try{$b=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(JsonException){fail(400,'INVALID_JSON');}if(!is_array($b))fail(400,'INVALID_BODY');return $b;}
function fieldString(array $b,string $k,int $max=150,bool $required=false):string {$v=$b[$k]??'';if(!is_string($v)&&!is_int($v)&&!is_float($v))fail(422,'INVALID_FIELD',$k);$v=trim((string)$v);if(strlen($v)>$max*4||($required&&$v==='')||!preg_match('//u',$v)||(function_exists('mb_strlen')&&mb_strlen($v)>$max))fail(422,'INVALID_FIELD',$k);return $v;}
function validCitizenId(string $id):bool {if(!preg_match('/^[0-9]{13}$/D',$id)||$id==='0000000000000')return false;$sum=0;for($i=0;$i<12;$i++)$sum+=(int)$id[$i]*(13-$i);return ((11-($sum%11))%10)===(int)$id[12];}
function phoneValue(array $body,string $key):string {$phone=fieldString($body,$key,20);if($phone!==''&&!preg_match('/^[0-9]+$/D',$phone))fail(422,'INVALID_PHONE','กรุณากรอกเบอร์โทรเป็นตัวเลขเท่านั้น');return $phone;}
function intv(array $b,string $k,int $min=1,int $max=PHP_INT_MAX):int {$v=filter_var($b[$k]??null,FILTER_VALIDATE_INT);if($v===false||$v<$min||$v>$max)fail(422,'INVALID_FIELD',$k);return $v;}
/** Never bind Thai name searches to the ASCII admission_code column. */
function applicantSearchPredicate(string $query,bool $contains=false,bool $fullName=false,bool $partialCode=false):array {
    $escaped=str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$query);
    $pattern=($contains?'%':'').$escaped.'%';
    $parts=['p.first_name LIKE ?','p.last_name LIKE ?'];$args=[$pattern,$pattern];
    if($fullName){$parts[]="CONCAT(p.prefix,p.first_name,' ',p.last_name) LIKE ?";$args[]=$pattern;}
    if(preg_match('/^[0-9]{1,10}$/D',$query)){$parts[]=$partialCode?'a.admission_code LIKE ?':'a.admission_code=?';$args[]=$partialCode?$pattern:$query;}
    return ['('.implode(' OR ',$parts).')',$args];
}
function dateValue(string $v):string {if(preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~',$v,$m)){$y=(int)$m[3];if($y>2400)$y-=543;$v=sprintf('%04d-%02d-%02d',$y,$m[2],$m[1]);} $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d||$d->format('Y-m-d')!==$v||$v>gmdate('Y-m-d'))fail(422,'INVALID_BIRTH_DATE');return $v;}
function sessionStart():void {
    if(defined('KNW_LARAVEL'))return;
    if(session_status()===PHP_SESSION_ACTIVE)return;
    ini_set('session.use_strict_mode','1');
    session_name('KNW_'.substr(hash('sha256',strtolower(str_replace('\\','/',realpath(ROOT)?:ROOT))),0,16));
    $script=str_replace('\\','/',$_SERVER['SCRIPT_NAME']??'');
    $base=preg_match('~/(?:public/)?api/index\.php$~',$script)?preg_replace('~/(?:public/)?api/index\.php$~','',$script):rtrim((string)parse_url(admissionEnv('APP_URL'),PHP_URL_PATH),'/');
    session_set_cookie_params(['secure'=>admissionEnv('COOKIE_SECURE','1')==='1','httponly'=>true,'samesite'=>'Strict','path'=>rtrim($base,'/').'/']);session_start();
}
function admissionRegenerateSession(bool $delete=true):void {if(defined('KNW_LARAVEL')){request()->session()->migrate($delete);return;}session_regenerate_id($delete);}
function admissionDestroySession():void {if(defined('KNW_LARAVEL')){request()->session()->invalidate();request()->session()->regenerateToken();return;}session_destroy();}
function admissionCloseSession():void {if(!defined('KNW_LARAVEL')&&session_status()===PHP_SESSION_ACTIVE)session_write_close();}
function actor(bool $super=false):array {sessionStart();$id=$_SESSION['uid']??0;if($id&&time()-(int)($_SESSION['staff_last_activity']??time())>=1800){$_SESSION=[];admissionRegenerateSession(true);fail(401,'LOGIN_REQUIRED','หมดเวลาใช้งาน กรุณาเข้าสู่ระบบใหม่');}$u=one('SELECT id,username,role FROM users WHERE id=? AND active=1',[(int)$id]);if(!$u)fail(401,'LOGIN_REQUIRED');$_SESSION['staff_last_activity']=time();if($super&&$u['role']!=='SUPER_ADMIN')fail(403,'FORBIDDEN');return $u;}
function csrf():void {if(defined('KNW_LARAVEL'))return;sessionStart();if(!isset($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??''))fail(403,'CSRF');}
function audit(?int $actor,string $action,string $type,string $id):void {q('INSERT INTO audit_logs(actor_id,action,entity_type,entity_id) VALUES(?,?,?,?)',[$actor,$action,$type,$id]);}
function limitRate(string $scope,int $max):void {$bucket=lookup($scope.':'.($_SERVER['REMOTE_ADDR']??'cli').':'.gmdate('YmdHi'));q('INSERT INTO rate_limits(bucket,hits,expires_at) VALUES(?,1,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 MINUTE)) ON DUPLICATE KEY UPDATE hits=hits+1',[$bucket]);if((int)one('SELECT hits FROM rate_limits WHERE bucket=?',[$bucket])['hits']>$max)fail(429,'RATE_LIMIT');}
function jsonOut(mixed $data,int $status=200):never {if(defined('KNW_LARAVEL'))throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(['success'=>true,'data'=>$data],$status,[],JSON_UNESCAPED_UNICODE));http_response_code($status);echo json_encode(['success'=>true,'data'=>$data],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
function admissionFileResponse(string $file,string $mime,string $name='',bool $inline=false):never {if(defined('KNW_LARAVEL')){$response=response()->file($file,['Content-Type'=>$mime,'Cache-Control'=>'private, no-store','Content-Security-Policy'=>"default-src 'none'; frame-ancestors 'self'"]);if($name!=='')$response->setContentDisposition($inline?'inline':'attachment',$name);throw new \Illuminate\Http\Exceptions\HttpResponseException($response);}header('Content-Type: '.$mime);if($name!=='')header('Content-Disposition: '.($inline?'inline':'attachment').'; filename="'.$name.'"');readfile($file);exit;}
function pagination():array {$n=max(1,min(100,(int)($_GET['limit']??25)));$p=max(1,min(100000,(int)($_GET['page']??1)));return [$n,($p-1)*$n,$p];}
