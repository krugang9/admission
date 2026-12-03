<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        if(DB::getDriverName()!=='mysql')throw new RuntimeException('Admission requires MySQL or MariaDB.');
        $fresh=!Schema::hasTable('academic_years');
        $schema=file_get_contents(database_path('schema.sql'));
        $withEngine=fn(string $sql)=>preg_replace('/(CREATE TABLE [^;]+)\);/i','$1) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;',$sql);
        $schema=$withEngine($schema);
        if($fresh){
            $schema=preg_replace('/^(?:CREATE DATABASE|USE )[^;]*;\s*/m','',$schema);
            DB::unprepared($schema);
            DB::unprepared($withEngine(file_get_contents(database_path('migrations/002.sql'))));
            DB::unprepared($withEngine(file_get_contents(database_path('migrations/003_v4_1_complete_integration.sql'))));
            return;
        }
        // Adopt existing installations; create missing tables without resetting data.
        foreach([$schema,file_get_contents(database_path('migrations/002.sql')),file_get_contents(database_path('migrations/003_v4_1_complete_integration.sql'))] as $source){
            preg_match_all('/CREATE TABLE ([a-z_]+)\s*\([^;]+;/i',$source,$tables,PREG_SET_ORDER);
            foreach($tables as $table)if(!Schema::hasTable($table[1]))DB::unprepared($withEngine($table[0]));
        }
        foreach([
            'application_profiles'=>['disability_cipher'=>'VARBINARY(1024) NULL'],
            'application_education'=>['school_subdistrict'=>'VARCHAR(100) NULL','school_district'=>'VARCHAR(100) NULL','school_postal_code'=>'CHAR(5) NULL'],
            'applications'=>['access_hash'=>"VARCHAR(255) NOT NULL DEFAULT ''"],
            'rounds'=>['opens_at'=>'DATETIME NULL','closes_at'=>'DATETIME NULL'],
            'application_files'=>['mime_type'=>"VARCHAR(30) NOT NULL DEFAULT 'image/jpeg'"],
            'pdf_templates'=>['background_key'=>'VARCHAR(500) NULL'],
            'pdf_template_fields'=>['height_mm'=>'DECIMAL(7,2) NOT NULL DEFAULT 10.00'],
            'export_runs'=>['format'=>"ENUM('CSV','XLSX','PDF_ZIP') NOT NULL DEFAULT 'CSV'",'filename'=>'VARCHAR(255) NULL','row_count'=>'INT UNSIGNED NOT NULL DEFAULT 0','sha256'=>'BINARY(32) NULL'],
            'backup_runs'=>['file_count'=>'INT UNSIGNED NOT NULL DEFAULT 0','size_bytes'=>'BIGINT UNSIGNED NOT NULL DEFAULT 0','verified_at'=>'DATETIME(6) NULL'],
        ] as $table=>$columns){foreach($columns as $column=>$definition)if(!Schema::hasColumn($table,$column))DB::statement("ALTER TABLE `$table` ADD `$column` $definition");}
        DB::statement("ALTER TABLE documents MODIFY kind ENUM('PDF','QR','LEGACY_PDF') NOT NULL");
        DB::table('system_state')->insertOrIgnore(['id'=>1]);
    }
    public function down():void {throw new RuntimeException('This migration preserves admission records; restore a verified backup to revert.');}
};
