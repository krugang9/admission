<?php
declare(strict_types=1);
/** Year rollover retains all historical applications and starts with every round closed. */
function rollover(array $b,array $u):array {
 $target=intv($b,'year_id');$backup=intv($b,'backup_id');$password=fieldString($b,'password',255,true);
 if(($b['confirm']??'')!=='CHANGE YEAR')fail(422,'CONFIRM_REQUIRED');
 $account=one('SELECT password_hash FROM users WHERE id=? AND active=1',[$u['id']]);
 if(!$account||!password_verify($password,$account['password_hash']))fail(401,'LOGIN_FAILED');
 return tx(function()use($target,$backup,$u){
  $s=one('SELECT * FROM system_state WHERE id=1 FOR UPDATE');$from=(int)$s['active_year_id'];
  if(!$from||$from===$target||!$s['frozen'])fail(409,'FREEZE_AND_BACKUP_REQUIRED');
  $old=one('SELECT * FROM academic_years WHERE id=? FOR UPDATE',[$from]);
  $next=one('SELECT * FROM academic_years WHERE id=? FOR UPDATE',[$target]);
  if(!$next||$next['state']!=='DRAFT'||$next['year_be']<=$old['year_be'])fail(422,'INVALID_TARGET_YEAR');
  $bk=one("SELECT storage_key,sha256 FROM backup_runs WHERE id=? AND year_id=? AND state IN ('READY','VERIFIED') AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)",[$backup,$from]);
  if(!$bk||!preg_match('~^backups/[a-f0-9]{48}\.(zip|sql)$~D',$bk['storage_key']))fail(409,'BACKUP_REQUIRED');
  $f=ROOT.'/storage/'.$bk['storage_key'];if(!is_file($f)||!hash_equals($bk['sha256'],hash_file('sha256',$f,true)))fail(409,'BACKUP_INTEGRITY');
  if(one('SELECT id FROM applications WHERE year_id=? LIMIT 1',[$target]))fail(409,'TARGET_HAS_APPLICATIONS');
  $rounds=rows('SELECT id,type FROM rounds WHERE year_id=?',[$target]);if(count($rounds)!==3)fail(409,'TARGET_CONFIGURATION');
  foreach($rounds as $r){
   $previous=one('SELECT id FROM rounds WHERE year_id=? AND type=?',[$from,$r['type']]);
   if($previous)q('INSERT INTO programs(round_id,grade,name,active,sort_order) SELECT ?,grade,name,active,sort_order FROM programs WHERE round_id=? AND active=1 ON DUPLICATE KEY UPDATE id=id',[$r['id'],$previous['id']]);
  }
  q('UPDATE rounds SET is_open=0 WHERE year_id IN (?,?)',[$from,$target]);
  q('UPDATE year_grades SET is_open=0 WHERE year_id IN (?,?)',[$from,$target]);
  q("UPDATE academic_years SET state='ARCHIVED' WHERE id=?",[$from]);q("UPDATE academic_years SET state='ACTIVE' WHERE id=?",[$target]);
  q('UPDATE system_state SET active_year_id=?,active_round_id=NULL WHERE id=1',[$target]);
  q("INSERT INTO year_transition_requests(from_year_id,to_year_id,backup_id,requested_by,state,expires_at) VALUES(?,?,?,?,'CONFIRMED',UTC_TIMESTAMP())",[$from,$target,$backup,$u['id']]);
  audit((int)$u['id'],'YEAR_TRANSITION','year',(string)$target);return ['year_id'=>$target,'frozen'=>true];
 });
}
function productionRoutes(string $path,string $method):void {
 if($path==='/superadmin/year-transition/confirm'&&$method==='POST'){$u=actor(true);csrf();limitRate('year-transition',5);jsonOut(rollover(body(),$u));}
 if(preg_match('~^/admin/applications/([a-f0-9]{32})/documents$~i',$path,$m)&&$method==='GET'){actor();$a=findApp($m[1]);jsonOut(['documents'=>rows("SELECT id,kind,version,created_at FROM documents WHERE application_id=? AND (version=? OR kind='LEGACY_PDF') ORDER BY kind,version DESC",[$a['id'],$a['version']]),'job'=>one("SELECT state,attempts FROM jobs WHERE application_id=? AND document_version=? AND kind='PDF'",[$a['id'],$a['version']])]);}
}
