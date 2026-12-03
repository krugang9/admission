<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append:[\App\Http\Middleware\SecurityHeaders::class,\App\Http\Middleware\HandleInertiaRequests::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([\ApiError::class]);
        // QueryException messages can contain SQL bindings; render a redacted reference instead.
        $exceptions->report(function (\PDOException $error) {return false;});
        $exceptions->dontFlash(['password','current_password','new_password','idcard','birthday','birth_date','access_code']);
        $exceptions->render(function (\ApiError $error, \Illuminate\Http\Request $request) {
            if($request->is('api/*'))return response()->json(['success'=>false,'error'=>['code'=>$error->codeName,'message'=>$error->getMessage()]],$error->status);
            if($request->method()!=='GET')return redirect()->back()->withErrors(['application'=>$error->getMessage()]);
            return response($error->getMessage(),$error->status);
        });
        $exceptions->render(function (\PDOException $error, \Illuminate\Http\Request $request) {
            $reference=(string)\Illuminate\Support\Str::uuid();$info=$error->errorInfo??[];
            \Illuminate\Support\Facades\Log::error('Admission database failure',['reference'=>$reference,'sqlstate'=>$info[0]??$error->getCode(),'driver'=>$info[1]??null]);
            $message='บันทึกข้อมูลไม่สำเร็จ กรุณาติดต่อเจ้าหน้าที่ พร้อมรหัสอ้างอิง '.$reference;
            if($request->is('api/*'))return response()->json(['success'=>false,'error'=>['code'=>'DATABASE_ERROR','message'=>$message,'reference'=>$reference]],500);
            return redirect()->back()->withErrors(['application'=>$message]);
        });
    })->create();
