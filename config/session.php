<?php
return ['driver'=>env('SESSION_DRIVER','file'),'lifetime'=>30,'expire_on_close'=>false,'encrypt'=>false,
    'files'=>storage_path('framework/sessions'),'connection'=>null,'table'=>'sessions','store'=>null,'lottery'=>[2,100],
    'cookie'=>env('SESSION_COOKIE','knw_'.substr(hash('sha256',strtolower(str_replace('\\','/',base_path()))),0,16)),
    'path'=>rtrim((string)parse_url(env('APP_URL','/'),PHP_URL_PATH),'/').'/','domain'=>env('SESSION_DOMAIN'),
    'secure'=>env('SESSION_SECURE_COOKIE',env('COOKIE_SECURE','1')==='1'),'http_only'=>true,'same_site'=>'strict','partitioned'=>false];
