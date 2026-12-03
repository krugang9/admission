<script setup>
import {ref} from 'vue';import {Head} from '@inertiajs/vue3';import PortalLayout from '../Layouts/PortalLayout.vue';import {api} from '../lib.js';
const token=ref(new URLSearchParams(location.search).get('token')||''),result=ref(''),busy=ref(false);
async function verify(){busy.value=true;try{const data=await api('/documents/verify','POST',{token:token.value});result.value=data.valid?`เอกสารถูกต้อง · เลขสมัคร ${data.admission_code} · ปี ${data.year_be} · ${data.status}`:'ไม่พบเอกสารที่ใช้งานได้';}catch(e){result.value=e.message;}finally{busy.value=false;}}
</script>
<template><Head title="ตรวจสอบเอกสาร"/><PortalLayout><section class="card border-0 shadow-sm"><div class="card-body p-4"><h1 class="h4">ตรวจสอบความถูกต้องของเอกสาร</h1><form @submit.prevent="verify"><label for="token" class="form-label">รหัสตรวจสอบเอกสาร</label><input id="token" v-model="token" class="form-control mb-3" maxlength="128" required><button class="btn btn-success" :disabled="busy">{{busy?'กำลังตรวจสอบ…':'ตรวจสอบเอกสาร'}}</button></form><p class="mt-3" role="status">{{result}}</p></div></section></PortalLayout></template>
