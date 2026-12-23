<script setup>
import { ref, computed, onMounted, onUnmounted } from "vue";
import { $http } from "@/plugins/axios";
const props = defineProps({modelValue:Object});
const emit = defineEmits(["update:modelValue"]);
const page=ref(1), status=ref(""), tab=ref("inbox"), error=ref(""), busy=ref(false);
const state=ref({devices:[],rows:[],last:1,total:0});
const maps=computed(()=>state.value.devices.flatMap(d=>d.mappings.map(m=>({...m,d}))));
const missing=computed(()=>maps.value.filter(m=>!m.test_id));
const key=m=>m.d.id+":"+m.key;
const focus=ref(""), edits=ref({});
const unit=u=>({"mg/dl":"mg/dL","g/dl":"g/dL"}[u]||u);
const tests=m=>m.d.tests.filter(t=>m.d.adapter==="madina_dh3x" ||
  (m.d.adapter==="bioline_bc230"?unit(t.unit):t.unit)===m.unit);
let tick,seq=0;
async function load(n=page.value){
  if (!props.modelValue.view) return;
  const id=++seq;
  try {
    const {data}=await $http.get("/manual-results/inbox?silent=1",{params:{page:n,status:status.value}});
    if(id!==seq)return;
    state.value=data; page.value=n; error.value="";
  } catch(e){ error.value=e.response?.data?.message || "تعذر عرض الوارد"; }
}
async function save(m, hybrid=false){
  if(busy.value)return;
  if(hybrid && !confirm(props.modelValue.barcode_drafts?"إيقاف المطابقة التلقائية والإبقاء على الاختيار اليدوي؟":"تطبيق النتائج الجديدة المطابقة كمسودات؟ تأكد أن رقم العينة في الأجهزة هو باركود الفاتورة."))return;
  if(!hybrid && !m && !confirm(props.modelValue.enabled?"إيقاف الاختيار والعودة للربط بالباركود؟ ستبقى النتائج محفوظة.":"تفعيل الاختيار اليدوي؟ استخدم Manual Relay بدلاً من برنامج الربط القديم."))return;
  busy.value=true;
  try{
    if(m){
      await $http.put("/manual-results/mapping",{device_id:m.d.id,key:m.key,previous_id:m.test_id,test_id:edits.value[key(m)]});
      delete edits.value[key(m)]; focus.value="";
    }else{
      const {data}=await $http.put("/manual-results/settings",{enabled:hybrid || !props.modelValue.enabled,barcode_drafts:hybrid && !props.modelValue.barcode_drafts});
      emit("update:modelValue",data);
    }
    await load();
  }catch(e){error.value=e.response?.data?.message || "تعذر الحفظ";}
  finally{busy.value=false;}
}
onMounted(()=>{load();tick=setInterval(()=>{if(!document.hidden && !busy.value && tab.value==="inbox")load();},15000);});
onUnmounted(()=>clearInterval(tick));
</script>
<template>
<section dir="rtl" class="space-y-5 rounded-2xl border bg-white p-5 text-sm text-slate-800">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-lg font-bold">الاختيار اليدوي لنتائج الأجهزة</h2>
      <p class="text-slate-500">Manual Device Results Selection</p>
    </div>
    <button type="button" role="switch" :aria-checked="modelValue.enabled" :disabled="busy || !modelValue.manage"
      :class="modelValue.enabled?'bg-teal-700':'bg-slate-600'" class="rounded-full px-5 py-2 font-bold text-white" @click="save(null)">
      {{modelValue.enabled?'ON · اختيار يدوي':'OFF · باركود'}}
    </button>
  </div>
  <div v-if="modelValue.enabled" class="rounded-xl border p-4">
    <button type="button" role="switch" :aria-checked="!!modelValue.barcode_drafts"
      :disabled="busy || !modelValue.manage" @click="save(null,true)"
      class="rounded-full px-5 py-2 font-bold text-white" :class="modelValue.barcode_drafts?'bg-teal-700':'bg-slate-600'">
      مطابقة الباركود تلقائياً · {{modelValue.barcode_drafts?'ON':'OFF'}}
    </button>
    <p class="mt-2">تُضاف النتائج الجديدة المطابقة كمسودات دون توقيع. تبقى النتائج غير المطابقة للاختيار اليدوي والتنبيهات للمراجعة.</p>
  </div>
  <p v-if="error" role="alert" class="rounded-lg bg-red-50 p-3 text-red-800">{{error}}</p>
  <template v-if="modelValue.view">
    <button v-if="missing.length" class="rounded-xl bg-amber-50 p-3 text-amber-900" @click="tab='maps';focus=''">
      {{missing.length}} من تحاليل الأجهزة بانتظار الربط · عرض التحاليل
    </button>
    <div class="flex flex-wrap gap-3">
      <button @click="tab='inbox';load()" :class="{active:tab==='inbox'}">النتائج المستلمة · Device Received Results</button>
      <button @click="tab='maps';focus='';load()" :class="{active:tab==='maps'}">ربط التحاليل · Device Test Mapping</button>
    </div>
    <div v-if="tab==='inbox'" class="space-y-3 overflow-auto">
      <select v-model="status" @change="load(1)"><option value="">جميع الحالات</option><option v-for="s in ['Pending','Unmapped','Review','Applied']" :key="s">{{s}}</option></select>
      <span class="mx-3">{{state.total}} نتيجة · الأقدم أولاً</span>
      <table dir="ltr">
        <thead><tr><th>Received / Device</th><th>Test</th><th>Result</th><th>Sample ID / No.</th><th>Status</th><th>Details</th></tr></thead>
        <tbody><tr v-for="r in state.rows" :key="r.id">
          <td>{{r.received_at}}<br>{{r.device}} · #{{r.id}}</td><td>{{r.name}}</td><td><b>{{r.value}} {{r.unit}}</b><br>{{r.flags}}</td>
          <td>{{r.sample || '—'}} / {{r.sample_number || '—'}}<br>{{r.measured}}</td>
          <td><b :class="r.status==='Applied'?'text-teal-700':'text-amber-800'">{{r.status}}</b></td>
          <td><button v-if="r.status==='Unmapped'" @click="focus=r.device_id+':'+r.source_key;tab='maps'">ربط التحليل</button>
            <span v-else-if="r.applied_at">#{{r.invoice_id}} · {{r.operator}} · {{r.applied_at}}</span>
            <span v-else>{{r.hold || ('Test #'+r.mapped_id)}}</span></td>
        </tr></tbody>
      </table>
      <p v-if="!state.rows.length" class="p-4 text-center text-slate-500">لا توجد نتائج بهذه الحالة</p>
      <button :disabled="page<=1" @click="load(page-1)">السابق</button> {{page}} / {{state.last}}
      <button :disabled="page>=state.last" @click="load(page+1)">التالي</button>
    </div>
    <div v-else class="overflow-auto">
      <p>الربط محفوظ للجهاز والوحدة. تغيير الربط يؤثر على النتائج المعلّقة والجديدة فقط.</p>
      <button v-if="focus" @click="focus=''">عرض الكل</button>
      <table dir="ltr">
        <thead><tr><th>Device</th><th>Device Test / Code</th><th>System Test</th><th>Status</th></tr></thead>
        <tbody><tr v-for="m in maps.filter(x=>!focus || focus===key(x))" :key="key(m)">
          <td>{{m.d.name}} · #{{m.d.id}}</td><td>{{m.name}} · {{m.unit}}<br>{{m.code}}</td>
          <td>
            <select :value="key(m) in edits ? edits[key(m)] || '' : m.test_id || ''" :disabled="!modelValue.edit || busy"
              @change="edits[key(m)]=Number($event.target.value)||null">
              <option value="">Select Test / إلغاء الربط</option>
              <option v-for="t in tests(m)" :key="t.id" :value="t.id">{{t.name}} · {{t.shortcut}} · #{{t.id}} {{t.interface_code}}</option>
            </select>
            <button v-if="key(m) in edits" class="active" :disabled="busy" @click="save(m)">حفظ</button>
          </td><td>{{m.test_id?'Mapped':'Unmapped'}}</td>
        </tr></tbody>
      </table>
      <p v-if="!maps.length" class="p-4 text-center">تظهر التحاليل هنا عند وصولها من الجهاز</p>
    </div>
  </template>
</section>
</template>
<style scoped>
table{width:100%;text-align:left;margin:12px 0}
th,td{padding:12px;border-bottom:1px solid #e2e8f0}th{background:#f1f5f9}
button,select{border:1px solid #cbd5e1;border-radius:10px;padding:8px 12px;max-width:360px}
button:disabled{opacity:.55}.active{background:#0f766e;color:white}
</style>
