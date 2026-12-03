<?php
declare(strict_types=1);

/** V4.1 reporting and document-bundle integration. */

function exportCriteria(array $b):array {
    $year=intv($b,'year_id');
    if(!one('SELECT id FROM academic_years WHERE id=?',[$year])) fail(404,'YEAR_NOT_FOUND');
    $where=['a.year_id=?'];$args=[$year];
    foreach(['grade','round_id','program_id'] as $key){
        if(isset($b[$key])&&$b[$key]!==''){$where[]="a.$key=?";$args[]=intv($b,$key);}
    }
    if(isset($b['status'])&&$b['status']!==''){
        $status=fieldString($b,'status',20,true);
        if(!in_array($status,['PENDING','PASSED','APPROVED','FAILED','REJECTED','CANCELLED'],true)) fail(422,'INVALID_STATUS');
        $where[]='a.status=?';$args[]=$status;
    }
    return [$year,implode(' AND ',$where),$args];
}

function exportStatement(array $b):array {
    [$year,$where,$args]=exportCriteria($b);
    $sql="SELECT a.admission_code,a.grade,r.type round_type,pr.name program_name,a.status,a.reason,
        p.prefix,p.first_name,p.last_name,p.birth_date,p.phone,e.school_name,e.school_province,e.gpa,a.created_at
        FROM applications a
        JOIN rounds r ON r.id=a.round_id
        JOIN programs pr ON pr.id=a.program_id
        JOIN application_profiles p ON p.application_id=a.id
        LEFT JOIN application_education e ON e.application_id=a.id
        WHERE $where ORDER BY a.id LIMIT 10001";
    return [$year,q($sql,$args)];
}

function xlsxColumn(int $number):string {
    $out='';
    while($number>0){$number--; $out=chr(65+($number%26)).$out; $number=intdiv($number,26);}
    return $out;
}

function xmlText(mixed $value):string {
    $text=(string)($value??'');
    $text=preg_replace('/[^\P{C}\t\r\n]/u','',$text)??'';
    return htmlspecialchars($text,ENT_XML1|ENT_QUOTES,'UTF-8');
}

function xlsxCell(string $ref,mixed $value,int $style=0):string {
    $s=$style?' s="'.$style.'"':'';
    if(is_int($value)||is_float($value)) return '<c r="'.$ref.'"'.$s.'><v>'.$value.'</v></c>';
    return '<c r="'.$ref.'" t="inlineStr"'.$s.'><is><t xml:space="preserve">'.xmlText($value).'</t></is></c>';
}

function writeXlsx(array $b,string $target):int {
    if(!class_exists(ZipArchive::class)) throw new RuntimeException('PHP extension ext-zip is required');
    [, $statement]=exportStatement($b);
    $headers=['เลขสมัคร','ระดับชั้น','รอบรับสมัคร','แผนการเรียน','สถานะ','เหตุผล','คำนำหน้า','ชื่อ','นามสกุล','วันเกิด','โทรศัพท์','โรงเรียนเดิม','จังหวัดโรงเรียนเดิม','GPA','วันที่สมัคร (UTC)'];
    $rounds=['SPECIAL'=>'ห้องเรียนพิเศษ','GENERAL'=>'ห้องเรียนทั่วไป','OLD_M3'=>'ม.3 เดิม'];
    $statuses=['PENDING'=>'รอตรวจสอบ','PASSED'=>'ผ่าน','APPROVED'=>'อนุมัติ','FAILED'=>'ไม่ผ่าน','REJECTED'=>'ไม่อนุมัติ','CANCELLED'=>'ยกเลิก'];
    $tmp=ROOT.'/storage/tmp/xlsx-'.bin2hex(random_bytes(12));
    if(!is_dir($tmp)&&!mkdir($tmp,0700,true)&&!is_dir($tmp)) throw new RuntimeException('Temporary directory unavailable');
    $sheet=$tmp.'/sheet1.xml';$fh=fopen($sheet,'xb');if(!$fh)throw new RuntimeException('Cannot create worksheet');
    fwrite($fh,'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>');
    $widths=[14,11,18,52,14,26,12,20,20,14,16,32,22,10,22];
    foreach($widths as $i=>$width) fwrite($fh,'<col min="'.($i+1).'" max="'.($i+1).'" width="'.$width.'" customWidth="1"/>');
    fwrite($fh,'</cols><sheetData><row r="1" ht="26" customHeight="1">');
    foreach($headers as $i=>$header) fwrite($fh,xlsxCell(xlsxColumn($i+1).'1',$header,1));
    fwrite($fh,'</row>');
    $count=0;
    while($row=$statement->fetch()){
        if(++$count>10000){fclose($fh);throw new ApiError(422,'EXPORT_LIMIT_10000');}
        $values=[
            $row['admission_code'],(int)$row['grade'],$rounds[$row['round_type']]??$row['round_type'],$row['program_name'],
            $statuses[$row['status']]??$row['status'],$row['reason'],$row['prefix'],$row['first_name'],$row['last_name'],
            $row['birth_date'],$row['phone'],$row['school_name'],$row['school_province'],
            $row['gpa']===''?null:($row['gpa']===null?'':(float)$row['gpa']),$row['created_at']
        ];
        $r=$count+1;fwrite($fh,'<row r="'.$r.'">');
        foreach($values as $i=>$value) fwrite($fh,xlsxCell(xlsxColumn($i+1).$r,$value,$i===3?2:0));
        fwrite($fh,'</row>');
    }
    $last=max(1,$count+1);
    fwrite($fh,'</sheetData><autoFilter ref="A1:O'.$last.'"/><pageMargins left="0.3" right="0.3" top="0.5" bottom="0.5" header="0.2" footer="0.2"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>');
    fclose($fh);
    $zip=new ZipArchive();if($zip->open($target,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Cannot create XLSX');
    $files=[
        '[Content_Types].xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>',
        '_rels/.rels'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>',
        'xl/workbook.xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><workbookPr/><sheets><sheet name="รายชื่อผู้สมัคร" sheetId="1" r:id="rId1"/></sheets><calcPr calcId="0" fullCalcOnLoad="1"/></workbook>',
        'xl/_rels/workbook.xml.rels'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Aptos"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Aptos"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF3D2F80"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="2"><border/><border><left style="thin"><color rgb="FFD9D5E7"/></left><right style="thin"><color rgb="FFD9D5E7"/></right><top style="thin"><color rgb="FFD9D5E7"/></top><bottom style="thin"><color rgb="FFD9D5E7"/></bottom></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/><xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment wrapText="1" vertical="top"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        'docProps/app.xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>KNW Admission V4.1</Application></Properties>',
        'docProps/core.xml'=>'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/"><dc:title>KNW Admission Report</dc:title><dc:creator>KNW Admission V4.1</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'.gmdate('Y-m-d\TH:i:s\Z').'</dcterms:created></cp:coreProperties>'
    ];
    foreach($files as $name=>$contents)$zip->addFromString($name,$contents);
    $zip->addFile($sheet,'xl/worksheets/sheet1.xml');
    if(!$zip->close())throw new RuntimeException('Cannot finalize XLSX');
    @unlink($sheet);@rmdir($tmp);
    return $count;
}

function createXlsxExport(array $b,int $uid):array {
    [$year]=exportCriteria($b);$key=privatePath('exports','xlsx');$path=ROOT.'/storage/'.$key;
    try{$count=writeXlsx($b,$path);$name='KNW_Admission_'.$year.'_'.gmdate('Ymd_His').'.xlsx';
        return tx(function()use($uid,$year,$key,$path,$count,$name){
            q("INSERT INTO export_runs(requested_by,year_id,storage_key,format,filename,row_count,sha256) VALUES(?,?,?,'XLSX',?,?,?)",[$uid,$year,$key,$name,$count,hash_file('sha256',$path,true)]);
            $id=(int)db()->lastInsertId();audit($uid,'EXPORT_XLSX','export',(string)$id);
            return ['id'=>$id,'format'=>'XLSX','rows'=>$count,'filename'=>$name];
        });
    }catch(Throwable $e){@unlink($path);throw $e;}
}

function safeFilename(string $value):string {
    $value=preg_replace('/[\\\/\x00-\x1F\x7F<>:"|?*]+/u','_',trim($value))??'file';
    $value=preg_replace('/\s+/u','_',$value)??$value;
    return mb_substr($value?:'file',0,120);
}

function createPdfBundle(array $b,int $uid):array {
    if(!class_exists(ZipArchive::class))throw new RuntimeException('PHP extension ext-zip is required');
    [$year,$where,$args]=exportCriteria($b);
    $items=rows("SELECT a.id,a.admission_code,p.first_name,p.last_name,d.storage_key,d.sha256
        FROM applications a JOIN application_profiles p ON p.application_id=a.id
        JOIN documents d ON d.application_id=a.id AND d.version=a.version AND d.kind='PDF'
        WHERE $where ORDER BY a.id LIMIT 501",$args);
    if(count($items)>500)fail(422,'PDF_BUNDLE_LIMIT_500');
    if(!$items)fail(404,'NO_CURRENT_PDF');
    $key=privatePath('exports','zip');$path=ROOT.'/storage/'.$key;$zip=new ZipArchive();
    if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Cannot create PDF bundle');
    $manifest="เลขสมัคร,ชื่อไฟล์,SHA-256\r\n";$total=0;$count=0;$closed=false;
    try{
        foreach($items as $item){
            $file=ROOT.'/storage/'.$item['storage_key'];if(!is_file($file))fail(409,'PDF_FILE_MISSING');
            $digest=hash_file('sha256',$file,true);if(!is_string($digest)||!hash_equals((string)$item['sha256'],$digest))fail(409,'PDF_HASH_MISMATCH');
            $size=filesize($file);$total+=$size;if($total>100*1024*1024)fail(422,'PDF_BUNDLE_LIMIT_100MB');
            $name=safeFilename($item['admission_code'].'_'.$item['first_name'].'_'.$item['last_name']).'.pdf';
            if(!$zip->addFile($file,'applications/'.$name))throw new RuntimeException('Cannot add PDF to bundle');$count++;
            $manifest.=implode(',',array_map(fn($v)=>'"'.str_replace('"','""',(string)$v).'"',[$item['admission_code'],$name,bin2hex($digest)]))."\r\n";
        }
        $zip->addFromString('manifest.csv',"\xEF\xBB\xBF".$manifest);$zip->addFromString('README_TH.txt','ชุดรวมใบสมัคร PDF จาก KNW Admission V4.1 สร้างเมื่อ '.gmdate('c'));
        if(!$zip->close())throw new RuntimeException('Cannot finalize PDF bundle');$closed=true;
        $name='KNW_Admission_PDF_'.$year.'_'.gmdate('Ymd_His').'.zip';
        return tx(function()use($uid,$year,$key,$path,$count,$name){
            q("INSERT INTO export_runs(requested_by,year_id,storage_key,format,filename,row_count,sha256) VALUES(?,?,?,'PDF_ZIP',?,?,?)",[$uid,$year,$key,$name,$count,hash_file('sha256',$path,true)]);
            $id=(int)db()->lastInsertId();audit($uid,'EXPORT_PDF_ZIP','export',(string)$id);
            return ['id'=>$id,'format'=>'PDF_ZIP','rows'=>$count,'filename'=>$name,'size_bytes'=>filesize($path)];
        });
    }catch(Throwable $e){if(!$closed)@$zip->close();@unlink($path);throw $e;}
}

function exportRecord(int $id,int $uid,bool $super=false):array {
    $sql='SELECT * FROM export_runs WHERE id=?'.($super?'':' AND requested_by=?');
    $args=$super?[$id]:[$id,$uid];$row=one($sql,$args);if(!$row)fail(404,'NOT_FOUND');return $row;
}

function fileOut(string $key,string $mime,string $name,int $limit=125829120):never {
    if(!preg_match('~^(exports|backups|pdf)/[a-f0-9]{48}\.(csv|xlsx|zip|pdf|sql)$~D',$key))fail(404,'NOT_FOUND');
    $file=ROOT.'/storage/'.$key;if(!is_file($file))fail(404,'NOT_FOUND');
    $size=filesize($file);if($size>$limit)fail(413,'DOWNLOAD_LIMIT');
    $name=preg_replace('/[^A-Za-z0-9._-]/','_',basename($name))?:'download';
    if(defined('KNW_LARAVEL'))admissionFileResponse($file,$mime,$name);
    header('Content-Type: '.$mime);header('Content-Length: '.(string)$size);header('Content-Disposition: attachment; filename="'.$name.'"');header('Cache-Control: private, no-store');
    $fh=fopen($file,'rb');if(!$fh)fail(404,'NOT_FOUND');fpassthru($fh);fclose($fh);exit;
}

function integrationRoutes(string $path,string $method):void {
    if($path==='/admin/exports/xlsx'&&$method==='POST'){$u=actor();csrf();jsonOut(createXlsxExport(body(),(int)$u['id']),201);}
    if($path==='/admin/pdf-bundles'&&$method==='POST'){$u=actor();csrf();jsonOut(createPdfBundle(body(),(int)$u['id']),201);}
    if(preg_match('~^/admin/exports/(\d+)/download$~',$path,$m)&&$method==='GET'){
        $u=actor();$r=exportRecord((int)$m[1],(int)$u['id'],$u['role']==='SUPER_ADMIN');
        $mime=match($r['format']??'CSV'){'XLSX'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','PDF_ZIP'=>'application/zip',default=>'text/csv; charset=utf-8'};
        fileOut($r['storage_key'],$mime,$r['filename']??'KNW-report');
    }
    if($path==='/superadmin/migrations'&&$method==='GET'){actor(true);[$l,$o]=pagination();jsonOut(rows('SELECT id,source_type,spreadsheet_id,state,total_rows,processed_rows,failed_rows,last_row,created_at,finished_at FROM migration_runs ORDER BY id DESC LIMIT ? OFFSET ?',[$l,$o]));}
    if(preg_match('~^/superadmin/backups/(\d+)/download$~',$path,$m)&&$method==='GET'){
        actor(true);$r=one("SELECT * FROM backup_runs WHERE id=? AND state IN ('READY','VERIFIED')",[(int)$m[1]]);if(!$r)fail(404,'NOT_FOUND');
        fileOut($r['storage_key'],'application/zip','KNW_Admission_Backup_'.$m[1].'.zip',1073741824);
    }
}
