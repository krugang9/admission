<script setup>
import {computed,nextTick,onMounted,ref} from 'vue';
import {Head,router} from '@inertiajs/vue3';
import PortalLayout from '../Layouts/PortalLayout.vue';
import RegistrationForm from '../Components/RegistrationForm.vue';
import PublicApplicants from '../Components/PublicApplicants.vue';
import UiIcon from '../Components/UiIcon.vue';
import {appUrl,validCitizenId} from '../lib.js';
import '../../css/home.css';
const props=defineProps({state:Object,programs:Array,settings:Array,statistics:Array});
const settings=computed(()=>Object.fromEntries(props.settings.map(s=>[s.key,s.value])));
const round=computed(()=>props.state.rounds.find(r=>String(r.id)===String(props.state.system?.active_round_id)));
const roundName=computed(()=>({SPECIAL:'ห้องเรียนพิเศษ',GENERAL:'ห้องเรียนทั่วไป',OLD_M3:'ม.3 เดิม'})[round.value?.type]||'ยังไม่กำหนด');
const open=computed(()=>{const r=round.value;if(!r)return false;const date=v=>Date.parse(v.replace(' ','T')+'Z');return !!Number(r.is_open)&&!Number(props.state.system?.frozen)&&(!r.opens_at||date(r.opens_at)<=Date.now())&&(!r.closes_at||date(r.closes_at)>Date.now());});
const grade=ref(null),area=ref();
const lookupValue=ref(''),lookupError=ref('');
const stats=[{label:'ม.1 ทั้งหมด',grade:1,key:'total',color:'cyan',icon:'people'},{label:'ม.4 ทั้งหมด',grade:4,key:'total',color:'green',icon:'people'},{label:'รวมทั้งหมด',grade:0,key:'total',color:'orange',icon:'chart'},{label:'ม.1 วันนี้',grade:1,key:'today',color:'cyan',icon:'calendar'},{label:'ม.4 วันนี้',grade:4,key:'today',color:'green',icon:'calendar'},{label:'รวมวันนี้',grade:0,key:'today',color:'orange',icon:'clock'}];
const gradeOpen=g=>open.value&&props.state.grades.some(s=>Number(s.grade)===g&&Number(s.is_open))&&props.programs.some(p=>Number(p.grade)===g);
const count=(g,key)=>props.statistics.filter(s=>!g||Number(s.grade)===g).reduce((sum,s)=>sum+Number(s[key]||0),0).toLocaleString('th-TH');
const image=value=>{try{const url=new URL(value,new URL(appUrl('/'),location.origin));return ['http:','https:'].includes(url.protocol)?url.href:'';}catch{return '';}};
async function select(g){if(grade.value&&grade.value!==g&&!confirm('เปลี่ยนระดับชั้นจะล้างข้อมูลที่กรอกไว้ ยืนยันหรือไม่?'))return;grade.value=g;await nextTick();area.value?.scrollIntoView({behavior:'smooth'});}
function lookup(){lookupError.value='';if(!validCitizenId(lookupValue.value)){lookupError.value='กรุณาตรวจสอบเลขประจำตัวประชาชน 13 หลักให้ถูกต้อง';return;}try{sessionStorage.setItem('knw:lookup',lookupValue.value);}catch{}router.visit(appUrl('/search'));}
onMounted(()=>{const g=Number(new URLSearchParams(location.search).get('grade'));if([1,4].includes(g)&&gradeOpen(g))select(g);});
</script>
<template>
  <Head title="สมัครเรียน"/><PortalLayout><div class="home-landing">
    <section class="home-welcome text-center">
      <img v-if="settings.logo_url" :src="image(settings.logo_url)" alt="ตราโรงเรียน" class="home-school-logo">
      <div v-else class="home-school-symbol" aria-hidden="true"><UiIcon name="graduate"/></div>
      <h1>{{settings.home_line_1||((settings.web_title||('ระบบรับสมัครนักเรียน'+roundName))+' ปีการศึกษา '+(state.system?.year_be||''))}}</h1>
      <p class="home-school-name">{{settings.home_line_2||settings.school_name||'โรงเรียนแก่นนครวิทยาลัย'}}</p>
      <p v-if="settings.home_line_3" class="home-opening-date">{{settings.home_line_3}}</p>
      <p v-if="settings.home_line_4||settings.instructions" class="home-instructions">{{settings.home_line_4||settings.instructions}}</p>
    </section>
    <section class="home-lookup">
      <h2><UiIcon name="search"/>ค้นหา / ตรวจสอบใบสมัคร</h2>
      <p>ตรวจสอบ แก้ไข และพิมพ์ใบสมัคร</p>
      <form class="home-lookup-form" @submit.prevent="lookup">
        <div><label for="home-lookup-id">เลขประจำตัวประชาชน 13 หลัก</label><input id="home-lookup-id" v-model.trim="lookupValue" class="form-control" inputmode="numeric" autocomplete="off" maxlength="13" pattern="[0-9]{13}" required placeholder="กรอกเลขประจำตัวประชาชน 13 หลัก" :aria-invalid="!!lookupError" :aria-describedby="lookupError?'home-lookup-error':undefined" @input="lookupError=''"/></div>
        <button type="submit" class="btn btn-primary"><UiIcon name="search"/>ตรวจสอบ</button>
        <p v-if="lookupError" id="home-lookup-error" class="home-lookup-error" role="alert">{{lookupError}}</p>
      </form>
    </section>
    <div class="home-round" :class="open?'is-open':'is-closed'"><span><strong>รอบรับสมัคร:</strong> {{roundName}}</span><span class="home-round-state"><span class="home-round-dot"/>{{open?'เปิดรับสมัคร':'ปิดรับสมัคร'}}</span></div>
    <div class="home-grades"><button v-for="g in [1,4]" :key="g" type="button" class="home-grade-card" :class="g===1?'is-blue':'is-red'" :disabled="!gradeOpen(g)" @click="select(g)"><div class="home-grade-info"><strong><UiIcon name="graduate"/>ม.{{g}}</strong><span>สมัครเรียนชั้นมัธยมศึกษาปีที่ {{g}}</span></div><span class="home-grade-cta">{{gradeOpen(g)?'คลิกเพื่อสมัคร':'ยังไม่เปิดรับสมัคร'}}<UiIcon :name="gradeOpen(g)?'arrow':'lock'"/></span></button></div>
    <section class="home-statistics" aria-label="สถิติผู้สมัคร"><div v-for="stat in stats" :key="stat.label" class="home-stat" :class="'is-'+stat.color"><strong>{{count(stat.grade,stat.key)}} <small>คน</small></strong><span>{{stat.label}}</span><UiIcon :name="stat.icon" class="home-stat-icon"/></div></section>
    <div ref="area"><RegistrationForm v-if="grade" :key="grade" :grade="grade" :programs="programs" @cancel="grade=null"/></div>
    <PublicApplicants/>
    <section v-if="settings.schedule_image_url" class="card border-0 mt-4"><div class="card-body p-4"><h2 class="h4">ปฏิทินรับสมัคร</h2><img :src="image(settings.schedule_image_url)" alt="ปฏิทินรับสมัครนักเรียน" class="img-fluid rounded"></div></section>
    <img v-if="settings.banner_url" :src="image(settings.banner_url)" alt="แบนเนอร์ประชาสัมพันธ์" class="img-fluid rounded mt-4">
  </div></PortalLayout>
</template>
