<script setup>
import {onMounted,ref} from 'vue';
import {renderApplicantFields} from '../Legacy/admission-fields.js';
const props=defineProps({values:{type:Object,default:()=>({})}});
const container=ref();
onMounted(()=>{
  renderApplicantFields(container.value,props.values);
  container.value.querySelectorAll('input:not([type=hidden]):not([type=radio]),select').forEach(input=>input.classList.add(input.tagName==='SELECT'?'form-select':'form-control'));
  container.value.querySelectorAll('input[type=radio]').forEach(input=>input.classList.add('form-check-input'));
  container.value.querySelectorAll('button').forEach(button=>button.classList.add('btn','btn-outline-secondary'));
});
</script>
<template><div ref="container" class="applicant-fields"/></template>
