<?php
declare(strict_types=1);

function legacyExpectedHeader():array {
    return ['ประทับเวลา','โครงการพิเศษ','เลขที่ผู้สมัคร','คำนำหน้า','ชื่อ','นามสกุล','วันเดือนปีเกิด','เลขประชาชน','เชื้อชาติ','สัญชาติ','ศาสนา','บ้านเลขที่','หมู่ที่','หมู่บ้าน','ถนน','ซอย','ตำบล','อำเภอ','จังหวัด','รหัสไปรษณีย์','เบอร์โทรนักเรียน','โรงเรียนเดิม','ตำบล1','อำเภอ1','จังหวัด1','รหัสไปรษณีย์1','GPA','กรุ๊ปเลือด','ความพิการ','ชื่อ-สกุล บิดา','อาชีพบิดา','เบอร์โทรบิดา','ชื่อ-สกุล มารดา','อาชีพมารดา','เบอร์โทรมารดา','ชื่อ-สกุล ผู้ปกครอง','อาชีพผู้ปกครอง','เบอร์ผู้ปกครอง','ความสัมพันธ์','รูปภาพ1','รูปภาพ2','รูปภาพ3','รูปภาพ4','สถานะ','PDF File','PDF Name','สาเหตุไม่ผ่าน','รอบที่','ระดับชั้น'];
}

function assertLegacyHeader(array $header):void {
    $header=array_pad($header,49,'');$header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]??'');
    if(count($header)!==49||$header!==legacyExpectedHeader())throw new RuntimeException('Unexpected Google Sheet/CSV header');
}

function legacyRound(string $value):string {
    return match(trim($value)){
        'พิเศษ','ห้องเรียนพิเศษ','SPECIAL'=>'SPECIAL',
        'ทั่วไป','ห้องเรียนทั่วไป','GENERAL'=>'GENERAL',
        'ม.3 เดิม','นักเรียน ม.3 เดิม','OLD_M3'=>'OLD_M3',
        default=>fail(422,'INVALID_ROUND')
    };
}

function legacyStatus(string $value):string {
    return match(trim($value)){
        '','รอตรวจสอบ','PENDING'=>'PENDING','ผ่าน','PASSED'=>'PASSED','อนุมัติ','APPROVED'=>'APPROVED',
        'ไม่ผ่าน','FAILED'=>'FAILED','ไม่อนุมัติ','REJECTED'=>'REJECTED','ยกเลิก','CANCELLED'=>'CANCELLED',
        default=>fail(422,'INVALID_STATUS')
    };
}

function legacyTimestamp(string $value):string {
    $value=trim($value);$tz=new DateTimeZone('Asia/Bangkok');$date=false;
    foreach(['!d/m/Y H:i:s','!d/m/Y G:i:s','!Y-m-d H:i:s'] as $format){$date=DateTimeImmutable::createFromFormat($format,$value,$tz);if($date)break;}
    if(!$date)fail(422,'INVALID_TIMESTAMP');
    if((int)$date->format('Y')>2400)$date=$date->modify('-543 years');
    return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function legacyPayload(array $row):array {
    $keys=[3=>'prefix',4=>'name',5=>'lastname',6=>'birthday',8=>'race',9=>'nationality',10=>'religion',11=>'house_no',12=>'village_no',13=>'village',14=>'road',15=>'alley',16=>'district',17=>'amphoe',18=>'province',19=>'zipcode',20=>'student_phone',21=>'school',22=>'district1',23=>'amphoe1',24=>'province1',25=>'zipcode1',26=>'gpa',27=>'blood_group',28=>'disability',29=>'father',30=>'father_occupation',31=>'father_phone',32=>'mother',33=>'mother_occupation',34=>'mother_phone',35=>'parent',36=>'parent_occupation',37=>'parent_phone',38=>'relationship'];
    $payload=[];foreach($keys as $index=>$key)$payload[$key]=(string)($row[$index]??'');return $payload;
}

/** Validate or import one row. Returns application id when applied. */
function importLegacyRow(array $input,int $year,bool $apply):array {
    $row=array_pad(array_slice($input,0,49),49,'');
    if(count($input)>49)fail(422,'COLUMN_COUNT');
    $national=trim((string)$row[7]);$code=trim((string)$row[2]);
    if(!preg_match('/^\d{13}$/D',$national)||!preg_match('/^\d{5,10}$/D',$code))fail(422,'INVALID_ID_OR_CODE');
    $grade=match(trim((string)$row[48])){'ม.1','1'=>1,'ม.4','4'=>4,default=>fail(422,'INVALID_GRADE')};
    $round=legacyRound((string)$row[47]);$status=legacyStatus((string)$row[43]);$reason=trim((string)$row[46]);
    if(in_array($status,['FAILED','REJECTED','CANCELLED'],true)&&$reason==='')fail(422,'MISSING_REASON');
    $payload=legacyPayload($row);$data=personalData($payload);
    $program=one('SELECT p.id,p.round_id,r.year_id FROM programs p JOIN rounds r ON r.id=p.round_id JOIN academic_years y ON y.id=r.year_id WHERE y.year_be=? AND r.type=? AND p.grade=? AND p.name=?',[$year,$round,$grade,trim((string)$row[1])]);
    if(!$program)fail(422,'PROGRAM_NOT_FOUND');
    $existing=one('SELECT a.id,LOWER(HEX(a.public_id)) public_id FROM applications a JOIN applicants i ON i.id=a.applicant_id WHERE a.year_id=? AND (i.identity_lookup=? OR a.admission_code=?)',[$program['year_id'],lookup($national),$code]);
    if($existing)return ['id'=>(int)$existing['id'],'public_id'=>$existing['public_id'],'created'=>false,'duplicate'=>true];
    $stamp=legacyTimestamp((string)$row[0]);
    if(!$apply)return ['id'=>0,'created'=>false,'validated'=>true];
    return tx(function()use($program,$national,$code,$grade,$status,$reason,$row,$data,$stamp){
        $state=one('SELECT frozen FROM system_state WHERE id=1 FOR UPDATE');if(!$state||!$state['frozen'])fail(409,'FREEZE_REQUIRED');
        q('INSERT INTO applicants(identity_lookup,identity_cipher) VALUES(?,?) ON DUPLICATE KEY UPDATE id=id',[lookup($national),enc($national)]);
        $person=one('SELECT id FROM applicants WHERE identity_lookup=? FOR UPDATE',[lookup($national)]);
        $public=random_bytes(16);
        q('INSERT INTO applications(public_id,applicant_id,year_id,round_id,grade,program_id,admission_code,status,reason,access_hash,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$public,$person['id'],$program['year_id'],$program['round_id'],$grade,$program['id'],$code,$status,$reason,password_hash(bin2hex(random_bytes(32)),PASSWORD_ARGON2ID),$stamp]);
        $id=(int)db()->lastInsertId();saveDetails($id,$data);
        q('INSERT INTO legacy_assets(application_id,source_cipher) VALUES(?,?)',[$id,enc(json_encode(array_slice($row,39,8),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))]);
        q('INSERT INTO status_history(application_id,new_status,reason) VALUES(?,?,?)',[$id,$status,$reason]);queuePdf($id,1);
        $seq=one('SELECT prefix FROM number_sequences WHERE round_id=? AND active=1 FOR UPDATE',[$program['round_id']]);
        if(!$seq||!str_starts_with($code,$seq['prefix'])||strlen($code)!==strlen($seq['prefix'])+4)fail(422,'PREFIX_MISMATCH');
        q('UPDATE number_sequences SET last_number=GREATEST(last_number,?) WHERE year_id=? AND prefix=?',[(int)substr($code,-4),$program['year_id'],$seq['prefix']]);
        return ['id'=>$id,'public_id'=>bin2hex($public),'created'=>true,'duplicate'=>false];
    });
}

function base64Url(string $data):string {return rtrim(strtr(base64_encode($data),'+/','-_'),'=');}

function googleServiceToken(string $jsonFile):string {
    if(!is_file($jsonFile)||((fileperms($jsonFile)&0077)!==0))throw new RuntimeException('Service account JSON must exist with mode 0600');
    $service=json_decode((string)file_get_contents($jsonFile),true,512,JSON_THROW_ON_ERROR);
    foreach(['client_email','private_key','token_uri'] as $key)if(empty($service[$key]))throw new RuntimeException('Invalid service account JSON');
    if($service['token_uri']!=='https://oauth2.googleapis.com/token')throw new RuntimeException('Unexpected Google OAuth endpoint');
    $now=time();$header=base64Url(json_encode(['alg'=>'RS256','typ'=>'JWT'],JSON_THROW_ON_ERROR));
    $claims=base64Url(json_encode(['iss'=>$service['client_email'],'scope'=>'https://www.googleapis.com/auth/spreadsheets.readonly https://www.googleapis.com/auth/drive.readonly','aud'=>$service['token_uri'],'iat'=>$now,'exp'=>$now+3500],JSON_THROW_ON_ERROR));
    $input=$header.'.'.$claims;$signature='';
    if(!openssl_sign($input,$signature,$service['private_key'],OPENSSL_ALGO_SHA256))throw new RuntimeException('Cannot sign Google JWT');
    $curl=curl_init($service['token_uri']);curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded'],CURLOPT_POSTFIELDS=>http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$input])]);
    $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$error=curl_error($curl);curl_close($curl);
    if($body===false||$status!==200)throw new RuntimeException('Google OAuth failed '.$status.' '.$error);
    $token=json_decode($body,true,512,JSON_THROW_ON_ERROR)['access_token']??'';if(!$token)throw new RuntimeException('Google OAuth returned no token');return $token;
}

function googleGet(string $url,string $token,bool $json=true):array|string {
    $curl=curl_init($url);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_TIMEOUT=>60,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: '.($json?'application/json':'application/octet-stream')],CURLOPT_MAXREDIRS=>0]);
    $body=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$error=curl_error($curl);curl_close($curl);
    if($body===false||$status<200||$status>=300)throw new RuntimeException('Google API failed '.$status.' '.$error);
    return $json?json_decode($body,true,512,JSON_THROW_ON_ERROR):$body;
}

function googleSheetValues(string $spreadsheetId,string $range,string $token):array {
    if(!preg_match('/^[A-Za-z0-9_-]{20,}$/D',$spreadsheetId))throw new RuntimeException('Invalid spreadsheet id');
    $url='https://sheets.googleapis.com/v4/spreadsheets/'.$spreadsheetId.'/values/'.rawurlencode($range).'?majorDimension=ROWS&valueRenderOption=FORMATTED_VALUE';
    return googleGet($url,$token,true)['values']??[];
}

function googleDriveId(string $url):?string {
    $url=trim($url);if($url==='')return null;
    foreach(['~/(?:d|folders)/([A-Za-z0-9_-]{20,})~','~[?&]id=([A-Za-z0-9_-]{20,})~'] as $pattern)if(preg_match($pattern,$url,$match))return $match[1];
    return preg_match('/^[A-Za-z0-9_-]{20,}$/D',$url)?$url:null;
}

function googleDriveBytes(string $fileId,string $token,int $limit):string {
    if(!preg_match('/^[A-Za-z0-9_-]{20,}$/D',$fileId))throw new RuntimeException('Invalid Drive file id');
    $bytes='';$exceeded=false;$curl=curl_init('https://www.googleapis.com/drive/v3/files/'.rawurlencode($fileId).'?alt=media&supportsAllDrives=true');
    curl_setopt_array($curl,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_TIMEOUT=>120,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/octet-stream'],CURLOPT_MAXREDIRS=>0,CURLOPT_WRITEFUNCTION=>function($curl,string $chunk)use(&$bytes,&$exceeded,$limit):int{if(strlen($bytes)+strlen($chunk)>$limit){$exceeded=true;return 0;}$bytes.=$chunk;return strlen($chunk);}]);
    $ok=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);$error=curl_error($curl);curl_close($curl);
    if($exceeded)throw new RuntimeException('Google Drive file exceeds size limit');if($ok===false||$status<200||$status>=300)throw new RuntimeException('Google Drive API failed '.$status.' '.$error);return $bytes;
}

function recordMigrationFile(int $run,int $application,string $fileId,string $kind,int $slot,string $key,string $mime,int $size):void {
    q('INSERT INTO migration_files(run_id,application_id,source_lookup,source_cipher,file_kind,slot,storage_key,mime_type,size_bytes,state) VALUES(?,?,?,?,?,?,?,?,?,\'IMPORTED\') ON DUPLICATE KEY UPDATE source_lookup=VALUES(source_lookup),source_cipher=VALUES(source_cipher),state=VALUES(state),storage_key=VALUES(storage_key),size_bytes=VALUES(size_bytes)',[$run,$application,lookup('gdrive:'.$fileId),enc($fileId),$kind,$slot,$key,$mime,$size]);
}

function importGoogleImage(int $run,int $application,int $slot,string $fileId,string $token):void {
    if(one("SELECT id FROM migration_files WHERE run_id=? AND application_id=? AND file_kind='PHOTO' AND slot=? AND state='IMPORTED'",[$run,$application,$slot]))return;
    $bytes=googleDriveBytes($fileId,$token,8*1024*1024);
    $info=@getimagesizefromstring($bytes);if(!$info||$info[0]*$info[1]>12000000||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true))throw new RuntimeException('Unsupported Google Drive image');
    $image=@imagecreatefromstring($bytes);if(!$image)throw new RuntimeException('Cannot decode Google Drive image');
    $key=privatePath('uploads','jpg');$path=ROOT.'/storage/'.$key;$canvas=imagecreatetruecolor(imagesx($image),imagesy($image));imagefill($canvas,0,0,imagecolorallocate($canvas,255,255,255));imagecopy($canvas,$image,0,0,0,0,imagesx($image),imagesy($image));
    if(!imagejpeg($canvas,$path,88))throw new RuntimeException('Cannot store migrated image');imagedestroy($image);imagedestroy($canvas);
    try{$old=tx(function()use($run,$application,$slot,$fileId,$key,$path){$previous=one('SELECT storage_key FROM application_files WHERE application_id=? AND slot=? FOR UPDATE',[$application,$slot]);q("INSERT INTO application_files(application_id,slot,storage_key,mime_type) VALUES(?,?,?,'image/jpeg') ON DUPLICATE KEY UPDATE storage_key=VALUES(storage_key),mime_type=VALUES(mime_type)",[$application,$slot,$key]);recordMigrationFile($run,$application,$fileId,'PHOTO',$slot,$key,'image/jpeg',filesize($path));return $previous['storage_key']??null;});if(is_string($old)&&preg_match('~^uploads/[a-f0-9]{48}\.jpg$~D',$old))@unlink(ROOT.'/storage/'.$old);}catch(Throwable $e){@unlink($path);throw $e;}
}

function importGooglePdf(int $run,int $application,string $fileId,string $token):void {
    if(one("SELECT id FROM migration_files WHERE run_id=? AND application_id=? AND file_kind='LEGACY_PDF' AND state='IMPORTED'",[$run,$application]))return;
    $bytes=googleDriveBytes($fileId,$token,25*1024*1024);if(!str_starts_with($bytes,'%PDF-'))throw new RuntimeException('Invalid Google Drive PDF');
    $key=privatePath('pdf','pdf');$path=ROOT.'/storage/'.$key;if(file_put_contents($path,$bytes,LOCK_EX)!==strlen($bytes))throw new RuntimeException('Cannot store migrated PDF');
    try{$old=tx(function()use($run,$application,$fileId,$key,$path){$previous=one("SELECT storage_key FROM documents WHERE application_id=? AND version=0 AND kind='LEGACY_PDF' FOR UPDATE",[$application]);q("INSERT INTO documents(application_id,version,kind,storage_key,sha256) VALUES(?,0,'LEGACY_PDF',?,?) ON DUPLICATE KEY UPDATE storage_key=VALUES(storage_key),sha256=VALUES(sha256)",[$application,$key,hash_file('sha256',$path,true)]);recordMigrationFile($run,$application,$fileId,'LEGACY_PDF',0,$key,'application/pdf',filesize($path));return $previous['storage_key']??null;});if(is_string($old)&&preg_match('~^pdf/[a-f0-9]{48}\.pdf$~D',$old))@unlink(ROOT.'/storage/'.$old);}catch(Throwable $e){@unlink($path);throw $e;}
}

function migrateGoogleRowFiles(int $run,int $application,array $row,string $token):void {
    for($slot=1;$slot<=4;$slot++)if($id=googleDriveId((string)($row[38+$slot]??'')))importGoogleImage($run,$application,$slot,$id,$token);
    $pdf=googleDriveId((string)($row[44]??''));if(!$pdf)$pdf=googleDriveId((string)($row[45]??''));if($pdf)importGooglePdf($run,$application,$pdf,$token);
}
