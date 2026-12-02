<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';require ROOT.'/app/admission.php';require ROOT.'/app/migration.php';
if(PHP_SAPI!=='cli'||$argc<3){fwrite(STDERR,"Usage: php bin/import-legacy.php data.csv 2570 [--apply]\n");exit(1);}
umask(0077);$year=(int)$argv[2];$apply=in_array('--apply',$argv,true);$file=fopen($argv[1],'rb');if(!$file)exit(1);
$header=fgetcsv($file,0,',','"','');assertLegacyHeader($header?:[]);$line=1;$ok=0;$bad=0;$duplicates=0;$seen=[];
while(($row=fgetcsv($file,0,',','"',''))!==false){$line++;if(count(array_filter($row,fn($value)=>trim((string)$value)!==''))===0)continue;
    try{$national=trim((string)($row[7]??''));$code=trim((string)($row[2]??''));if(isset($seen['i'.$national])||isset($seen['c'.$code]))fail(409,'DUPLICATE_CSV');$seen['i'.$national]=$seen['c'.$code]=true;
        $result=importLegacyRow($row,$year,$apply);if($result['duplicate']??false)$duplicates++;else $ok++;
    }catch(Throwable $error){$bad++;fwrite(STDERR,'Row '.$line.': '.($error instanceof ApiError?$error->codeName:$error->getMessage()).PHP_EOL);}
}
fclose($file);echo json_encode(['mode'=>$apply?'apply':'dry-run','ok'=>$ok,'duplicates'=>$duplicates,'failed'=>$bad],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;exit($bad?1:0);
