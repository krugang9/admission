<?php
namespace App\Http\Controllers;
use App\Services\LegacyRuntime;
use Illuminate\Http\Request;
class LegacyApiController extends Controller {
    public function __invoke(Request $request,LegacyRuntime $runtime,string $path=''):mixed {
        return $runtime->run($request,function()use($request,$path){$method=$request->method();$path='/'.ltrim($path,'/');require base_path('app/legacy-routes.php');});
    }
}
