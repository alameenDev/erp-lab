<script setup>
import {useEmployeeApp} from './useEmployeeApp';
useEmployeeApp();
import {ref} from 'vue';
import {$http} from '@/plugins/axios';
import {useRouter} from 'vue-router';
import {useAuthStore} from '@/store/modules/auth';
import {errorText} from './shared';
import './attendance.css';
const username=ref(''),password=ref(''),busy=ref(false),error=ref(''),router=useRouter();
async function login(){busy.value=true;error.value='';try{const {data}=await $http.post('/attendance/login',{username:username.value,password:password.value});localStorage.setItem('token',data.token);useAuthStore().applyAccess(data);password.value='';await router.push('/employee-portal/');}catch(e){error.value=errorText(e);}finally{busy.value=false;}}
</script>
<template><main class="hr-shell hr-employee" dir="rtl"><header class="hr-hero"><div><p>DIGITAL LAB · بوابة الموظف</p><h1>دخول موظف البصمة</h1><p>استخدم اسم المستخدم وكلمة المرور المسلّمة لك من إدارة المختبر.</p></div></header><form class="hr-card hr-grid" @submit.prevent="login"><label>اسم المستخدم<input v-model="username" autocomplete="username" dir="ltr" autocapitalize="none" required maxlength="80"></label><label>كلمة المرور<input type="password" v-model="password" autocomplete="current-password" required></label><button class="hr-primary" :disabled="busy">{{busy?'جارٍ الدخول…':'دخول'}}</button><p v-if="error" role="alert" class="hr-error hr-wide">{{error}}</p><a href="/login" class="hr-wide">الدخول بحساب المختبر الحالي</a></form></main></template>
