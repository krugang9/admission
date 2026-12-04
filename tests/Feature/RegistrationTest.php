<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RegistrationTest extends TestCase {
    private int $program;
    protected function setUp():void {
        parent::setUp();
        // All fixtures and cleanup are restricted to the explicitly guarded test database.
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach(DB::select('SHOW TABLES') as $row){$name=array_values((array)$row)[0];if($name!=='migrations')DB::table($name)->truncate();}
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        DB::table('system_state')->insert(['id'=>1]);
        DB::table('pdf_templates')->insert(['id'=>1,'name'=>'KNW A4','version'=>41,'template_key'=>'knw-v1','active'=>1]);
        DB::unprepared(file_get_contents(database_path('seed_2570.sql')));
        DB::table('rounds')->where('id',1)->update(['is_open'=>1]);DB::table('year_grades')->update(['is_open'=>1]);
        $this->program=(int)DB::table('programs')->where('grade',1)->where('round_id',1)->value('id');
    }
    private function payload():array {
        return ['program_id'=>$this->program,'idcard'=>'1234567890121','prefix'=>'เด็กชาย','name'=>'ทดสอบ','lastname'=>'ระบบรับสมัคร','birthday'=>'2014-01-02','race'=>'ไทย','nationality'=>'ไทย','religion'=>'พุทธ','blood_group'=>'O','disability'=>'ไม่พิการ','student_phone'=>'0812345678','house_no'=>'99','village_no'=>'1','village'=>'ทดสอบ','road'=>'ทดสอบ','alley'=>'','district'=>'ในเมือง','amphoe'=>'เมืองขอนแก่น','province'=>'ขอนแก่น','zipcode'=>'40000','school'=>'สถานศึกษาทดสอบ','province1'=>'ขอนแก่น','gpa'=>'3.75','district1'=>'ในเมือง','amphoe1'=>'เมืองขอนแก่น','zipcode1'=>'40000','father'=>'นาย ทดสอบ','father_occupation'=>'ครู','father_phone'=>'0811111111','mother'=>'นาง ทดสอบ','mother_occupation'=>'ครู','mother_phone'=>'0822222222','parent'=>'นาย ทดสอบ','parent_occupation'=>'ครู','parent_phone'=>'0811111111','relationship'=>'บิดา'];
    }
    private function submit(?string $key=null,?array $payload=null):\Illuminate\Testing\TestResponse {
        return $this->postJson('/api/v1/applications',$payload??$this->payload(),['Idempotency-Key'=>$key??(string)Str::uuid()]);
    }
    public function test_application_is_saved_with_all_related_records():void {
        $result=$this->submit()->assertCreated()->assertJsonPath('success',true)->assertJsonPath('data.admission_code','7010001');
        $this->assertDatabaseCount('applications',1);$this->assertDatabaseCount('applicants',1);
        $this->assertDatabaseCount('application_profiles',1);$this->assertDatabaseCount('application_addresses',1);$this->assertDatabaseCount('application_education',1);$this->assertDatabaseCount('application_contacts',3);
        $this->assertDatabaseHas('status_history',['new_status'=>'PENDING']);$this->assertDatabaseHas('jobs',['kind'=>'PDF','state'=>'QUEUED']);
        $person=DB::table('applicants')->first();$this->assertSame('1234567890121',dec($person->identity_cipher));$this->assertNotSame('1234567890121',$person->identity_cipher);
        $this->assertSame(1,(int)DB::table('number_sequences')->where('round_id',1)->value('last_number'));
        $this->assertDatabaseHas('idempotency_keys',['application_id'=>DB::table('applications')->value('id')]);
    }
    public function test_retry_returns_the_same_application_without_consuming_a_number():void {
        $key=(string)Str::uuid();$first=$this->submit($key)->assertCreated();$second=$this->submit($key)->assertCreated();
        $this->assertSame($first->json('data.public_id'),$second->json('data.public_id'));$this->assertDatabaseCount('applications',1);$this->assertDatabaseCount('jobs',1);
        $this->assertSame(1,(int)DB::table('number_sequences')->where('round_id',1)->value('last_number'));
    }
    public function test_duplicate_identity_is_rejected_and_transaction_is_rolled_back():void {
        $this->submit()->assertCreated();$this->submit()->assertStatus(409)->assertJsonPath('error.code','DUPLICATE_APPLICATION');
        $this->assertDatabaseCount('applications',1);$this->assertDatabaseCount('idempotency_keys',1);
    }
    public function test_changed_payload_cannot_reuse_a_submission_key():void {
        $key=(string)Str::uuid();$this->submit($key)->assertCreated();$payload=$this->payload();$payload['name']='เปลี่ยนชื่อ';
        $this->submit($key,$payload)->assertStatus(409)->assertJsonPath('error.code','IDEMPOTENCY_CONFLICT');
        $this->assertDatabaseCount('applications',1);
    }
    public function test_closed_round_or_grade_and_invalid_program_cannot_create_records():void {
        DB::table('rounds')->where('id',1)->update(['is_open'=>0]);$this->submit()->assertStatus(409)->assertJsonPath('error.code','ADMISSION_CLOSED');
        DB::table('rounds')->where('id',1)->update(['is_open'=>1]);DB::table('year_grades')->where('grade',1)->update(['is_open'=>0]);$this->submit()->assertStatus(409);
        DB::table('year_grades')->update(['is_open'=>1]);$payload=$this->payload();$payload['program_id']=2147483647;$this->submit(null,$payload)->assertStatus(409);
        $this->assertDatabaseCount('applications',0);$this->assertDatabaseCount('applicants',0);$this->assertDatabaseCount('idempotency_keys',0);
    }
    public function test_failure_after_inserting_application_rolls_back_every_table_and_number():void {
        DB::statement("CREATE TRIGGER knw_test_registration_failure BEFORE INSERT ON application_contacts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='forced test failure'");
        try{$this->submit()->assertStatus(500)->assertJsonPath('error.code','DATABASE_ERROR');}
        finally{DB::statement('DROP TRIGGER knw_test_registration_failure');}
        foreach(['applications','applicants','application_profiles','application_addresses','application_education','application_contacts','status_history','jobs','idempotency_keys'] as $table)$this->assertDatabaseCount($table,0);
        $this->assertSame(0,(int)DB::table('number_sequences')->where('round_id',1)->value('last_number'));
        $this->submit()->assertCreated()->assertJsonPath('data.admission_code','7010001');
    }
    public function test_invalid_id_and_missing_submission_key_do_not_write_application():void {
        $payload=$this->payload();$payload['idcard']='1234567890122';$this->submit(null,$payload)->assertStatus(422)->assertJsonPath('error.code','INVALID_ID');
        $this->postJson('/api/v1/applications',$this->payload())->assertStatus(400)->assertJsonPath('error.code','IDEMPOTENCY_REQUIRED');$this->assertDatabaseCount('applications',0);
    }
    public function test_inertia_form_redirects_to_a_real_success_page_only_after_saving():void {
        $response=$this->post('/applications',$this->payload()+['_submission_key'=>(string)Str::uuid()]);$response->assertRedirect('/application/success');
        $this->get('/application/success')->assertOk()->assertSee('RegistrationSuccess')->assertSee('7010001');$this->assertDatabaseCount('applications',1);
    }
    public function test_existing_identity_can_be_verified_and_retrieved_using_the_legacy_api():void {
        $created=$this->submit()->assertCreated();
        $this->postJson('/api/v1/applications/identity-check',['idcard'=>'1234567890121'])->assertOk()->assertJsonPath('data.registered',true);
        $this->postJson('/api/v1/applications/identity-verify',['idcard'=>'1234567890121','birth_date'=>'2014-01-02'])->assertOk();
        $this->getJson('/api/v1/applications/'.$created->json('data.public_id'))->assertOk()->assertJsonPath('data.profile.first_name','ทดสอบ');
    }
    public function test_admin_login_session_permissions_and_editing_are_preserved():void {
        $created=$this->submit()->assertCreated();DB::table('users')->insert(['username'=>'admin-test','password_hash'=>password_hash('test-password',PASSWORD_ARGON2ID),'role'=>'ADMIN']);
        $this->getJson('/api/v1/admin/workspace/list')->assertStatus(401);
        $this->postJson('/api/v1/auth/login',['username'=>'admin-test','password'=>'test-password'])->assertOk();
        $this->getJson('/api/v1/admin/workspace/list')->assertOk()->assertJsonPath('data.total',1);
        $this->getJson('/api/v1/superadmin/users')->assertStatus(403);
        $this->patchJson('/api/v1/admin/applications/'.$created->json('data.public_id').'/status',['status'=>'APPROVED','version'=>1,'reason'=>''])->assertOk()->assertJsonPath('data.status','APPROVED');
        $this->postJson('/api/v1/applications/identity-verify',['idcard'=>'1234567890121','birth_date'=>'2014-01-02'])->assertStatus(403);
    }
    public function test_inertia_home_and_old_urls_remain_available():void {
        $this->get('/')->assertOk()->assertSee('Home')->assertSee('2570');
        foreach(['admin','superadmin','search'] as $page){$this->get('/'.$page)->assertOk()->assertSee('Workspace');$this->get('/'.$page.'.html')->assertRedirect('/'.$page);}
        $this->get('/verify.html?token=existing-qr-token')->assertRedirect('/verify?token=existing-qr-token');
        $this->getJson('/api/v1/applications/public')->assertOk()->assertJsonPath('data.total',0);
        $this->getJson('/api/index.php/v1/health')->assertOk()->assertJsonPath('data.status','ok');
    }
    public function test_upgrade_repairs_missing_registration_schema_without_resetting_applicants():void {
        $created=$this->submit()->assertCreated();$publicId=$created->json('data.public_id');
        $cipher=DB::table('applicants')->value('identity_cipher');
        DB::statement('DROP TABLE idempotency_keys');
        DB::statement('ALTER TABLE application_education DROP COLUMN school_subdistrict,DROP COLUMN school_district,DROP COLUMN school_postal_code');
        $migration=require database_path('migrations/2026_12_03_000001_adopt_admission_schema.php');$migration->up();
        $this->assertDatabaseCount('applications',1);$this->assertSame($cipher,DB::table('applicants')->value('identity_cipher'));
        $this->assertSame($publicId,bin2hex(DB::table('applications')->value('public_id')));
        $payload=$this->payload();$payload['idcard']='3420900985501';
        $this->submit(null,$payload)->assertCreated()->assertJsonPath('data.admission_code','7010002');
    }
    public function test_existing_hex_key_and_laravel_base64_key_use_the_same_data_key():void {
        $value='ข้อมูลเดิม';$encrypted=enc($value);$expected=lookup('1234567890121');
        config(['admission.data_key'=>'base64:'.base64_encode(hex2bin(str_repeat('ab',32)))]);
        $this->assertSame($value,dec($encrypted));$this->assertSame($expected,lookup('1234567890121'));
    }
    private function loginStaff(string $role='SUPER_ADMIN'):void {
        DB::table('users')->insertOrIgnore(['username'=>$role,'password_hash'=>password_hash('test-password',PASSWORD_ARGON2ID),'role'=>$role]);
        $this->postJson('/api/v1/auth/login',['username'=>$role,'password'=>'test-password'])->assertOk();
    }
    public function test_admin_workspace_search_accepts_thai_names_full_names_and_admission_codes():void {
        $this->submit()->assertCreated();$this->loginStaff('ADMIN');
        foreach(['ทด','ระบบรับสมัคร','เด็กชายทดสอบ ระบบรับสมัคร','7010001'] as $query){
            $params=http_build_query(['q'=>$query,'page'=>1,'limit'=>20,'sort'=>'date','direction'=>'desc']);
            $this->getJson('/api/v1/admin/workspace/list?'.$params)->assertOk()->assertJsonPath('data.total',1)->assertJsonPath('data.items.0.admission_code','7010001');
        }
        $this->getJson('/api/v1/admin/workspace/list?q='.urlencode('ไม่พบชื่อนี้'))->assertOk()->assertJsonPath('data.total',0);
    }
    public function test_name_search_works_in_lists_raw_data_and_public_search_with_filters():void {
        $this->submit()->assertCreated();$this->loginStaff('ADMIN');
        foreach(['/admin/workspace/list','/admin/workspace/raw','/admin/applications','/admin/script/raw','/applications/public'] as $path){
            foreach(['ทด','ระบบรับสมัคร','7010001'] as $query)$this->getJson('/api/v1'.$path.'?'.http_build_query(['q'=>$query]))->assertOk()->assertJsonPath('data.total',1);
            foreach(['ไม่พบข้อมูล','%','_','\\',"' OR 1=1 --"] as $query)$this->getJson('/api/v1'.$path.'?'.http_build_query(['q'=>$query]))->assertOk()->assertJsonPath('data.total',0);
        }
        DB::table('application_profiles')->update(['first_name'=>'Test นักเรียน']);
        $this->getJson('/api/v1/admin/workspace/list?q=Test&grade=1&status=PENDING')->assertOk()->assertJsonPath('data.total',1);
        $this->getJson('/api/v1/admin/workspace/list?q=Test&grade=4')->assertOk()->assertJsonPath('data.total',0);
        $this->getJson('/api/v1/admin/workspace/list?q=Test&status=APPROVED')->assertOk()->assertJsonPath('data.total',0);
        $this->getJson('/api/v1/admin/workspace/list?q=Test&page=2&limit=1')->assertOk()->assertJsonPath('data.total',1)->assertJsonCount(0,'data.items');
        $this->getJson('/api/v1/applications/public?q=701')->assertOk()->assertJsonPath('data.total',1);
    }
    public function test_sequence_reset_requires_superadmin_password_and_fresh_state():void {
        DB::table('number_sequences')->where('round_id',1)->update(['last_number'=>9]);
        $body=['year_id'=>1,'prefix'=>'701','last_number'=>9,'start_number'=>1,'password'=>'test-password'];
        $this->postJson('/api/v1/superadmin/sequences/1/reset',$body)->assertStatus(401);
        $this->loginStaff('ADMIN');
        $this->getJson('/api/v1/superadmin/sequences')->assertStatus(403);
        $this->postJson('/api/v1/superadmin/sequences/1/reset',$body)->assertStatus(403);
        $this->loginStaff();
        $this->postJson('/api/v1/superadmin/sequences/1/reset',array_replace($body,['password'=>'wrong']))->assertStatus(401)->assertJsonPath('error.code','CONFIRM_PASSWORD_FAILED');
        foreach([0,10000] as $start)$this->postJson('/api/v1/superadmin/sequences/1/reset',array_replace($body,['start_number'=>$start]))->assertStatus(422);
        foreach([['last_number'=>8],['prefix'=>'702'],['year_id'=>99999]] as $change)$this->postJson('/api/v1/superadmin/sequences/1/reset',array_replace($body,$change))->assertStatus(409);
        $this->assertSame(9,(int)DB::table('number_sequences')->where('round_id',1)->value('last_number'));
        $this->assertDatabaseMissing('audit_logs',['action'=>'RESET_SEQUENCE']);
        $this->postJson('/api/v1/superadmin/sequences/1/reset',$body)->assertOk()->assertJsonPath('data.next_code','7010001');
        $this->assertSame(0,(int)DB::table('number_sequences')->where('round_id',1)->value('last_number'));
        $this->assertDatabaseCount('applications',0);
        $audit=DB::table('audit_logs')->where('action','RESET_SEQUENCE')->first();
        $this->assertNotNull($audit);$this->assertStringNotContainsString('password',$audit->redacted_detail);
        $this->assertSame(9,json_decode($audit->redacted_detail,true)['previous_last_number']);
    }
    public function test_reset_reuses_available_numbers_and_skips_existing_applications():void {
        DB::table('number_sequences')->where('round_id',1)->update(['last_number'=>1]);
        $key=(string)Str::uuid();$existing=$this->submit($key)->assertCreated()->assertJsonPath('data.admission_code','7010002');
        DB::table('number_sequences')->where('round_id',1)->update(['last_number'=>9]);
        $this->loginStaff();
        $this->postJson('/api/v1/superadmin/sequences/1/reset',['year_id'=>1,'prefix'=>'701','last_number'=>9,'start_number'=>1,'password'=>'test-password'])
            ->assertOk()->assertJsonPath('data.next_code','7010001');
        $payload=$this->payload();$payload['idcard']='3420900985501';
        $this->submit(null,$payload)->assertCreated()->assertJsonPath('data.admission_code','7010001');
        $payload['idcard']='9999999999994';
        $this->submit(null,$payload)->assertCreated()->assertJsonPath('data.admission_code','7010003');
        $this->submit($key)->assertCreated()->assertJsonPath('data.public_id',$existing->json('data.public_id'))->assertJsonPath('data.admission_code','7010002');
        $this->assertDatabaseCount('applications',3);
        $this->assertSame(3,(int)DB::table('number_sequences')->where('round_id',1)->value('last_number'));
        $this->getJson('/api/v1/superadmin/sequences')->assertOk()->assertJsonFragment(['next_code'=>'7010004','first_available_code'=>'7010004','has_applications'=>true]);
    }
    public function test_sequence_reset_accepts_custom_start_and_rejects_an_exhausted_range():void {
        $this->loginStaff();
        $this->postJson('/api/v1/superadmin/sequences/1/reset',['year_id'=>1,'prefix'=>'701','last_number'=>0,'start_number'=>9999,'password'=>'test-password'])
            ->assertOk()->assertJsonPath('data.next_code','7019999');
        $this->submit()->assertCreated()->assertJsonPath('data.admission_code','7019999');
        $this->postJson('/api/v1/superadmin/sequences/1/reset',['year_id'=>1,'prefix'=>'701','last_number'=>9999,'start_number'=>9999,'password'=>'test-password'])
            ->assertStatus(409)->assertJsonPath('error.code','SEQUENCE_EXHAUSTED');
        $this->assertSame(9999,(int)DB::table('number_sequences')->where('round_id',1)->value('last_number'));
        $this->assertSame(0,(int)DB::table('number_sequences')->where('round_id',2)->value('last_number'));
        $this->assertDatabaseCount('applications',1);
    }
}
