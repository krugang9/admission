<?php
namespace App\Http\Controllers;
use App\Services\LegacyRuntime;
use Illuminate\Http\Request;
use Inertia\Inertia;
class PortalController extends Controller {
    public function index(Request $request,LegacyRuntime $runtime):mixed {
        $data=$runtime->run($request,fn()=>[
            'state'=>admissionState(),'programs'=>catalog(),
            'settings'=>array_map(fn($row)=>['key'=>$row['setting_key'],'value'=>json_decode($row['setting_value'],true)],rows("SELECT setting_key,setting_value FROM settings WHERE setting_key IN ('web_title','school_name','logo_url','schedule_image_url','banner_url','instructions','home_line_1','home_line_2','home_line_3','home_line_4')")),
            'statistics'=>rows("SELECT a.grade,COUNT(*) total,SUM(DATE(DATE_ADD(a.created_at,INTERVAL 7 HOUR))=DATE(DATE_ADD(UTC_TIMESTAMP(),INTERVAL 7 HOUR))) today FROM applications a JOIN system_state s ON s.active_year_id=a.year_id GROUP BY a.grade"),
        ]);
        return Inertia::render('Home',$data);
    }
    public function legacy(Request $request,string $mode):mixed {return Inertia::render('Workspace',['mode'=>$mode]);}
}
