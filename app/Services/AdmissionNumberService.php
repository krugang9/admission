<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class AdmissionNumberService {
    public function code(string $prefix,int $number):string {
        return $prefix.str_pad((string)$number,4,'0',STR_PAD_LEFT);
    }

    /** Caller holds the system and sequence locks when allocating or resetting. */
    public function availableNumber(int $year,string $prefix,int $start):?int {
        $used=array_fill_keys(DB::table('applications')->where('year_id',$year)
            ->where('admission_code','like',$prefix.'%')->pluck('admission_code')->all(),true);
        for($number=$start;$number<=9999;$number++)if(!isset($used[$this->code($prefix,$number)]))return $number;
        return null;
    }

    public function listing():array {
        return DB::table('number_sequences')->get()->map(function($sequence){
            $next=$this->availableNumber((int)$sequence->year_id,$sequence->prefix,(int)$sequence->last_number+1);
            $first=$this->availableNumber((int)$sequence->year_id,$sequence->prefix,1);
            return [...(array)$sequence,'next_code'=>$next===null?null:$this->code($sequence->prefix,$next),
                'first_available_code'=>$first===null?null:$this->code($sequence->prefix,$first),
                'has_applications'=>DB::table('applications')->where('round_id',$sequence->round_id)->exists()];
        })->all();
    }

    public function reset(int $roundId,array $body,int $actor):array {
        limitRate('reset-sequence',8);
        $account=DB::table('users')->where('id',$actor)->where('active',1)->where('role','SUPER_ADMIN')->first();
        if(!$account)fail(403,'FORBIDDEN');
        if(!password_verify(fieldString($body,'password',255,true),$account->password_hash))
            fail(401,'CONFIRM_PASSWORD_FAILED','รหัสผ่าน Superadmin ไม่ถูกต้อง');
        $start=intv($body,'start_number',1,9999);
        $year=intv($body,'year_id');$expected=intv($body,'last_number',0,9999);
        $prefix=fieldString($body,'prefix',6,true);
        return DB::transaction(function()use($roundId,$actor,$start,$year,$expected,$prefix){
            // Same lock order as registration: state, round, then sequence.
            $state=DB::table('system_state')->where('id',1)->lockForUpdate()->first();
            $round=DB::table('rounds')->where('id',$roundId)->lockForUpdate()->first();
            if(!$state||!$round||$round->year_id!=$state->active_year_id||$round->year_id!=$year)
                fail(409,'INVALID_ROUND','รีเซ็ตได้เฉพาะรอบของปีการศึกษาปัจจุบัน กรุณาโหลดหน้าใหม่');
            $sequences=DB::table('number_sequences')->where('round_id',$roundId)->where('active',1)->lockForUpdate()->get();
            if($sequences->count()!==1)fail(409,'SEQUENCE_CONFIGURATION','การตั้งค่าลำดับเลขไม่ถูกต้อง');
            $sequence=$sequences->first();
            if($sequence->prefix!==$prefix||(int)$sequence->last_number!==$expected)
                fail(409,'STALE_SEQUENCE','ลำดับเลขเปลี่ยนแล้ว กรุณาโหลดหน้าใหม่ก่อนรีเซ็ต');
            $next=$this->availableNumber($year,$prefix,$start);
            if($next===null)fail(409,'SEQUENCE_EXHAUSTED','ไม่มีเลขว่างตั้งแต่ลำดับที่เลือก');
            DB::table('number_sequences')->where('year_id',$year)->where('prefix',$prefix)->update(['last_number'=>$start-1]);
            $code=$this->code($prefix,$next);
            DB::table('audit_logs')->insert(['actor_id'=>$actor,'action'=>'RESET_SEQUENCE','entity_type'=>'round','entity_id'=>(string)$roundId,
                'redacted_detail'=>json_encode(['year_id'=>$year,'prefix'=>$prefix,'previous_last_number'=>$expected,'new_last_number'=>$start-1,'next_code'=>$code],JSON_THROW_ON_ERROR)]);
            return ['saved'=>true,'next_code'=>$code,'start_number'=>$start];
        },3);
    }
}
