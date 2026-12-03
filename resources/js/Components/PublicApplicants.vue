<script setup>
import {onMounted,onUnmounted,ref,watch} from 'vue';
import {api} from '../lib.js';
const items=ref([]),total=ref(0),page=ref(1),limit=ref(25),search=ref(''),loading=ref(false),error=ref('');
let timer,ticket=0;const names={PENDING:'รอตรวจสอบ',PASSED:'ผ่าน',APPROVED:'อนุมัติ',FAILED:'ไม่ผ่าน',REJECTED:'ไม่อนุมัติ',CANCELLED:'ยกเลิก'};
async function load(){const current=++ticket;loading.value=true;error.value='';try{const result=await api('/applications/public?'+new URLSearchParams({page:page.value,limit:limit.value,q:search.value}));if(current!==ticket)return;items.value=result.items;total.value=result.total;}catch(e){if(current===ticket)error.value=e.message;}finally{if(current===ticket)loading.value=false;}}
watch([page,limit],load);watch(search,()=>{clearTimeout(timer);timer=setTimeout(()=>{if(page.value===1)load();else page.value=1;},350);});onMounted(load);onUnmounted(()=>{clearTimeout(timer);ticket++;});
</script>
<template>
  <section class="card border-0 shadow-sm mt-4"><div class="card-body p-3 p-md-4"><h2 class="h4 mb-4">รายชื่อผู้สมัครเรียน</h2>
    <div class="row justify-content-between g-3 mb-3"><div class="col-6 col-md-2"><label for="list-limit" class="form-label">แสดง</label><select id="list-limit" v-model="limit" class="form-select"><option v-for="n in [10,25,50,100]" :key="n" :value="n">{{n}} รายการ</option></select></div><div class="col-md-5"><label for="list-search" class="form-label">ค้นหา</label><input id="list-search" v-model="search" class="form-control" maxlength="100" placeholder="ค้นหาชื่อ นามสกุล หรือเลขสมัคร"></div></div>
    <p v-if="error" class="alert alert-danger" role="alert">{{error}}</p><p v-if="loading" role="status">กำลังโหลดข้อมูล…</p>
    <div class="table-responsive"><table class="table align-middle"><thead class="table-success"><tr><th>ลำดับ</th><th>สถานะ</th><th>เลขสมัคร</th><th>ชื่อ–สกุล</th><th>ระดับชั้น</th><th>วันที่สมัคร</th><th>โครงการที่สมัคร</th></tr></thead><tbody><tr v-for="(item,i) in items" :key="item.admission_code"><td>{{(page-1)*limit+i+1}}</td><td><span class="badge text-bg-light">{{names[item.status]}}</span></td><td>{{item.admission_code}}</td><td>{{item.prefix}}{{item.first_name}} {{item.last_name}}</td><td>ม.{{item.grade}}</td><td>{{new Date(item.created_at.replace(' ','T')+'Z').toLocaleDateString('th-TH',{timeZone:'Asia/Bangkok'})}}</td><td>{{item.program_name}}</td></tr><tr v-if="!loading&&!items.length"><td colspan="7" class="text-secondary py-4">ไม่พบข้อมูล</td></tr></tbody></table></div>
    <div class="d-flex justify-content-between align-items-center"><span class="text-secondary small">ทั้งหมด {{total.toLocaleString('th-TH')}} รายการ</span><div class="btn-group"><button class="btn btn-outline-secondary" :disabled="page<=1||loading" @click="page--">ก่อนหน้า</button><button class="btn btn-outline-secondary" :disabled="page*limit>=total||loading" @click="page++">ถัดไป</button></div></div>
  </div></section>
</template>
