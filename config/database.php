<?php
$dsn=[];
foreach(explode(';',preg_replace('/^mysql:/','',(string)env('DB_DSN',''))) as $part){
    if(str_contains($part,'=')){[$k,$v]=explode('=',$part,2);$dsn[$k]=$v;}
}
return [
    'default'=>env('DB_CONNECTION','mysql'),
    'connections'=>[
        'mysql'=>[
            'driver'=>'mysql','url'=>env('DB_URL'),'host'=>env('DB_HOST',$dsn['host']??'127.0.0.1'),'port'=>env('DB_PORT',$dsn['port']??'3306'),
            'database'=>env('DB_DATABASE',$dsn['dbname']??'admission'),'username'=>env('DB_USERNAME',env('DB_USER','root')),'password'=>env('DB_PASSWORD',''),
            'unix_socket'=>env('DB_SOCKET',$dsn['unix_socket']??''),'charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','prefix'=>'',
            'prefix_indexes'=>true,'strict'=>true,'engine'=>'InnoDB','timezone'=>'+00:00',
            'options'=>extension_loaded('pdo_mysql')?[PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]:[],
        ],
        'sqlite'=>['driver'=>'sqlite','database'=>env('DB_DATABASE',database_path('database.sqlite')),'prefix'=>'','foreign_key_constraints'=>true],
    ],
    'migrations'=>['table'=>'migrations','update_date_on_publish'=>true],
];
