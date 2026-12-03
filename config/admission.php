<?php
return ['data_key'=>env('APP_DATA_KEY')?:env('APP_KEY',''),'backup_passphrase'=>env('BACKUP_PASSPHRASE',''),
    'mysql_dump_config'=>env('MYSQL_DUMP_CONFIG',''),'mysql_dump_bin'=>env('MYSQL_DUMP_BIN','/usr/bin/mysqldump'),
    'mysql_bin'=>env('MYSQL_BIN','/usr/bin/mysql'),'mysql_database'=>env('MYSQL_DATABASE',env('DB_DATABASE','admission'))];
