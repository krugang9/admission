<?php
use App\Http\Controllers\LegacyApiController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\RegistrationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/',[PortalController::class,'index'])->name('home');
Route::post('/applications',[RegistrationController::class,'store'])->name('registration.store');
Route::get('/application/success',[RegistrationController::class,'success'])->name('registration.success');
foreach(['search','admin','superadmin'] as $page)Route::get('/'.$page,fn(\Illuminate\Http\Request $request)=>app(PortalController::class)->legacy($request,$page))->name($page);
Route::get('/verify',fn()=>Inertia::render('Verify'))->name('verify');
foreach(['index'=>'/','search'=>'/search','admin'=>'/admin','superadmin'=>'/superadmin','verify'=>'/verify'] as $old=>$destination)Route::get('/'.$old.'.html',fn(\Illuminate\Http\Request $request)=>redirect($destination.($request->getQueryString()?'?'.$request->getQueryString():'')));
Route::post('/api/v1/applications',[RegistrationController::class,'store']);
Route::any('/api/v1/{path?}',LegacyApiController::class)->where('path','.*');
Route::post('/api/index.php/v1/applications',[RegistrationController::class,'store']);
Route::any('/api/index.php/v1/{path?}',LegacyApiController::class)->where('path','.*');
