<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
function removeRestoreStage(string $directory):void {if(!is_dir($directory))return;$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($iterator as $entry){if($entry->isDir())@rmdir($entry->getPathname());else @unlink($entry->getPathname());}@rmdir($directory);}
if(PHP_SAPI!=='cli'||$argc<2){fwrite(STDERR,"Usage: php bin/restore.php BACKUP.zip [--verify] [--apply --confirm=RESTORE]\n");exit(1);}
if(!class_exists(ZipArchive::class))throw new RuntimeException('PHP extension ext-zip is required');
umask(0077);$archive=realpath($argv[1]);$apply=in_array('--apply',$argv,true);$confirm='';foreach($argv as $arg)if(str_starts_with($arg,'--confirm='))$confirm=substr($arg,10);
if(!$archive||!is_file($archive))throw new RuntimeException('Backup archive not found');
$zip=new ZipArchive();if($zip->open($archive)!==true)throw new RuntimeException('Cannot open backup');$password=admissionEnv('BACKUP_PASSPHRASE');if($password!=='')$zip->setPassword($password);
$manifest=json_decode((string)$zip->getFromName('manifest.json'),true,512,JSON_THROW_ON_ERROR);
if(($manifest['format']??'')!=='KNW_ADMISSION_BACKUP'||($manifest['version']??'')!=='4.1')throw new RuntimeException('Unsupported backup format');
$entries=$manifest['entries']??null;if(!is_array($entries)||!$entries||count($entries)>100000)throw new RuntimeException('Invalid backup entry count');
$seen=[];$declaredBytes=0;$hasDatabase=false;foreach($entries as $entry){$name=(string)($entry['name']??'');$size=filter_var($entry['size']??null,FILTER_VALIDATE_INT);if($name===''||isset($seen[$name])||$size===false||$size<0||$size>5*1024*1024*1024)throw new RuntimeException('Invalid backup manifest entry');$seen[$name]=true;$declaredBytes+=$size;if($declaredBytes>50*1024*1024*1024)throw new RuntimeException('Backup exceeds restore size limit');if($name==='database.sql')$hasDatabase=true;}if(!$hasDatabase)throw new RuntimeException('Backup has no database.sql');
$stage=ROOT.'/restore-staging-'.bin2hex(random_bytes(12));if(!mkdir($stage,0700,true)&&!is_dir($stage))throw new RuntimeException('Cannot create restore staging');
try{
    foreach($entries as $entry){$name=(string)$entry['name'];if(!preg_match('~^(database\.sql|files/(storage|resources/templates)/[A-Za-z0-9._/-]+)$~D',$name)||str_contains($name,'../'))throw new RuntimeException('Unsafe backup entry');
        $source=$zip->getStream($name);if(!$source)throw new RuntimeException('Missing '.$name);$dest=$stage.'/'.$name;$dir=dirname($dest);if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Cannot create restore directory');$out=fopen($dest,'xb');if(!$out)throw new RuntimeException('Cannot stage '.$name);stream_copy_to_stream($source,$out);fclose($source);fclose($out);
        if((int)$entry['size']!==filesize($dest)||!hash_equals((string)$entry['sha256'],hash_file('sha256',$dest)))throw new RuntimeException('Backup verification failed for '.$name);
    }
    echo 'Verification passed: '.count($manifest['entries']).' entries'.PHP_EOL;
    if(!$apply)exit(0);
    if($confirm!=='RESTORE')throw new RuntimeException('Use --confirm=RESTORE with --apply');
    if(!is_file(ROOT.'/storage/maintenance.lock'))throw new RuntimeException('Create storage/maintenance.lock after stopping web writes and workers');
    $mysql=admissionEnv('MYSQL_BIN','/usr/bin/mysql');$config=admissionEnv('MYSQL_DUMP_CONFIG');$database=admissionEnv('MYSQL_DATABASE','admission');
    if(!$config||!is_file($config)||((fileperms($config)&0077)!==0)||!is_executable($mysql)||!preg_match('/^[A-Za-z0-9_]+$/D',$database))throw new RuntimeException('Configure MYSQL_BIN, MYSQL_DUMP_CONFIG and MYSQL_DATABASE');
    $input=fopen($stage.'/database.sql','rb');$process=proc_open([$mysql,'--defaults-extra-file='.$config,'--default-character-set=utf8mb4','--',$database],[0=>$input,1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($process))throw new RuntimeException('Cannot start mysql restore');$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);fclose($input);if(proc_close($process)!==0)throw new RuntimeException('Database restore failed: '.mb_substr(trim($stderr?:$stdout),0,500));
    if(!copy($archive,$stage.'/source-backup.zip'))throw new RuntimeException('Cannot stage source backup');
    $stamp=gmdate('YmdHis');$saved=ROOT.'/storage_before_restore_'.$stamp;if(!rename(ROOT.'/storage',$saved))throw new RuntimeException('Cannot preserve current storage');
    if(!mkdir(ROOT.'/storage',0700,true))throw new RuntimeException('Cannot create restored storage');
    $restoreRoot=$stage.'/files/storage';if(is_dir($restoreRoot)){
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($restoreRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
        foreach($it as $file){$rel=substr($file->getPathname(),strlen($restoreRoot)+1);$dest=ROOT.'/storage/'.$rel;if($file->isDir()){if(!is_dir($dest))mkdir($dest,0700,true);}else copy($file->getPathname(),$dest);}
    }
    mkdir(ROOT.'/storage/backups',0700,true);copy($stage.'/source-backup.zip',ROOT.'/storage/backups/'.basename($archive));
    $resources=$stage.'/files/resources/templates';if(is_dir($resources)){
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($resources,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
        foreach($it as $file){$rel=substr($file->getPathname(),strlen($resources)+1);$dest=ROOT.'/resources/templates/'.$rel;if($file->isDir()){if(!is_dir($dest))mkdir($dest,0750,true);}else copy($file->getPathname(),$dest);}
    }
    echo 'Restore completed. Previous storage retained at '.$saved.PHP_EOL;
}finally{$zip->close();removeRestoreStage($stage);}
