<?php
namespace App\Services;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\HttpResponseException;
class LegacyRuntime {
    public function run(Request $request,callable $callback):mixed {
        $previousGet=$_GET;$previousFiles=$_FILES;$previousServer=$_SERVER;$previousSession=$_SESSION??[];
        $_GET=$request->query();$_SERVER=array_replace($_SERVER,$request->server->all());$_SESSION=$request->session()->get('admission',[]);
        $_FILES=$request->files->all();
        foreach($request->allFiles() as $key=>$file){if($file instanceof \Illuminate\Http\UploadedFile)$_FILES[$key]=['name'=>$file->getClientOriginalName(),'tmp_name'=>$file->getPathname(),'type'=>$file->getMimeType(),'error'=>$file->getError(),'size'=>$file->getSize()];}
        try{return $callback();}
        catch(HttpResponseException $exception){return $exception->getResponse();}
        finally{$request->session()->put('admission',$_SESSION);$_GET=$previousGet;$_FILES=$previousFiles;$_SERVER=$previousServer;$_SESSION=$previousSession;}
    }
}
