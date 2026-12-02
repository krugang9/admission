<?php
require __DIR__.'/../app/bootstrap.php';if(PHP_SAPI!=='cli')exit(1);$username=$argv[1]??'admin';$pw=trim((string)fgets(STDIN));if(strlen($pw)<12)exit("Password minimum 12 characters\n");q("INSERT INTO users(username,password_hash,role) VALUES(?,?,'SUPER_ADMIN')",[$username,password_hash($pw,PASSWORD_ARGON2ID)]);echo "Created\n";
