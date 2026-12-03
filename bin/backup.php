<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require ROOT.'/app/extended.php';
if(PHP_SAPI!=='cli'||$argc!==3){fwrite(STDERR,"Usage: php bin/backup.php YEAR_ID SUPER_ADMIN_ID\n");exit(1);}
if(!class_exists(ZipArchive::class))throw new RuntimeException('PHP extension ext-zip is required');
umask(0077);$year=(int)$argv[1];$uid=(int)$argv[2];
if(!one("SELECT id FROM users WHERE id=? AND role='SUPER_ADMIN' AND active=1",[$uid])||!one('SELECT id FROM academic_years WHERE id=?',[$year]))exit(1);
$config=admissionEnv('MYSQL_DUMP_CONFIG');$binary=admissionEnv('MYSQL_DUMP_BIN','/usr/bin/mysqldump');$database=admissionEnv('MYSQL_DATABASE','admission');
if(!$config||!is_file($config)||((fileperms($config)&0077)!==0)||!is_executable($binary))throw new RuntimeException('Configure private mysqldump option file (0600)');
if(!preg_match('/^[a-zA-Z0-9_]+$/D',$database))throw new RuntimeException('Invalid database');
$key=privatePath('backups','zip');$target=ROOT.'/storage/'.$key;$tmp=ROOT.'/storage/tmp/backup-'.bin2hex(random_bytes(12));
if(!mkdir($tmp,0700,true)&&!is_dir($tmp))throw new RuntimeException('Cannot create backup staging');$sql=$tmp.'/database.sql';
q("INSERT INTO backup_runs(requested_by,year_id,state,storage_key) VALUES(?,?,'PENDING',?)",[$uid,$year,$key]);$id=(int)db()->lastInsertId();
try{
    $process=proc_open([$binary,'--defaults-extra-file='.$config,'--single-transaction','--quick','--routines','--triggers','--events','--no-tablespaces','--hex-blob','--default-character-set=utf8mb4','--',$database],[0=>['pipe','r'],1=>['file',$sql,'wb'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('Dump start failed');fclose($pipes[0]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);
    if(proc_close($process)!==0||!is_file($sql)||filesize($sql)===0)throw new RuntimeException('Database dump failed: '.mb_substr(trim($stderr),0,300));
    $zip=new ZipArchive();if($zip->open($target,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Cannot create backup archive');
    $password=admissionEnv('BACKUP_PASSPHRASE');if($password!=='')$zip->setPassword($password);
    $manifest=['format'=>'KNW_ADMISSION_BACKUP','version'=>'4.1','created_at'=>gmdate('c'),'year_id'=>$year,'database'=>$database,'encrypted'=>$password!=='','entries'=>[]];
    $add=function(string $path,string $name)use($zip,$password,&$manifest):void{
        if(!$zip->addFile($path,$name))throw new RuntimeException('Cannot add '.$name);
        if($password!==''&&!$zip->setEncryptionName($name,ZipArchive::EM_AES_256,$password))throw new RuntimeException('Cannot encrypt '.$name);
        $manifest['entries'][]=['name'=>$name,'size'=>filesize($path),'sha256'=>hash_file('sha256',$path)];
    };
    $add($sql,'database.sql');
    foreach([ROOT.'/storage'=>'files/storage',ROOT.'/resources/templates'=>'files/resources/templates'] as $base=>$prefix){
        if(!is_dir($base))continue;$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS));
        foreach($iterator as $file){if(!$file->isFile())continue;$real=$file->getPathname();$relative=ltrim(str_replace('\\','/',substr($real,strlen($base))),'/');
            if($base===ROOT.'/storage'&&(str_starts_with($relative,'backups/')||str_starts_with($relative,'tmp/')))continue;
            $add($real,$prefix.'/'.$relative);
        }
    }
    $manifestJson=json_encode($manifest,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
    $zip->addFromString('manifest.json',$manifestJson);if($password!==''&&!$zip->setEncryptionName('manifest.json',ZipArchive::EM_AES_256,$password))throw new RuntimeException('Cannot encrypt manifest');
    if(!$zip->close())throw new RuntimeException('Cannot finalize backup archive');
    $verify=new ZipArchive();if($verify->open($target)!==true)throw new RuntimeException('Cannot reopen backup');if($password!=='')$verify->setPassword($password);
    $saved=json_decode((string)$verify->getFromName('manifest.json'),true,512,JSON_THROW_ON_ERROR);$verified=0;
    foreach($saved['entries']??[] as $entry){$stream=$verify->getStream($entry['name']);if(!$stream)throw new RuntimeException('Missing backup entry '.$entry['name']);$hash=hash_init('sha256');hash_update_stream($hash,$stream);fclose($stream);if(!hash_equals($entry['sha256'],hash_final($hash)))throw new RuntimeException('Hash mismatch '.$entry['name']);$verified++;}
    $verify->close();$size=filesize($target);$sha=hash_file('sha256',$target,true);
    q("UPDATE backup_runs SET state='VERIFIED',sha256=?,file_count=?,size_bytes=?,verified_at=UTC_TIMESTAMP() WHERE id=?",[$sha,$verified,$size,$id]);audit($uid,'BACKUP_COMPLETE','backup',(string)$id);
    echo json_encode(['backup_id'=>$id,'state'=>'VERIFIED','storage_key'=>$key,'entries'=>$verified,'size_bytes'=>$size,'sha256'=>bin2hex($sha)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $error){@unlink($target);q("UPDATE backup_runs SET state='FAILED' WHERE id=?",[$id]);fwrite(STDERR,'Backup failed: '.$error->getMessage().PHP_EOL);exit(1);}finally{@unlink($sql);@rmdir($tmp);}
