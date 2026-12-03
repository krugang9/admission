<script setup>
import {onMounted,onUnmounted,ref,watch} from 'vue';
import {Head} from '@inertiajs/vue3';
import PortalLayout from '../Layouts/PortalLayout.vue';
import {mountLegacyPage} from '../Legacy/app.js';
import {api} from '../lib.js';
import '../../css/legacy.css';
import '../../css/admin-workspace.css';
import '../../css/workspace-dialogs.css';
import '../../css/sequence-settings.css';
const props=defineProps({mode:String});const error=ref('');let timer;
const titles={search:'ตรวจสอบใบสมัคร',admin:'จัดการข้อมูลผู้สมัคร',superadmin:'Super Admin'};
let lastActivity=Date.now();const touch=()=>{lastActivity=Date.now();};
function cleanup(){clearInterval(timer);for(const event of ['pointerdown','keydown','scroll'])document.removeEventListener(event,touch);document.body.classList.remove('application-active','workspace-printing');}
async function mount(){cleanup();lastActivity=Date.now();error.value='';try{await mountLegacyPage(props.mode);}catch(e){error.value=e.message;}
  if(['admin','superadmin'].includes(props.mode)){
    for(const event of ['pointerdown','keydown','scroll'])document.addEventListener(event,touch,{passive:true});
    timer=setInterval(async()=>{if(Date.now()-lastActivity<1800000)return;clearInterval(timer);try{await api('/auth/logout','POST',{});}catch{}location.replace(location.pathname+'?expired=1');},5000);
  }
}
onMounted(mount);
watch(()=>props.mode,mount);
onUnmounted(cleanup);
</script>
<template><Head :title="titles[mode]"/><PortalLayout :wide="mode!=='search'"><div class="legacy-page"><div v-if="error" class="alert alert-danger" role="alert">{{error}}</div><div id="message" role="status" aria-live="polite" hidden/><div id="app"><p role="status">กำลังโหลดข้อมูล…</p></div></div></PortalLayout></template>
