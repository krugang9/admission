<script setup>
import {Link} from '@inertiajs/vue3';
import {onMounted,ref} from 'vue';
import {api,appUrl} from '../lib.js';
defineProps({wide:Boolean});
const logo=ref('');
onMounted(async()=>{try{const config=await api('/config');const saved=config.settings.find(item=>item.setting_key==='logo_url');if(saved){const url=new URL(JSON.parse(saved.setting_value),new URL(appUrl('/'),location.origin));if(['http:','https:'].includes(url.protocol))logo.value=url.href;}}catch{}});
</script>
<template>
  <div class="portal-shell">
    <a href="#main-content" class="visually-hidden-focusable">ข้ามไปยังเนื้อหา</a>
    <header class="portal-header">
      <nav class="navbar navbar-expand-md container-fluid portal-nav" aria-label="เมนูหลัก">
        <Link :href="appUrl('/')" class="navbar-brand text-white"><span class="brand-symbol"><img v-if="logo" :src="logo" alt="ตราโรงเรียน" style="width:100%;height:100%;object-fit:contain" @error="logo=''"/><span v-else>KNW</span></span><span><strong>KNW ADMISSION</strong><small class="d-block">โรงเรียนแก่นนครวิทยาลัย</small></span></Link>
        <div class="d-flex flex-wrap gap-1 portal-links">
          <Link :href="appUrl('/')" class="nav-link" :class="{active:$page.url===appUrl('/')}">สมัครเรียน</Link>
          <Link :href="appUrl('/search')" class="nav-link" :class="{active:$page.url.startsWith(appUrl('/search'))}">ตรวจสอบใบสมัคร</Link>
          <Link :href="appUrl('/admin')" class="nav-link" :class="{active:$page.url.startsWith(appUrl('/admin'))}">Admin</Link>
          <Link :href="appUrl('/superadmin')" class="nav-link" :class="{active:$page.url.startsWith(appUrl('/superadmin'))}">Super Admin</Link>
        </div>
      </nav>
    </header>
    <main id="main-content" :class="['portal-main',wide?'container-fluid':'container']"><slot/></main>
    <footer class="portal-footer text-center text-secondary small py-4">KNW Admission · โรงเรียนแก่นนครวิทยาลัย</footer>
  </div>
</template>
