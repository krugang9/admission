<?php
require __DIR__.'/../app/bootstrap.php';require ROOT.'/app/admission.php';require ROOT.'/app/pdf.php';require ROOT.'/app/script-parity.php';
function parityAssert(bool $ok,string $name):void {if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
$year=scriptYear();$daily=scriptDaily($year);$total=(int)one('SELECT COUNT(*) n FROM applications WHERE year_id=?',[$year])['n'];
parityAssert(array_sum(array_column($daily,'total'))===$total,'daily total reconciles');
foreach($daily as $day)parityAssert((int)$day['m1']+(int)$day['m4']===(int)$day['total'],'grade totals reconcile');
parityAssert(count(legacyExpectedHeader())===49,'source header has 49 fields');
$app=one('SELECT LOWER(HEX(public_id)) public_id FROM applications WHERE year_id=? LIMIT 1',[$year]);
if($app){$row=scriptRawRow(findApp($app['public_id']));parityAssert(count($row)===49,'raw row matches 49 source columns');parityAssert(validCitizenId((string)$row[7]),'identity is correctly mapped');}
$user=one("SELECT id FROM users WHERE role='SUPER_ADMIN' AND active=1 LIMIT 1");
db()->beginTransaction();try{$first=scriptCatalog(true,(int)$user['id']);$second=scriptCatalog(true,(int)$user['id']);parityAssert($second['added']===0,'catalog import is idempotent');parityAssert(count($second['items'])===53,'all 53 source catalog rows mapped');}finally{db()->rollBack();}
