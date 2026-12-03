<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Persists the complete application and PDF job in one database transaction. */
class RegistrationService {
    public function register(array $payload,string $idempotencyKey):array {
        limitRate('register',30);
        $national=fieldString($payload,'idcard',13,true);
        if(!validCitizenId($national))fail(422,'INVALID_ID','กรุณาใส่บัตรประชาชนให้ถูกต้อง');
        $data=personalData($payload);
        $programId=intv($payload,'program_id');
        if(!preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$idempotencyKey))fail(400,'IDEMPOTENCY_REQUIRED','กรุณาโหลดฟอร์มใหม่แล้วลองอีกครั้ง');
        $access=fieldString($payload,'access_code',128);
        if($access!==''&&strlen($access)<12)fail(422,'ACCESS_CODE_MIN_12');
        $hash=password_hash($access!==''?$access:bin2hex(random_bytes(32)),PASSWORD_ARGON2ID);
        unset($payload['_token'],$payload['_submission_key']);ksort($payload);
        $requestHash=lookup(json_encode($payload,JSON_THROW_ON_ERROR));
        $keyHash=lookup('idem:'.$idempotencyKey);

        return DB::transaction(function()use($national,$data,$programId,$hash,$requestHash,$keyHash){
            // The query builder qualifies duplicate-key writes and binds binary hashes.
            DB::table('idempotency_keys')->insertOrIgnore(['key_hash'=>$keyHash,'request_hash'=>$requestHash,'expires_at'=>gmdate('Y-m-d H:i:s',time()+86400)]);
            $idempotency=DB::table('idempotency_keys')->where('key_hash',$keyHash)->lockForUpdate()->first();
            if(!$idempotency)throw new \RuntimeException('IDEMPOTENCY_NOT_PERSISTED');
            if(!hash_equals($idempotency->request_hash,$requestHash))fail(409,'IDEMPOTENCY_CONFLICT','ข้อมูลการส่งเปลี่ยนไป กรุณาลองส่งใหม่');
            if($idempotency->application_id){
                $existing=DB::table('applications')->where('id',$idempotency->application_id)->first();
                if(!$existing)throw new \RuntimeException('IDEMPOTENCY_APPLICATION_MISSING');
                return $this->result($existing);
            }
            $state=DB::table('system_state')->where('id',1)->lockForUpdate()->first();
            $program=DB::table('programs as p')->join('rounds as r','r.id','=','p.round_id')
                ->join('year_grades as g',fn($join)=>$join->on('g.year_id','=','r.year_id')->on('g.grade','=','p.grade'))
                ->where('p.id',$programId)->select('p.*','r.year_id','r.type','r.is_open as round_open','r.opens_at','r.closes_at','g.is_open as grade_open')->lockForUpdate()->first();
            $now=gmdate('Y-m-d H:i:s');
            if(!$state||!$program||!$program->active||$state->frozen||$program->round_id!=$state->active_round_id||$program->year_id!=$state->active_year_id
                ||!$program->round_open||!$program->grade_open||($program->opens_at&&$program->opens_at>$now)||($program->closes_at&&$program->closes_at<=$now)
                ||($program->type==='OLD_M3'&&(int)$program->grade!==4))fail(409,'ADMISSION_CLOSED','รอบหรือระดับชั้นนี้ยังไม่เปิดรับสมัคร');

            $identityHash=lookup($national);
            DB::table('applicants')->insertOrIgnore(['identity_lookup'=>$identityHash,'identity_cipher'=>enc($national)]);
            $person=DB::table('applicants')->where('identity_lookup',$identityHash)->lockForUpdate()->first();
            if(!$person)throw new \RuntimeException('APPLICANT_NOT_PERSISTED');
            if(DB::table('applications')->where('year_id',$program->year_id)->where('applicant_id',$person->id)->exists())fail(409,'DUPLICATE_APPLICATION','มีใบสมัครในปีการศึกษานี้แล้ว กรุณาใช้เมนูตรวจสอบใบสมัคร');
            $sequences=DB::table('number_sequences')->where('round_id',$program->round_id)->where('active',1)->lockForUpdate()->get();
            if($sequences->count()!==1)fail(409,'SEQUENCE_CONFIGURATION','การตั้งค่าเลขสมัครไม่ครบ กรุณาติดต่อเจ้าหน้าที่');
            $sequence=$sequences->first();$numbers=app(AdmissionNumberService::class);
            $number=$numbers->availableNumber((int)$sequence->year_id,$sequence->prefix,(int)$sequence->last_number+1);
            if($number===null)fail(409,'SEQUENCE_EXHAUSTED');
            $code=$numbers->code($sequence->prefix,$number);
            DB::table('number_sequences')->where('year_id',$sequence->year_id)->where('prefix',$sequence->prefix)->update(['last_number'=>$number]);
            $publicId=random_bytes(16);
            $id=DB::table('applications')->insertGetId(['public_id'=>$publicId,'applicant_id'=>$person->id,'year_id'=>$program->year_id,'round_id'=>$program->round_id,'grade'=>$program->grade,'program_id'=>$programId,'admission_code'=>$code,'access_hash'=>$hash]);
            saveDetails($id,$data);
            DB::table('status_history')->insert(['application_id'=>$id,'new_status'=>'PENDING']);
            queuePdf($id,1);
            DB::table('idempotency_keys')->where('key_hash',$keyHash)->update(['application_id'=>$id]);
            return ['public_id'=>bin2hex($publicId),'admission_code'=>$code,'status'=>'PENDING','document_status'=>'QUEUED'];
        },3);
    }

    private function result(object $application):array {
        return ['public_id'=>bin2hex($application->public_id),'admission_code'=>$application->admission_code,'status'=>$application->status,'document_status'=>'QUEUED'];
    }
}
