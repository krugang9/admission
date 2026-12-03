<?php
namespace App\Http\Controllers;
use App\Services\LegacyRuntime;
use App\Services\RegistrationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
class RegistrationController extends Controller {
    public function store(Request $request,RegistrationService $service,LegacyRuntime $runtime):mixed {
        if(strlen($request->getContent())>131072)fail(413,'BODY_TOO_LARGE');
        $result=$runtime->run($request,fn()=>$service->register($request->except(['_token']),$request->header('Idempotency-Key',(string)$request->input('_submission_key',''))));
        if($request->is('api/*'))return response()->json(['success'=>true,'data'=>$result],201);
        $request->session()->put('registered_application',$result);
        return to_route('registration.success');
    }
    public function success(Request $request):mixed {
        $application=$request->session()->get('registered_application');
        if(!$application)return to_route('home');
        return Inertia::render('RegistrationSuccess',['application'=>$application]);
    }
}
