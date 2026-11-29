<script setup>
import {ref,onMounted} from 'vue';
import {$http} from '@/plugins/axios';
import {errorText} from './shared';
import './attendance.css';
const rows=ref([]),search=ref(''),busy=ref(false),message=ref('');
async function load(){busy.value=true;try{rows.value=(await $http.get('/super-admin/labs',{params:{search:search.value}})).data.data||[];}catch(e){message.value=errorText(e);}finally{busy.value=false;}}
async function set(lab,available){busy.value=true;try{await $http.post('/super-admin/attendance/module',{lab_id:lab.id,available});message.value=`تم ${available?'إتاحة':'إيقاف'} الوحدة للمختبر ${lab.name}.`;await load();}catch(e){message.value=errorText(e);}finally{busy.value=false;}}
onMounted(load);
</script>
<template><main class="hr-shell" dir="rtl"><header class="hr-hero"><div><p>DIGITAL LAB · الإدارة الرئيسية</p><h1>إتاحة نظام الحضور</h1><p>إدارة إتاحة الوحدة للمختبرات. سجلات الموظفين متاحة لإدارة مختبرهم فقط.</p></div></header><p role="status">{{message}}</p><form @submit.prevent="load" class="hr-grid"><label>ابحث عن المختبر<input v-model="search"></label><button :disabled="busy">بحث</button></form><article v-for="lab in rows" class="hr-card"><h2>{{lab.name}}</h2><p>#{{lab.id}}</p><div class="hr-actions"><button @click="set(lab,true)" :disabled="busy" class="hr-primary">إتاحة الوحدة</button><button @click="set(lab,false)" :disabled="busy">إيقاف الوحدة</button></div></article></main></template>
