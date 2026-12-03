<?php
require __DIR__.'/../app/bootstrap.php';

function diagnosticAssert(bool $ok,string $label):void {
    if(!$ok)throw new RuntimeException($label);
    echo 'PASS '.$label.PHP_EOL;
}

$missing=new PDOException('private driver message');
$missing->errorInfo=['42S02',1146,"Table 'admission.idempotency_keys' doesn't exist"];
$context=databaseFailureContext($missing,'INSERT INTO idempotency_keys(key_hash,request_hash) VALUES(?,?)');
diagnosticAssert(str_contains($context,'SQLSTATE 42S02 driver=1146 operation=INSERT tables=idempotency_keys'),'missing table identified');
diagnosticAssert(str_contains($context,'identifier=admission.idempotency_keys'),'schema identifier retained');

$column=new PDOException('private driver message');
$column->errorInfo=['42S22',1054,"Unknown column 'r.opens_at' in 'field list'"];
$context=databaseFailureContext($column,'SELECT p.*,r.opens_at FROM programs p JOIN rounds r ON r.id=p.round_id JOIN year_grades g ON g.year_id=r.year_id WHERE p.id=?');
diagnosticAssert(str_contains($context,'tables=programs,rounds,year_grades')&&str_contains($context,'identifier=r.opens_at'),'joined tables and missing column identified');

$duplicate=new PDOException('private driver message');
$duplicate->errorInfo=['23000',1062,"Duplicate entry '1234567890121-private-applicant' for key 'identity_lookup'"];
$context=databaseFailureContext($duplicate,'INSERT INTO applicants(identity_lookup) VALUES(?)');
diagnosticAssert(str_contains($context,'SQLSTATE 23000 driver=1062'),'driver code retained');
diagnosticAssert(!str_contains($context,'1234567890121')&&!str_contains($context,'private')&&!str_contains($context,'VALUES'),'applicant data and SQL values excluded');

$generic=new PDOException("private\nmessage");
$context=databaseFailureContext($generic,'SELECT 1');
diagnosticAssert(str_contains($context,'SQLSTATE unknown driver=unknown')&&!str_contains($context,'private')&&!str_contains($context,"\n"),'missing driver details handled safely');
