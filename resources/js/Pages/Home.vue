<script setup>
import {computed,nextTick,onMounted,ref} from 'vue';
import {Head,Link} from '@inertiajs/vue3';
import PortalLayout from '../Layouts/PortalLayout.vue';
import RegistrationForm from '../Components/RegistrationForm.vue';
import PublicApplicants from '../Components/PublicApplicants.vue';
import {appUrl} from '../lib.js';
const props=defineProps({state:Object,programs:Array,settings:Array,statistics:Array});
const settings=computed(()=>Object.fromEntries(props.settings.map(s=>[s.key,s.value])));
const round=computed(()=>props.state.rounds.find(r=>String(r.id)===String(props.state.system?.active_round_id)));
const roundName=computed(()=>({SPECIAL:'ห้องเรียนพิเศษ',GENERAL:'ห้องเรียนทั่วไป',OLD_M3:'ม.3 เดิม'})[round.value?.type]||'ยังไม่กำหนด');
const open=computed(()=>{const r=round.value;if(!r)return false;const date=v=>Date.parse(v.replace(' ','T')+'Z');return !!Number(r.is_open)&&!Number(props.state.system?.frozen)&&(!r.opens_at||date(r.opens_at)<=Date.now())&&(!r.closes_at||date(r.closes_at)>Date.now());});
const grade=ref(null),area=ref();
const gradeOpen=g=>open.value&&props.state.grades.some(s=>Number(s.grade)===g&&Number(s.is_open))&&props.programs.some(p=>Number(p.grade)===g);
const count=(g,key)=>props.statistics.filter(s=>!g||Number(s.grade)===g).reduce((sum,s)=>sum+Number(s[key]||0),0).toLocaleString('th-TH');
const image=value=>{try{const url=new URL(value,new URL(appUrl('/'),location.origin));return ['http:','https:'].includes(url.protocol)?url.href:'';}catch{return '';}};
async function select(g){if(grade.value&&grade.value!==g&&!confirm('เปลี่ยนระดับชั้นจะล้างข้อมูลที่กรอกไว้ ยืนยันหรือไม่?'))return;grade.value=g;await nextTick();area.value?.scrollIntoView({behavior:'smooth'});}
onMounted(()=>{const g=Number(new URLSearchParams(location.search).get('grade'));if([1,4].includes(g)&&gradeOpen(g))select(g);});
</script>
<template>
  <Head title="สมัครเรียน"/><PortalLayout>
    <section class="home-hero card border-0 shadow-sm text-center mb-4"><div class="card-body p-4 p-md-5"><img v-if="settings.logo_url" :src="image(settings.logo_url)" alt="ตราโรงเรียน" class="school-logo mb-3"><h1 class="h3 fw-bold text-primary">{{settings.home_line_1??((settings.web_title||'ระบบรับสมัครนักเรียนออนไลน์')+' ปีการศึกษา '+(state.system?.year_be||''))}}</h1><p class="h5">{{settings.home_line_2??settings.school_name??'โรงเรียนแก่นนครวิทยาลัย'}}</p><p v-if="settings.home_line_3" class="text-danger fw-semibold mb-1">{{settings.home_line_3}}</p><p v-if="settings.home_line_4||settings.instructions" class="text-secondary mb-0">{{settings.home_line_4??settings.instructions}}</p></div></section>
    <section class="card lookup-card border-0 mb-4"><div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3"><div><h2 class="h5 text-primary">ค้นหาข้อมูลสมัครเรียน</h2><p class="mb-0 text-secondary">ตรวจสอบ แก้ไข และพิมพ์ใบสมัครด้วยเลขประจำตัวประชาชน</p></div><Link :href="appUrl('/search')" class="btn btn-primary">ค้นหาข้อมูล</Link></div></section>
    <div class="alert d-flex justify-content-between gap-3" :class="open?'alert-success':'alert-warning'"><strong>รอบรับสมัคร: {{roundName}}</strong><span>{{open?'เปิดรับสมัคร':'ปิดรับสมัคร'}}</span></div>
    <div class="row g-3 mb-4"><div v-for="g in [1,4]" :key="g" class="col-md-6"><button type="button" class="grade-card btn w-100 text-start text-white p-4" :class="g===1?'grade-blue':'grade-pink'" :disabled="!gradeOpen(g)" @click="select(g)"><strong class="display-6 fw-bold d-block">ม.{{g}}</strong><span class="d-block mt-2 mb-3">สมัครเรียนชั้นมัธยมศึกษาปีที่ {{g}}</span><span class="badge rounded-pill text-bg-light">{{gradeOpen(g)?'คลิกเพื่อสมัคร →':'ยังไม่เปิดรับสมัคร'}}</span></button></div></div>
    <section class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mb-4" aria-label="สถิติผู้สมัคร"><div v-for="[label,g,key] in [['ม.1 ทั้งหมด',1,'total'],['ม.4 ทั้งหมด',4,'total'],['รวมทั้งหมด',0,'total'],['ม.1 วันนี้',1,'today'],['ม.4 วันนี้',4,'today'],['รวมวันนี้',0,'today']]" :key="label" class="col"><div class="card border-0 h-100"><div class="card-body"><strong class="h3 text-success d-block">{{count(g,key)}} <small class="fs-6">คน</small></strong><span class="small text-secondary">{{label}}</span></div></div></div></section>
    <div ref="area"><RegistrationForm v-if="grade" :key="grade" :grade="grade" :programs="programs" @cancel="grade=null"/></div>
    <PublicApplicants/>
    <section v-if="settings.schedule_image_url" class="card border-0 mt-4"><div class="card-body p-4"><h2 class="h4">ปฏิทินรับสมัคร</h2><img :src="image(settings.schedule_image_url)" alt="ปฏิทินรับสมัครนักเรียน" class="img-fluid rounded"></div></section>
    <img v-if="settings.banner_url" :src="image(settings.banner_url)" alt="แบนเนอร์ประชาสัมพันธ์" class="img-fluid rounded mt-4">
  </PortalLayout>
</template>
