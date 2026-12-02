<?php
require __DIR__.'/../app/bootstrap.php';
require ROOT.'/app/admin.php';
session_save_path(ROOT.'/storage/tmp');
sessionStart();
$ids=[];$checks=[];
function passwordAssert(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException($label);$checks[]='PASS '.$label;}
function passwordError(callable $call,int $status,string $code):void {
    try{$call();throw new RuntimeException('Expected '.$code);}catch(ApiError $error){passwordAssert($error->status===$status&&$error->codeName===$code,$code);}
}
try{
    $prefix='password-test-'.bin2hex(random_bytes(6));
    foreach(['SUPER_ADMIN','ADMIN'] as $role){
        q('INSERT INTO users(username,password_hash,role) VALUES(?,?,?)',[$prefix.$role,password_hash('original-password-123',PASSWORD_ARGON2ID),$role]);
        $ids[]=(int)db()->lastInsertId();
    }
    [$super,$admin]=$ids;
    $_SESSION=['uid'=>$admin,'staff_last_activity'=>time()];
    passwordError(fn()=>setUserPassword($super,['password'=>'new123']),403,'FORBIDDEN');
    $_SESSION=['uid'=>$super,'staff_last_activity'=>time()];
    passwordError(fn()=>setUserPassword($admin,['password'=>'short']),422,'PASSWORD_MIN_6');
    passwordError(fn()=>setUserPassword(PHP_INT_MAX,['password'=>'new123']),404,'USER_NOT_FOUND');
    passwordAssert(password_verify('original-password-123',one('SELECT password_hash FROM users WHERE id=?',[$admin])['password_hash']),'rejected changes preserve password');
    foreach([$admin,$super] as $target){
        passwordAssert(setUserPassword($target,['password'=>'new123'])['saved'],'superadmin resets account '.$target);
        $hash=one('SELECT password_hash FROM users WHERE id=?',[$target])['password_hash'];
        passwordAssert(password_verify('new123',$hash)&&!password_verify('original-password-123',$hash),'new password replaces old password');
        passwordAssert(password_get_info($hash)['algoName']==='argon2id','Argon2id stored');
        passwordAssert((bool)one("SELECT id FROM audit_logs WHERE actor_id=? AND action='RESET_PASSWORD' AND entity_type='user' AND entity_id=?",[$super,(string)$target]),'password change audited');
    }
    $_SESSION=[];
    passwordError(fn()=>setUserPassword($admin,['password'=>'new123']),401,'LOGIN_REQUIRED');
}finally{
    $_SESSION=[];
    foreach($ids as $id)q('DELETE FROM audit_logs WHERE actor_id=?',[$id]);
    foreach($ids as $id)q('DELETE FROM users WHERE id=?',[$id]);
}
echo implode(PHP_EOL,$checks).PHP_EOL;
