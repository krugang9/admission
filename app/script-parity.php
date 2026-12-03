<?php
declare(strict_types=1);
require_once ROOT.'/app/migration.php';

function scriptYear():int {return isset($_GET['year_id'])?intv($_GET,'year_id'):(int)one('SELECT active_year_id FROM system_state WHERE id=1')['active_year_id'];}
function scriptDaily(int $year):array {
    return rows("SELECT DATE(CONVERT_TZ(created_at,'+00:00','+07:00')) day,SUM(grade=1) m1,SUM(grade=4) m4,COUNT(*) total FROM applications WHERE year_id=? GROUP BY day ORDER BY day DESC",[$year]);
}
function scriptRawRow(array $app):array {
    $d=details($app);$a=$d['application'];$p=$d['profile'];$h=$d['address'];$e=$d['education'];$c=array_column($d['contacts'],null,'contact_type');
    $contact=fn($type,$field)=>(string)($c[$type][$field]??'');
    $doc=one("SELECT id FROM documents WHERE application_id=? AND version=? AND kind='PDF'",[(int)$app['id'],(int)$app['version']]);
    $status=['PENDING'=>'รอตรวจสอบ','PASSED'=>'ผ่าน','APPROVED'=>'อนุมัติ','FAILED'=>'ไม่ผ่าน','REJECTED'=>'ไม่อนุมัติ','CANCELLED'=>'ยกเลิก'][$a['status']]??$a['status'];
    $files=array_column(rows('SELECT slot,id FROM application_files WHERE application_id=?',[(int)$app['id']]),'id','slot');
    $file=fn($slot)=>isset($files[$slot])?'แนบภาพแล้ว (ช่อง '.$slot.')':'';
    return [pdfSubmittedAt($a['created_at']),$a['program_name'],$a['admission_code'],$p['prefix'],$p['first_name'],$p['last_name'],$p['birth_date'],$p['national_id'],$p['race'],$p['nationality'],$p['religion'],$h['house_no'],$h['village_no'],$h['village'],$h['road'],$h['alley'],$h['district'],$h['amphoe'],$h['province'],$h['postal_code'],$p['phone'],$e['school_name'],$e['school_subdistrict']??'',$e['school_district']??'',$e['school_province'],$e['school_postal_code']??'',$e['gpa'],$p['blood_group'],$p['disability'],$contact('FATHER','full_name'),$contact('FATHER','occupation'),$contact('FATHER','phone'),$contact('MOTHER','full_name'),$contact('MOTHER','occupation'),$contact('MOTHER','phone'),$contact('GUARDIAN','full_name'),$contact('GUARDIAN','occupation'),$contact('GUARDIAN','phone'),$contact('GUARDIAN','relationship'),$file(1),$file(2),$file(3),$file(4),$status,$doc?'พร้อมพิมพ์':'รอสร้าง PDF',$doc?'application-'.$a['admission_code'].'.pdf':'',$a['reason'],pdfRound($a['round_type']),'ม.'.$a['grade']];
}
function scriptCatalog(bool $apply,int $actor):array {
    $source=json_decode(file_get_contents(ROOT.'/resources/apps-script-catalog.json'),true,512,JSON_THROW_ON_ERROR);
    $year=scriptYear();$items=[];
    foreach($source['rows'] as $index=>$row){
        $type=legacyRound($row[0]);$grade=match($row[1]){'ม.1'=>1,'ม.4'=>4,default=>0};
        $round=one('SELECT id FROM rounds WHERE year_id=? AND type=?',[$year,$type]);
        if(!$round||!$grade)fail(422,'INVALID_CATALOG');
        $exists=one('SELECT id FROM programs WHERE round_id=? AND grade=? AND name=?',[(int)$round['id'],$grade,$row[2]]);
        $items[]=['round_id'=>(int)$round['id'],'round_type'=>$type,'grade'=>$grade,'name'=>$row[2],'sort_order'=>$index,'exists'=>(bool)$exists];
    }
    $added=0;
    if($apply){foreach($items as $item){if($item['exists'])continue;q('INSERT INTO programs(round_id,grade,name,active,sort_order) VALUES(?,?,?,1,?)',[$item['round_id'],$item['grade'],$item['name'],$item['sort_order']]);$added++;}audit($actor,'IMPORT_SCRIPT_CATALOG','year',(string)$year);}
    return ['items'=>$items,'added'=>$added,'missing'=>count(array_filter($items,fn($i)=>!$i['exists'])),'source'=>$source['source']];
}
function scriptParityRoutes(string $path,string $method):void {
    if(!str_starts_with($path,'/admin/script/')&&!str_starts_with($path,'/superadmin/script/'))return;
    $super=str_starts_with($path,'/superadmin/');$actor=actor($super);if($method!=='GET')csrf();
    if($path==='/admin/script/daily'&&$method==='GET')jsonOut(scriptDaily(scriptYear()));
    if($path==='/admin/script/raw.csv'&&$method==='GET'){
        $year=scriptYear();$count=(int)one('SELECT COUNT(*) n FROM applications WHERE year_id=?',[$year])['n'];if($count>10000)fail(422,'EXPORT_LIMIT_10000');
        $items=rows('SELECT LOWER(HEX(public_id)) public_id FROM applications WHERE year_id=? ORDER BY id',[$year]);
        audit((int)$actor['id'],'EXPORT_SCRIPT_49','year',(string)$year);admissionCloseSession();
        if(defined('KNW_LARAVEL')){
            $stream=function()use($items){$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,legacyExpectedHeader(),',','"','');foreach($items as $item){$values=array_map('csvSafe',scriptRawRow(findApp($item['public_id'])));fputcsv($out,$values,',','"','');}fclose($out);};
            throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->streamDownload($stream,'Admission_49_columns_'.$year.'.csv',['Content-Type'=>'text/csv; charset=utf-8']));
        }
        header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="Admission_49_columns_'.$year.'.csv"');
        $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,legacyExpectedHeader(),',','"','');
        foreach($items as $item){$values=array_map(static function($v){$s=(string)($v??'');return preg_match('/^[=+@\-\t\r]/u',$s)?"'".$s:$s;},scriptRawRow(findApp($item['public_id'])));fputcsv($out,$values,',','"','');}fclose($out);exit;
    }
    if($path==='/admin/script/raw'&&$method==='GET'){
        [$limit,$offset,$page]=pagination();$year=scriptYear();$where='a.year_id=?';$args=[$year];
        $query=fieldString($_GET,'q',150);if($query!==''){$where.=' AND (a.admission_code=? OR p.first_name LIKE ? OR p.last_name LIKE ?)';array_push($args,$query,$query.'%',$query.'%');}
        $from=' FROM applications a JOIN application_profiles p ON p.application_id=a.id WHERE '.$where;
        $count=(int)one('SELECT COUNT(*) n'.$from,$args)['n'];$list=rows('SELECT LOWER(HEX(a.public_id)) public_id'.$from.' ORDER BY a.id DESC LIMIT ? OFFSET ?',[...$args,$limit,$offset]);
        $data=[];foreach($list as $item)$data[]=scriptRawRow(findApp($item['public_id']));
        audit((int)$actor['id'],'VIEW_SCRIPT_49','year',(string)$year);
        jsonOut(['headers'=>legacyExpectedHeader(),'rows'=>$data,'total'=>$count,'page'=>$page,'limit'=>$limit]);
    }
    if($path==='/superadmin/script/catalog'&&$method==='GET')jsonOut(scriptCatalog(false,(int)$actor['id']));
    if($path==='/superadmin/script/catalog'&&$method==='POST')jsonOut(tx(fn()=>scriptCatalog(true,(int)$actor['id'])));
}
