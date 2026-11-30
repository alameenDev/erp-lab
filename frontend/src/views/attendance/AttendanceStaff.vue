<script setup>
import {ref,computed} from 'vue';
import {$http} from '@/plugins/axios';
import {today,errorText} from './shared';
const props=defineProps({base:String,labId:{default:null},staff:Array,locations:Array,shifts:Array});const emit=defineEmits(['saved']);
const empty=()=>({name:'',username:'',password:'',location_id:'',shift_id:'',starts_on:today(),ends_on:'',monthly_salary:0,late_deduction_mode:'none',late_deduction_rate:0});
const form=ref(empty()),busy=ref(false),error=ref(''),message=ref(''),editing=ref(null);
const accounts=computed(()=>props.staff.filter(u=>u.attendance_portal_only));
async function save(){busy.value=true;error.value='';message.value='';try{
 const params=props.labId?{lab_id:props.labId}:{};
 if(editing.value){await $http.put(`${props.base}/staff/${editing.value.id}`,{name:editing.value.name,status:editing.value.status,password:editing.value.password||null},{params});editing.value=null;message.value='تم تحديث الحساب.';}
 else{const {data}=await $http.post(props.base+'/staff',{...form.value,ends_on:form.value.ends_on||null},{params});message.value=`تم إنشاء الحساب ${data.username} وربطه بالشفت. سلّم الموظف اسم المستخدم وكلمة المرور التي اخترتها ورابط البوابة.`;form.value=empty();}
 emit('saved');
 }catch(e){error.value=errorText(e);}finally{busy.value=false;}}
</script>
<template><article class="hr-card"><h2>إنشاء حساب موظف للبصمة فقط</h2><p>حساب مستقل للحضور والانصراف؛ لا يفتح المرضى أو الفواتير أو النتائج. الراتب وقاعدة الخصم تُحفظ مع تكليف الشفت.</p><a href="/employee-portal/login" target="_blank" rel="noopener">رابط دخول موظفي البصمة</a><p v-if="error" class="hr-error" role="alert">{{error}}</p><p v-if="message" class="hr-success" role="status">{{message}}</p>
<form v-if="!editing" class="hr-grid" @submit.prevent="save">
<label>اسم الموظف<input v-model="form.name" required maxlength="150" autocomplete="off"></label>
<label>اسم المستخدم<input v-model="form.username" required minlength="3" maxlength="80" pattern="[a-zA-Z0-9][a-zA-Z0-9._\-]+" dir="ltr" autocomplete="off" placeholder="furat.ahmed"><small>حروف إنكليزية وأرقام؛ اسم فريد مثل اسم المختبر والموظف.</small></label>
<label>كلمة مرور الموظف<input type="password" v-model="form.password" required minlength="10" maxlength="128" autocomplete="new-password"></label>
<label>فرع الموظف<select v-model="form.location_id" aria-label="فرع الموظف" required><option value="">اختر الفرع</option><option v-for="l in locations" :key="l.id" :value="l.id">{{l.name}}</option></select></label>
<label>شفت الموظف<select v-model="form.shift_id" aria-label="شفت الموظف" required><option value="">اختر الشفت</option><option v-for="s in shifts" :key="s.id" :value="s.id">{{s.name}} · {{s.starts_at}} — {{s.ends_at}} · سماح {{s.grace_minutes}} د</option></select></label>
<label>بداية دوام الموظف<input type="date" v-model="form.starts_on" required></label><label>نهاية التكليف (اختياري)<input type="date" v-model="form.ends_on" :min="form.starts_on"></label>
<label>الراتب الشهري (د.ع)<input type="number" v-model.number="form.monthly_salary" required min="0" max="1000000000" step="1"></label>
<label>قاعدة خصم التأخير<select v-model="form.late_deduction_mode" aria-label="قاعدة خصم التأخير"><option value="none">بدون خصم</option><option value="per_minute">مبلغ لكل دقيقة بعد السماح</option><option value="per_shift">مبلغ ثابت لكل شفت متأخر</option></select></label>
<label v-if="form.late_deduction_mode!=='none'">مبلغ الخصم (د.ع)<input type="number" v-model.number="form.late_deduction_rate" required min="0" max="1000000" step="1"></label>
<p class="hr-note hr-wide">الخصم يُحسب من التأخير بعد فترة السماح فقط، ويُعرض في تقرير الدوام للمراجعة. لتغيير الراتب أو القاعدة مستقبلاً أنشئ تكليفاً جديداً بتاريخ بداية جديد بعد إنهاء السابق، لحفظ شروط الأيام السابقة.</p><button class="hr-primary" :disabled="busy||!locations.length||!shifts.length">إنشاء حساب وربط الشفت</button><p v-if="!locations.length||!shifts.length">أضف فرعاً وشفتاً من «الفروع والشفتات» أولاً.</p></form>
<form v-else class="hr-grid" @submit.prevent="save"><h3 class="hr-wide">تعديل حساب {{editing.attendance_username}}</h3><label>اسم الموظف<input v-model="editing.name" required maxlength="150"></label><label>كلمة مرور جديدة (اختياري)<input type="password" v-model="editing.password" minlength="10" maxlength="128" autocomplete="new-password"></label><label class="hr-check"><input type="checkbox" v-model="editing.status">الحساب فعال</label><button class="hr-primary" :disabled="busy">حفظ الحساب</button><button type="button" :disabled="busy" @click="editing=null">إلغاء</button></form>
<article v-for="u in accounts" :key="u.id" class="hr-card"><strong>{{u.name}}</strong><p>{{u.attendance_username}} · {{u.status?'فعال':'موقوف'}}</p><button :disabled="busy" @click="editing={...u,status:!!u.status,password:''};error='';message=''">تعديل الحساب / كلمة المرور</button></article></article></template>
