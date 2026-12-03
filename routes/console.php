<?php
use App\Services\InstallationCheck;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schedule;

Artisan::command('admission:doctor',function(InstallationCheck $checker){
    $report=$checker->report();foreach($report['checks'] as $name=>$ok)$this->line(($ok?'OK ':'FAIL ').$name);
    $this->line('No applicant data was changed.');
    if(!$report['ready'])$this->error('Resolve the failed checks before accepting applications. Missing schema: php artisan migrate --force');
    return $report['ready']?0:1;
})->purpose('Check registration schema, PHP extensions, data key and storage without changing data');

Artisan::command('admission:create-admin {username}',function(){
    $username=$this->argument('username');if(DB::table('users')->where('username',$username)->exists()){$this->error('Username already exists.');return 1;}
    $password=$this->secret('Password (minimum 12 characters)');if(!is_string($password)||mb_strlen($password)<12){$this->error('Password minimum 12 characters.');return 1;}
    DB::table('users')->insert(['username'=>$username,'password_hash'=>password_hash($password,PASSWORD_ARGON2ID),'role'=>'SUPER_ADMIN']);$this->info('Super Admin created.');return 0;
})->purpose('Create an administrator for a fresh installation');

Artisan::command('admission:work-pdf {--limit=10}',function(){
    $limit=max(1,min(100,(int)$this->option('limit')));
    for($i=0;$i<$limit;$i++){
        if(!DB::table('jobs')->where('kind','PDF')->whereIn('state',['QUEUED','RUNNING'])->exists())break;
        $result=Process::path(base_path())->timeout(180)->run([PHP_BINARY,base_path('workers/pdf-worker.php')]);
        if(!$result->successful()){$this->error('PDF worker failed; inspect the private PHP log.');return 1;}
    }
    $this->info('PDF queue checked.');return 0;
})->purpose('Process the existing admission PDF queue');

Schedule::command('admission:work-pdf --limit=10')->everyMinute()->withoutOverlapping();
