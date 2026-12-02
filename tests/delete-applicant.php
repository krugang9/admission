<?php
require __DIR__.'/../app/bootstrap.php';
require ROOT.'/app/admission.php';require ROOT.'/app/admin.php';
session_save_path(ROOT.'/storage/tmp');sessionStart();
$actorId=null;$appId=null;$personId=null;$messages=[];
function deletionAssert(bool $ok,string $label):void {global $messages;if(!$ok)throw new RuntimeException($label);$messages[]='PASS '.$label;}
function deletionError(callable $call,int $status,string $code):void {try{$call();throw new RuntimeException('Expected '.$code);}catch(ApiError $e){deletionAssert($e->status===$status&&$e->codeName===$code,$code);}}
try{
    q("INSERT INTO users(username,password_hash,role) VALUES(?,?,'ADMIN')",['delete-test-'.bin2hex(random_bytes(6)),password_hash('test123',PASSWORD_ARGON2ID)]);$actorId=(int)db()->lastInsertId();
    $source=one('SELECT * FROM applications LIMIT 1');if(!$source)throw new RuntimeException('Need one existing application for fixture configuration');
    q('INSERT INTO applicants(identity_lookup,identity_cipher) VALUES(?,?)',[random_bytes(32),enc('delete test')]);$personId=(int)db()->lastInsertId();
    $publicId=bin2hex(random_bytes(16));
    q('INSERT INTO applications(public_id,applicant_id,year_id,round_id,grade,program_id,admission_code,access_hash) VALUES(?,?,?,?,?,?,?,?)',[hex2bin($publicId),$personId,$source['year_id'],$source['round_id'],$source['grade'],$source['program_id'],'T'.bin2hex(random_bytes(4)),password_hash('test123',PASSWORD_ARGON2ID)]);$appId=(int)db()->lastInsertId();
    q('INSERT INTO application_profiles(application_id,prefix,first_name,last_name,birth_date) VALUES(?,?,?,?,?)',[$appId,'','Deletion','Test','2015-01-01']);
    q("INSERT INTO status_history(application_id,new_status) VALUES(?,'PENDING')",[$appId]);
    q("INSERT INTO verification_tokens(application_id,token_hash,scope,expires_at) VALUES(?,?,'QR_VERIFY',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY))",[$appId,random_bytes(32)]);
    $_SESSION=['uid'=>$actorId,'staff_last_activity'=>time()];
    deletionError(fn()=>deleteApplicant($publicId,['password'=>'test123','version'=>1]),403,'FORBIDDEN');
    q("UPDATE users SET role='SUPER_ADMIN' WHERE id=?",[$actorId]);
    deletionError(fn()=>deleteApplicant($publicId,['password'=>'wrong','version'=>1]),401,'CONFIRM_PASSWORD_FAILED');
    deletionError(fn()=>deleteApplicant($publicId,['password'=>'test123','version'=>2]),409,'STALE_VERSION');
    deletionAssert((bool)one('SELECT id FROM applications WHERE id=?',[$appId]),'rejected deletion preserves application');
    q("INSERT INTO jobs(application_id,document_version,kind,dedupe_key,state,lease_until) VALUES(?,1,'PDF',?,'RUNNING',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 5 MINUTE))",[$appId,'delete-test-'.bin2hex(random_bytes(8))]);
    deletionError(fn()=>deleteApplicant($publicId,['password'=>'test123','version'=>1]),409,'APPLICATION_BUSY');
    q("UPDATE jobs SET state='QUEUED' WHERE application_id=?",[$appId]);
    deletionAssert(deleteApplicant($publicId,['password'=>'test123','version'=>1])['deleted'],'confirmed superadmin deletion');
    foreach(['applications','application_profiles','status_history','jobs','verification_tokens'] as $table){$column=$table==='applications'?'id':'application_id';deletionAssert(!one("SELECT $column FROM $table WHERE $column=?",[$appId]),$table.' removed');}
    deletionAssert(!one('SELECT id FROM applicants WHERE id=?',[$personId]),'orphan identity removed');
    deletionAssert((bool)one("SELECT id FROM audit_logs WHERE actor_id=? AND action='DELETE' AND entity_type='application' AND entity_id=?",[$actorId,(string)$appId]),'deletion audited');
    deletionAssert((bool)one('SELECT id FROM applications WHERE id=?',[$source['id']]),'existing applicant preserved');
}finally{
    if($appId){foreach(['verification_tokens','jobs','status_history','application_profiles'] as $table)q("DELETE FROM $table WHERE application_id=?",[$appId]);q('DELETE FROM applications WHERE id=?',[$appId]);}
    if($personId)q('DELETE FROM applicants WHERE id=?',[$personId]);
    if($actorId){q('DELETE FROM audit_logs WHERE actor_id=?',[$actorId]);q('DELETE FROM users WHERE id=?',[$actorId]);}
    $_SESSION=[];
}
echo implode(PHP_EOL,$messages).PHP_EOL;
