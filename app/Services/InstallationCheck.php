<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
class InstallationCheck {
    public function report():array {
        $checks=[];
        foreach(['pdo_mysql','sodium','mbstring','gd','curl','openssl','zip'] as $extension)$checks['extension.'.$extension]=extension_loaded($extension);
        try{$checks['data_key']=strlen(keyBytes())===32;}catch(\Throwable){$checks['data_key']=false;}
        foreach(['framework/sessions','framework/views','logs'] as $directory)$checks['storage.'.$directory]=is_writable(storage_path($directory));
        $schema=[
            'idempotency_keys'=>['key_hash','request_hash','application_id','expires_at'],
            'system_state'=>['id','active_year_id','active_round_id','frozen'],
            'programs'=>['id','round_id','grade','active'],'rounds'=>['year_id','type','is_open','opens_at','closes_at'],
            'year_grades'=>['year_id','grade','is_open'],'applicants'=>['id','identity_lookup','identity_cipher'],
            'applications'=>['id','public_id','applicant_id','year_id','round_id','grade','program_id','admission_code','access_hash'],
            'application_profiles'=>['first_name','last_name','birth_date','race_cipher','disability_cipher'],
            'application_addresses'=>['application_id','postal_code'],
            'application_education'=>['application_id','school_subdistrict','school_district','school_postal_code'],
            'application_contacts'=>['application_id','contact_type','full_name','phone','relationship'],
            'number_sequences'=>['year_id','prefix','round_id','last_number','active'],
            'status_history'=>['application_id','new_status'],'jobs'=>['application_id','document_version','kind','dedupe_key','state'],
        ];
        try{
            foreach($schema as $table=>$columns)$checks['schema.'.$table]=Schema::hasColumns($table,$columns);
            $engines=DB::select('SELECT TABLE_NAME,ENGINE FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE()');
            foreach($engines as $table)if(isset($schema[$table->TABLE_NAME]))$checks['transaction.'.$table->TABLE_NAME]=strtoupper($table->ENGINE)==='INNODB';
        }catch(\Throwable){$checks['database']=false;}
        return ['ready'=>!in_array(false,$checks,true),'checks'=>$checks];
    }
}
