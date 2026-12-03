<script setup>
import {computed,onUnmounted,ref} from 'vue';
import {useForm} from '@inertiajs/vue3';
import ApplicantFields from './ApplicantFields.vue';
import {api,appUrl,validCitizenId} from '../lib.js';
const props=defineProps({grade:Number,programs:Array});
const emit=defineEmits(['cancel']);
const form=useForm({});const element=ref();const idcard=ref('');const program=ref('');const confirmed=ref('');const dialog=ref();
const feedback=ref('');const duplicate=ref(false);const checking=ref(false);const localError=ref('');
let timer,controller,checkPromise,lastPayload='',key=crypto.randomUUID();
const choices=computed(()=>props.programs.filter(p=>Number(p.grade)===props.grade));
function choose(){if(program.value)dialog.value.showModal();else confirmed.value='';}
function accept(){confirmed.value=program.value;dialog.value.close();}
function cancelChoice(){program.value=confirmed.value;dialog.value.close();}
function checkId(){
  clearTimeout(timer);controller?.abort();duplicate.value=false;checking.value=false;feedback.value='';
  idcard.value=idcard.value.replace(/[^0-9]/g,'').slice(0,13);
  if(!idcard.value)return;
  if(!validCitizenId(idcard.value)){feedback.value='กรุณากรอกเลขบัตรประชาชน 13 หลักให้ถูกต้อง';return;}
  checking.value=true;feedback.value='กำลังตรวจสอบการสมัครซ้ำ…';
  timer=setTimeout(()=>{
    const value=idcard.value;controller=new AbortController();
    checkPromise=api('/applications/identity-check','POST',{idcard:value},{signal:controller.signal})
      .then(result=>{if(idcard.value!==value)return;duplicate.value=result.registered;feedback.value=result.registered?'เลขบัตรนี้สมัครในปีการศึกษานี้แล้ว กรุณาใช้เมนูตรวจสอบใบสมัคร':'เลขบัตรประชาชนนี้สามารถใช้สมัครได้';})
      .catch(error=>{if(error.name!=='AbortError')feedback.value='ตรวจสอบล่วงหน้าไม่สำเร็จ ระบบจะตรวจอีกครั้งเมื่อบันทึก';})
      .finally(()=>{if(idcard.value===value)checking.value=false;});
  },350);
}
async function submit(){
  localError.value='';
  if(!validCitizenId(idcard.value)){localError.value='กรุณาตรวจสอบเลขบัตรประชาชน';return;}
  if(checking.value){localError.value='กำลังตรวจสอบเลขบัตรประชาชน กรุณารอสักครู่';return;}
  if(duplicate.value){localError.value=feedback.value;return;}
  if(program.value!==confirmed.value){localError.value='กรุณายืนยันโครงการที่ต้องการสมัคร';return;}
  const data=Object.fromEntries(new FormData(element.value));data.program_id=Number(data.program_id);
  const serial=JSON.stringify(data);if(lastPayload&&lastPayload!==serial)key=crypto.randomUUID();lastPayload=serial;
  form.transform(()=>({...data,_submission_key:key})).post(appUrl('/applications'),{preserveScroll:true,headers:{'Idempotency-Key':key},onError:()=>element.value.querySelector('[role=alert]')?.scrollIntoView({behavior:'smooth',block:'center'})});
}
onUnmounted(()=>{clearTimeout(timer);controller?.abort();});
</script>
<template>
  <section class="card border-0 shadow-sm registration-card">
    <div class="card-body p-3 p-md-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4"><h2 class="h4 mb-0">สมัครเรียนชั้นมัธยมศึกษาปีที่ {{grade}}</h2><button type="button" class="btn btn-outline-secondary btn-sm" :disabled="form.processing" @click="emit('cancel')">กลับไปเลือกระดับชั้น</button></div>
      <form ref="element" @submit.prevent="submit">
        <div v-if="localError||Object.keys(form.errors).length" class="alert alert-danger" role="alert" tabindex="-1"><div v-if="localError">{{localError}}</div><div v-for="(error,index) in form.errors" :key="index">{{error}}</div></div>
        <div class="row g-3 mb-4">
          <div class="col-md-8"><label class="form-label" for="program">โครงการที่ต้องการสมัคร *</label><select id="program" v-model="program" name="program_id" class="form-select" required @change="choose"><option value="">-- กรุณาเลือกโครงการ --</option><option v-for="p in choices" :key="p.id" :value="String(p.id)">{{p.name}}</option></select></div>
          <div class="col-md-4"><label class="form-label" for="idcard">เลขบัตรประชาชน 13 หลัก *</label><input id="idcard" v-model="idcard" name="idcard" class="form-control" inputmode="numeric" maxlength="13" required :aria-invalid="!!idcard&&(!validCitizenId(idcard)||duplicate)" aria-describedby="citizen-feedback" @input="checkId"><small id="citizen-feedback" class="d-block mt-2" :class="duplicate?'text-danger':'text-secondary'" role="status">{{feedback}}</small></div>
        </div>
        <ApplicantFields/>
        <div class="border-top pt-4"><button type="submit" class="btn btn-success btn-lg" :disabled="form.processing||checking||duplicate"><span v-if="form.processing" class="spinner-border spinner-border-sm me-2"/>{{form.processing?'กำลังบันทึก…':'ยืนยันการสมัคร'}}</button><p class="text-secondary small mt-2 mb-0">ตรวจสอบข้อมูลให้ถูกต้องก่อนยืนยันการสมัคร</p></div>
      </form>
    </div>
    <dialog ref="dialog" class="program-dialog" @cancel.prevent="cancelChoice"><div class="p-4"><h3 class="h5">ยืนยันโครงการที่สมัคร</h3><p class="my-3">คุณต้องการสมัคร {{choices.find(p=>String(p.id)===program)?.name}} ใช่หรือไม่</p><div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-outline-secondary" @click="cancelChoice">ไม่ใช่ เลือกใหม่</button><button type="button" class="btn btn-primary" @click="accept">ใช่ สมัครโครงการนี้</button></div></div></dialog>
  </section>
</template>
