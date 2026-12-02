<?php
require __DIR__.'/../app/bootstrap.php';require ROOT.'/app/admission.php';require ROOT.'/app/pdf.php';require ROOT.'/app/script-parity.php';require ROOT.'/app/admin-workspace.php';
function workspaceAssert(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
$_GET=['limit'=>20];$list=workspaceList();$total=$list['total'];workspaceAssert($list['limit']===20,'page size');
$_GET=['grade'=>1];$m1=workspaceList();$_GET=['grade'=>4];$m4=workspaceList();workspaceAssert($total===$m1['total']+$m4['total'],'grade filters reconcile');
$_GET=['q'=>'__nonexistent_application__'];workspaceAssert(workspaceList()['total']===0,'search excludes unmatched records');
$_GET=['status'=>'APPROVED'];foreach(workspaceList()['items'] as $row)workspaceAssert(in_array($row['status'],['APPROVED','PASSED'],true),'approved status group');
$_GET=['sort'=>'name','direction'=>'asc'];$raw=workspaceList(true);workspaceAssert(count($raw['headers'])===49,'raw header');foreach($raw['rows'] as $row)workspaceAssert(count($row)===49,'raw column alignment');
