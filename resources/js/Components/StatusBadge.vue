<script setup>
import {computed} from 'vue';
import UiIcon from './UiIcon.vue';
const props=defineProps({status:String});
const statuses={PENDING:['รอตรวจสอบ','pending','clock'],PASSED:['ผ่าน','approved','check'],APPROVED:['อนุมัติ','approved','check'],FAILED:['ไม่ผ่าน','rejected','cross'],REJECTED:['ไม่อนุมัติ','rejected','cross'],CANCELLED:['ยกเลิก','cancelled','cancelled']};
const display=computed(()=>statuses[props.status]||[props.status||'ไม่ระบุ','unknown','clock']);
</script>
<template><span class="admission-status" :class="'admission-status--'+display[1]"><UiIcon :name="display[2]"/>{{display[0]}}</span></template>
