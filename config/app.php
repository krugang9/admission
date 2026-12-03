<?php
$rawKey=env('APP_KEY','');
// Laravel needs the 32-byte form of an existing 64-hex data key.
$key=preg_match('/^[a-f0-9]{64}$/i',$rawKey)?'base64:'.base64_encode(hex2bin($rawKey)):$rawKey;
return [
    'name'=>env('APP_NAME','KNW Admission'),'env'=>env('APP_ENV','production'),'debug'=>(bool)env('APP_DEBUG',false),
    'url'=>env('APP_URL','http://localhost'),'timezone'=>'UTC','locale'=>'th','fallback_locale'=>'en','faker_locale'=>'th_TH',
    'cipher'=>'AES-256-CBC','key'=>$key,'previous_keys'=>[],'maintenance'=>['driver'=>'file','store'=>'file'],
];
