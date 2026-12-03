<?php
declare(strict_types=1);
function workspaceCriteria():array {
    $year=isset($_GET['year_id'])?intv($_GET,'year_id'):scriptYear();$where=['a.year_id=?'];$args=[$year];
    foreach(['grade','program_id','round_id'] as $key)if(isset($_GET[$key])&&$_GET[$key]!==''){$where[]="a.$key=?";$args[]=intv($_GET,$key);}
    $status=fieldString($_GET,'status',20);if($status!==''){
        $states=match($status){'APPROVED'=>['APPROVED','PASSED'],'REJECTED'=>['REJECTED','FAILED'],default=>[$status]};
        if(array_diff($states,['PENDING','PASSED','APPROVED','FAILED','REJECTED','CANCELLED']))fail(422,'INVALID_STATUS');
        $where[]='a.status IN ('.implode(',',array_fill(0,count($states),'?')).')';array_push($args,...$states);
    }
    $query=fieldString($_GET,'q',150);if($query!==''){$where[]='(a.admission_code=? OR p.first_name LIKE ? OR p.last_name LIKE ? OR CONCAT(p.prefix,p.first_name,\' \',p.last_name) LIKE ?)';array_push($args,$query,'%'.$query.'%','%'.$query.'%','%'.$query.'%');}
    return [implode(' AND ',$where),$args];
}
function workspaceList(bool $raw=false):array {
    [$limit,$offset,$page]=pagination();[$where,$args]=workspaceCriteria();
    $from=' FROM applications a JOIN application_profiles p ON p.application_id=a.id JOIN programs pr ON pr.id=a.program_id JOIN rounds r ON r.id=a.round_id LEFT JOIN application_education e ON e.application_id=a.id WHERE '.$where;
    $sort=['code'=>'a.admission_code','name'=>'p.first_name','grade'=>'a.grade','round'=>'r.type','program'=>'pr.name','school'=>'e.school_name','status'=>'a.status','date'=>'a.created_at'][fieldString($_GET,'sort',20)]??'a.id';
    $direction=fieldString($_GET,'direction',4)==='asc'?'ASC':'DESC';
    $items=rows('SELECT LOWER(HEX(a.public_id)) public_id,a.id,a.admission_code,a.grade,a.round_id,a.program_id,a.status,a.reason,a.version,a.created_at,p.prefix,p.first_name,p.last_name,pr.name program_name,r.type round_type,e.school_name,EXISTS(SELECT 1 FROM documents d WHERE d.application_id=a.id AND d.version=a.version AND d.kind=\'PDF\') pdf_ready'.$from." ORDER BY $sort $direction,a.id DESC LIMIT ? OFFSET ?",[...$args,$limit,$offset]);
    if($raw){$data=[];foreach($items as $item)$data[]=scriptRawRow(findApp($item['public_id']));$result=['headers'=>legacyExpectedHeader(),'rows'=>$data];}else $result=['items'=>$items];
    return $result+['total'=>(int)one('SELECT COUNT(*) n'.$from,$args)['n'],'page'=>$page,'limit'=>$limit];
}
function adminWorkspaceRoutes(string $path,string $method):void {
    if(!str_starts_with($path,'/admin/workspace/'))return;$user=actor();
    if($path==='/admin/workspace/print'&&$method==='POST'){
        csrf();$id=fieldString(body(),'public_id',32,true);if(!preg_match('/^[a-f0-9]{32}$/D',$id))fail(422,'INVALID_APPLICATION');$app=findApp($id);
        $document=ensureApplicationPdf((int)$app['id']);if(!$document)jsonOut(['ready'=>false],202);
        sessionStart();$ticket=bin2hex(random_bytes(24));$_SESSION['print_grants']=array_filter($_SESSION['print_grants']??[],fn($g)=>$g['until']>time());if(count($_SESSION['print_grants'])>=8)array_shift($_SESSION['print_grants']);
        $_SESSION['print_grants'][$ticket]=['document_id'=>(int)$document['id'],'until'=>time()+900];audit((int)$user['id'],'ADMIN_PRINT','application',(string)$app['id']);
        jsonOut(['ready'=>true,'url'=>'api/v1/applications/print/'.$ticket]);
    }
    if($method!=='GET')return;
    if($path==='/admin/workspace/programs')jsonOut(rows('SELECT p.id,p.name,p.grade,p.round_id,r.type round_type FROM programs p JOIN rounds r ON r.id=p.round_id WHERE r.year_id=? ORDER BY r.type,p.grade,p.sort_order,p.id',[scriptYear()]));
    if($path==='/admin/workspace/list')jsonOut(workspaceList());
    if($path==='/admin/workspace/raw'){audit((int)$user['id'],'VIEW_WORKSPACE_RAW','year',(string)scriptYear());jsonOut(workspaceList(true));}
}
