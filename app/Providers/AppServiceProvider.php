<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if(!defined('KNW_LARAVEL'))define('KNW_LARAVEL',true);
        require_once base_path('app/bootstrap.php');
        foreach(['admission','admin','extended','integration','production','banner','logo','identity-check','application-print','script-parity','admin-workspace'] as $module)require_once base_path('app/'.$module.'.php');
    }
}
