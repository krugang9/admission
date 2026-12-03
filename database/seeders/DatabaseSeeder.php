<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class DatabaseSeeder extends Seeder {
    public function run():void {
        if(DB::table('academic_years')->exists())throw new \RuntimeException('Seed is only for a fresh installation; existing years must be preserved.');
        DB::unprepared(file_get_contents(database_path('seed_2570.sql')));
    }
}
