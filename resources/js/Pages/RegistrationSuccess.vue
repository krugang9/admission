<script setup>
import {Head,Link} from '@inertiajs/vue3';
import PortalLayout from '../Layouts/PortalLayout.vue';
import {appUrl} from '../lib.js';
defineProps({application:Object});
</script>
<template><Head title="บันทึกใบสมัครสำเร็จ"/><PortalLayout><section class="card border-0 shadow-sm text-center mx-auto success-card"><div class="card-body p-4 p-md-5"><span class="success-check" aria-hidden="true">✓</span><h1 class="h3 mt-3">บันทึกใบสมัครสำเร็จ</h1><p class="text-secondary">เลขสมัครของคุณ</p><p class="display-5 fw-bold text-success">{{application.admission_code}}</p><p>กรุณาจดเลขสมัครไว้ และพิมพ์ใบสมัครมายื่นที่โรงเรียนตามกำหนด</p><p class="text-secondary small">ระบบได้บันทึกข้อมูลแล้ว สามารถค้นหาใบสมัครและสร้าง PDF ได้จากหน้าตรวจสอบใบสมัคร</p><Link :href="appUrl('/search')" class="btn btn-success btn-lg">ตรวจสอบและพิมพ์ใบสมัคร</Link></div></section></PortalLayout></template>
