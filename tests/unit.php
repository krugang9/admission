<?php
require __DIR__.'/../app/bootstrap.php';require ROOT.'/app/pdf.php';putenv('APP_KEY='.str_repeat('ab',32));
function check(bool $v,string $n):void{if(!$v)throw new RuntimeException($n);echo "PASS $n\n";}
check(dateValue('01/02/2558')==='2015-02-01','Thai date');
check(dec(enc('ทดสอบ'))==='ทดสอบ','encryption roundtrip');
check(lookup('123')!==lookup('124'),'HMAC');
check(validCitizenId('1234567890121'),'citizen ID checksum valid');
check(!validCitizenId('1234567890122')&&!validCitizenId('1111111111111')&&!validCitizenId('0000000000000')&&!validCitizenId('123'),'citizen ID checksum invalid');
check(phoneValue(['phone'=>'0812345678'],'phone')==='0812345678'&&phoneValue([],'phone')==='','phone keeps leading zero and optional empty');
try{phoneValue(['phone'=>'abc'],'phone');throw new RuntimeException('accepted invalid phone');}catch(ApiError $e){check($e->codeName==='INVALID_PHONE','invalid phone rejected');}
try{dateValue('31/02/2558');throw new RuntimeException('accepted');}catch(ApiError $e){check($e->status===422,'invalid date');}
check(password_verify('test-password-123',password_hash('test-password-123',PASSWORD_ARGON2ID)),'Argon2id');
$background=ROOT.'/resources/templates/admission_form_a4_2pages.pdf';$mapFile=ROOT.'/resources/templates/field-map-v4.1.json';$map=json_decode((string)file_get_contents($mapFile),true,512,JSON_THROW_ON_ERROR);
check(hash_file('sha256',$background)==='4576715d3db1216a95171e5abadaff30579696b377b897ecaef7a007ba60f5b8','PDF template integrity');
check(hash_file('sha256',$mapFile)==='2914c9f0fa8eb0a7708a606f1c42d30671bf03ac2d7875af55d6b5dac9459a98','PDF field map integrity');
check(($map['frame_count']??0)===42&&count($map['fields']??[])===42,'PDF 42 frames');
