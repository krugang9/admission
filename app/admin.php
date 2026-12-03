<?php
declare(strict_types=1);
function deleteApplicant(string $publicId,array $body):array {
    $actor=actor(true);
    limitRate('delete-applicant',8);
    $account=one('SELECT password_hash FROM users WHERE id=?',[(int)$actor['id']]);
    if(!$account||!password_verify(fieldString($body,'password',255,true),$account['password_hash']))fail(401,'CONFIRM_PASSWORD_FAILED','รหัสผ่านยืนยันไม่ถูกต้อง');
    $files=tx(function()use($publicId,$body,$actor){
        $app=findApp($publicId);
        $app=one('SELECT * FROM applications WHERE id=? FOR UPDATE',[(int)$app['id']]);
        if(!$app)fail(404,'NOT_FOUND');
        if((int)$app['version']!==intv($body,'version'))fail(409,'STALE_VERSION');
        if(one("SELECT id FROM jobs WHERE application_id=? AND state='RUNNING' AND lease_until>UTC_TIMESTAMP() FOR UPDATE",[(int)$app['id']]))fail(409,'APPLICATION_BUSY','กำลังสร้างไฟล์ใบสมัคร กรุณารอสักครู่แล้วลองลบอีกครั้ง');
        $files=rows('SELECT storage_key FROM documents WHERE application_id=? UNION SELECT storage_key FROM application_files WHERE application_id=? UNION SELECT storage_key FROM migration_files WHERE application_id=?',[$app['id'],$app['id'],$app['id']]);
        foreach(['migration_files','legacy_assets','verification_tokens','idempotency_keys','jobs','documents','application_files','status_history','application_contacts','application_education','application_addresses','application_profiles'] as $table)q("DELETE FROM $table WHERE application_id=?",[(int)$app['id']]);
        q('DELETE FROM applications WHERE id=?',[(int)$app['id']]);
        q('DELETE FROM applicants WHERE id=? AND NOT EXISTS (SELECT 1 FROM applications WHERE applicant_id=?)',[(int)$app['applicant_id'],(int)$app['applicant_id']]);
        audit((int)$actor['id'],'DELETE','application',(string)$app['id']);
        return $files;
    });
    $storage=realpath(ROOT.'/storage');
    foreach($files as $file){
        $key=$file['storage_key'];
        if(one('SELECT id FROM documents WHERE storage_key=? UNION SELECT id FROM application_files WHERE storage_key=? UNION SELECT id FROM migration_files WHERE storage_key=? LIMIT 1',[$key,$key,$key]))continue;
        $path=realpath(ROOT.'/storage/'.$key);
        if($storage&&$path&&str_starts_with(str_replace('\\','/',$path),str_replace('\\','/',$storage).'/')&&is_file($path)){
            if(!unlink($path))error_log('Applicant deletion: could not remove stored file');
        }
    }
    return ['deleted'=>true];
}
function setUserPassword(int $id,array $body):array {
    $actor=actor(true);
    $password=fieldString($body,'password',255,true);
    if(mb_strlen($password)<6)fail(422,'PASSWORD_MIN_6','รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร');
    return tx(function()use($id,$password,$actor){
        if(!one('SELECT id FROM users WHERE id=? FOR UPDATE',[$id]))fail(404,'USER_NOT_FOUND','ไม่พบบัญชีผู้ใช้');
        q('UPDATE users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_ARGON2ID),$id]);
        audit((int)$actor['id'],'RESET_PASSWORD','user',(string)$id);
        return ['saved'=>true];
    });
}
function adminList():array {[$limit,$offset,$page]=pagination();$where=['1=1'];$args=[];foreach(['year_id','round_id','grade','program_id'] as $k)if(isset($_GET[$k])){$where[]="a.$k=?";$args[]=intv($_GET,$k);}if(isset($_GET['status'])){$where[]='a.status=?';$args[]=fieldString($_GET,'status',20);}if(isset($_GET['q'])){$v=fieldString($_GET,'q',150);$where[]='(a.admission_code=? OR p.first_name LIKE ? OR p.last_name LIKE ?)';$args=[...$args,$v,$v.'%',$v.'%'];}$from=' FROM applications a JOIN application_profiles p ON p.application_id=a.id JOIN programs pr ON pr.id=a.program_id WHERE '.implode(' AND ',$where);return ['items'=>rows('SELECT LOWER(HEX(a.public_id)) public_id,a.admission_code,a.grade,a.status,a.version,a.created_at,p.prefix,p.first_name,p.last_name,pr.name program_name'.$from.' ORDER BY a.id DESC LIMIT ? OFFSET ?',[...$args,$limit,$offset]),'total'=>(int)one('SELECT COUNT(*) n'.$from,$args)['n'],'page'=>$page,'limit'=>$limit];}
function admissionReport(string $kind,bool $public=false):array {$year=isset($_GET['year_id'])&&!$public?intv($_GET,'year_id'):(int)one('SELECT active_year_id FROM system_state WHERE id=1')['active_year_id'];$cols=match($kind){'daily'=>"DATE(CONVERT_TZ(a.created_at,'+00:00','+07:00')) day",'programs'=>'a.program_id,p.name,a.grade','grades'=>'a.grade',default=>'a.grade,a.round_id,a.status'};return rows("SELECT $cols,COUNT(*) total FROM applications a JOIN programs p ON p.id=a.program_id WHERE a.year_id=? GROUP BY $cols ORDER BY $cols",[$year]);}
function createYear(array $b,int $actor):array {return tx(function()use($b,$actor){$year=intv($b,'year',2500,2700);q('INSERT INTO academic_years(year_be) VALUES(?)',[$year]);$id=(int)db()->lastInsertId();foreach([1,4] as $g)q('INSERT INTO year_grades(year_id,grade) VALUES(?,?)',[$id,$g]);foreach(['SPECIAL'=>'1','GENERAL'=>'2','OLD_M3'=>''] as $type=>$suffix){q('INSERT INTO rounds(year_id,type) VALUES(?,?)',[$id,$type]);$rid=(int)db()->lastInsertId();foreach($type==='OLD_M3'?[4]:[1,4] as $g){q('INSERT INTO round_grades(round_id,grade) VALUES(?,?)',[$rid,$g]);q('INSERT INTO pdf_template_assignments(round_id,grade,template_id,schedule) VALUES(?,?,1,?)',[$rid,$g,'{}']);}q('INSERT INTO number_sequences(year_id,prefix,round_id) VALUES(?,?,?)',[$id,substr((string)$year,-2).$suffix,$rid]);}audit($actor,'CREATE','year',(string)$id);return ['id'=>$id];});}
function setState(array $b,int $actor,bool $super):array {return tx(function()use($b,$actor,$super){$s=one('SELECT * FROM system_state WHERE id=1 FOR UPDATE');if(isset($b['year_id'])){if(!$super)fail(403,'FORBIDDEN');$y=intv($b,'year_id');if($s['active_year_id']&&(int)$s['active_year_id']!==$y)fail(409,'YEAR_TRANSITION_REQUIRED');if(!one('SELECT id FROM academic_years WHERE id=?',[$y]))fail(404,'YEAR_NOT_FOUND');q("UPDATE academic_years SET state='ACTIVE' WHERE id=?",[$y]);q('UPDATE system_state SET active_year_id=?,active_round_id=NULL WHERE id=1',[$y]);$s['active_year_id']=$y;}if(isset($b['round_id'])){$r=intv($b,'round_id');if(!one('SELECT id FROM rounds WHERE id=? AND year_id=?',[$r,$s['active_year_id']]))fail(422,'INVALID_ROUND');q('UPDATE system_state SET active_round_id=? WHERE id=1',[$r]);if(isset($b['round_open'])){if(!is_bool($b['round_open']))fail(422,'INVALID_BOOLEAN');q('UPDATE rounds SET is_open=? WHERE id=?',[(int)$b['round_open'],$r]);}}if(isset($b['grade'])){$g=intv($b,'grade');if(!in_array($g,[1,4])||!is_bool($b['grade_open']??null))fail(422,'INVALID_GRADE');q('UPDATE year_grades SET is_open=? WHERE year_id=? AND grade=?',[(int)$b['grade_open'],$s['active_year_id'],$g]);}audit($actor,'STATE','system','1');return admissionState();});}
function programSave(array $b,?int $id,int $actor):array {return tx(function()use($b,$id,$actor){$name=fieldString($b,'name',200,true);if($id){if(!one('SELECT id FROM programs WHERE id=?',[$id]))fail(404,'NOT_FOUND');q('UPDATE programs SET name=?,active=?,sort_order=? WHERE id=?',[$name,(int)($b['active']??true),intv($b+['sort_order'=>0],'sort_order',0,65535),$id]);}else{q('INSERT INTO programs(round_id,grade,name,sort_order) VALUES(?,?,?,?)',[intv($b,'round_id'),intv($b,'grade'),$name,intv($b+['sort_order'=>0],'sort_order',0,65535)]);$id=(int)db()->lastInsertId();}audit($actor,'SAVE','program',(string)$id);return ['id'=>$id];});}
function setTemplate(array $b,int $actor):array {
    $r=intv($b,'round_id');$g=intv($b,'grade');$t=intv($b,'template_id');$schedule=$b['schedule']??[];
    if(!is_array($schedule))fail(422,'INVALID_SCHEDULE');
    $clean=[];foreach(['submission','exam','announcement','reporting','enrollment'] as $k)$clean[$k]=fieldString($schedule,$k,300);
    return tx(function()use($r,$g,$t,$clean,$actor){
        if(!one('SELECT id FROM pdf_templates WHERE id=? AND active=1',[$t]))fail(422,'INVALID_TEMPLATE');
        if(!one('SELECT round_id FROM round_grades WHERE round_id=? AND grade=?',[$r,$g]))fail(422,'INVALID_GRADE');
        $previous=one('SELECT template_id,schedule FROM pdf_template_assignments WHERE round_id=? AND grade=? FOR UPDATE',[$r,$g]);
        $changed=!$previous||(int)$previous['template_id']!==$t||json_decode($previous['schedule'],true)!=$clean;
        q('INSERT INTO pdf_template_assignments(round_id,grade,template_id,schedule) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE template_id=VALUES(template_id),schedule=VALUES(schedule)',[$r,$g,$t,json_encode($clean,JSON_UNESCAPED_UNICODE)]);
        if($changed){
            q('UPDATE applications SET version=version+1 WHERE round_id=? AND grade=?',[$r,$g]);
            q("INSERT INTO jobs(application_id,document_version,kind,dedupe_key) SELECT id,version,'PDF',CONCAT('pdf:',id,':',version) FROM applications WHERE round_id=? AND grade=? ON DUPLICATE KEY UPDATE id=jobs.id",[$r,$g]);
        }
        audit($actor,'TEMPLATE_ASSIGN','round',(string)$r);return ['saved'=>true];
    });
}
