<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require ROOT.'/app/admission.php';
require ROOT.'/app/extended.php';
require ROOT.'/app/migration.php';

if(PHP_SAPI!=='cli')exit(1);
umask(0077);
$options=getopt('',[
    'spreadsheet-id:','year:','service-account:','range::','apply','download-files','start-row::','limit::','resume-id::','help'
]);
if(isset($options['help'])||empty($options['spreadsheet-id'])||empty($options['year'])||empty($options['service-account'])){
    fwrite(STDERR,"Usage: php bin/migrate-google-drive.php --spreadsheet-id=ID --year=2570 --service-account=/secure/google.json [--apply] [--download-files] [--range=data!A1:AW] [--start-row=2] [--limit=100] [--resume-id=ID]\n");exit(1);
}
$spreadsheet=(string)$options['spreadsheet-id'];$year=(int)$options['year'];$range=(string)($options['range']??'data!A1:AW');
$apply=array_key_exists('apply',$options);$download=$apply&&array_key_exists('download-files',$options);$start=max(2,(int)($options['start-row']??2));$limit=max(0,(int)($options['limit']??0));
$token=googleServiceToken((string)$options['service-account']);$values=googleSheetValues($spreadsheet,$range,$token);
if(!$values)throw new RuntimeException('Google Sheet returned no rows');assertLegacyHeader(array_pad($values[0],49,''));
$runId=(int)($options['resume-id']??0);$baseProcessed=0;$baseFailed=0;
if($runId){$run=one('SELECT * FROM migration_runs WHERE id=? AND spreadsheet_id=?',[$runId,$spreadsheet]);if(!$run)throw new RuntimeException('Resume run not found');$start=max($start,(int)$run['last_row']+1);$baseProcessed=(int)$run['processed_rows'];$baseFailed=(int)$run['failed_rows'];q("UPDATE migration_runs SET state='RUNNING',finished_at=NULL WHERE id=?",[$runId]);}
else{q("INSERT INTO migration_runs(source_type,spreadsheet_id,state,total_rows,last_row) VALUES('GOOGLE_SHEETS',?,'RUNNING',?,1)",[$spreadsheet,max(0,count($values)-1)]);$runId=(int)db()->lastInsertId();}
$ok=0;$failed=0;$duplicates=0;$seen=[];$processed=0;$lastRow=min(count($values),$start-1);
for($index=1;$index<min(count($values),$start-1);$index++){$prior=array_pad($values[$index]??[],49,'');$national=trim((string)$prior[7]);$code=trim((string)$prior[2]);if($national!=='')$seen['i'.$national]=true;if($code!=='')$seen['c'.$code]=true;}
try{
    for($index=$start-1;$index<count($values);$index++){
        if($limit&&$processed>=$limit)break;$rowNumber=$index+1;$lastRow=$rowNumber;$row=array_pad($values[$index]??[],49,'');$processed++;
        if(count(array_filter($row,fn($v)=>trim((string)$v)!==''))===0)continue;
        try{
            $national=trim((string)$row[7]);$code=trim((string)$row[2]);if(isset($seen['i'.$national])||isset($seen['c'.$code]))fail(409,'DUPLICATE_SHEET_ROW');$seen['i'.$national]=$seen['c'.$code]=true;
            $result=importLegacyRow($row,$year,$apply);if($result['duplicate']??false)$duplicates++;else $ok++;
            if($download&&($result['id']??0))migrateGoogleRowFiles($runId,(int)$result['id'],$row,$token);
        }catch(Throwable $error){$failed++;fwrite(STDERR,'Row '.$rowNumber.': '.($error instanceof ApiError?$error->codeName:$error->getMessage()).PHP_EOL);}
        if($processed%25===0)q('UPDATE migration_runs SET processed_rows=?,failed_rows=?,last_row=? WHERE id=?',[$baseProcessed+$ok+$duplicates,$baseFailed+$failed,$rowNumber,$runId]);
    }
    $partial=$lastRow<count($values);$state=$partial?'RUNNING':(($baseFailed+$failed)?'COMPLETED_WITH_ERRORS':'COMPLETED');$finished=$partial?null:gmdate('Y-m-d H:i:s');
    q('UPDATE migration_runs SET state=?,processed_rows=?,failed_rows=?,last_row=?,finished_at=? WHERE id=?',[$state,$baseProcessed+$ok+$duplicates,$baseFailed+$failed,$lastRow,$finished,$runId]);
    echo json_encode(['run_id'=>$runId,'state'=>$state,'mode'=>$apply?'apply':'dry-run','files'=>$download,'imported'=>$ok,'duplicates'=>$duplicates,'failed'=>$failed,'last_row'=>$lastRow],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    exit($failed?2:0);
}catch(Throwable $error){q("UPDATE migration_runs SET state='FAILED',finished_at=UTC_TIMESTAMP() WHERE id=?",[$runId]);throw $error;}
