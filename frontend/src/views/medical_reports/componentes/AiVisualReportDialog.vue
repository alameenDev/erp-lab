<script setup>
import { ref, watch, computed, nextTick, onBeforeUnmount } from 'vue';
import { $http } from '@/plugins/axios';
import { visualReportCss, visualThemes } from '@/utils/aiVisualReport';
import { renderMedicalReportPages, createMedicalReportPdf } from '@/utils/medicalReportPages';
import { executeReportAction, reportActionStatusError } from '@/utils/executeReportAction';
import { useinvoicesStore } from '@/store/modules/invoices';
import AiVisualDocument from './AiVisualDocument.vue';
import PrintResult from './print_Result.vue';
import PatientDebtWarning from '@/components/PatientDebtWarning.vue';
const props = defineProps({ modelValue: Boolean, invoiceId: [Number,String], canShare: Boolean });
const emit = defineEmits(['update:modelValue']);
const snapshot = ref(null), report = ref(null), error = ref(''), info = ref(''), busy = ref(false), debtChecking = ref(false);
const language = ref('ar'), audience = ref('patient'), theme = ref('teal'), redesign = ref(false), withBackground = ref(false), reviewed = ref(false);
const documentRef = ref(null), originalRef = ref(null), output = ref(null), pages = ref([]);
const store = useinvoicesStore();
let ticket = 0;
const endpoint = computed(() => `/invoices/${props.invoiceId}/ai-visual-report`);
const hasCustom = computed(() => JSON.stringify(snapshot.value?.document || {}).includes('"is_special_test":true') || JSON.stringify(snapshot.value?.document || {}).includes('"html":'));
const silent = { loader:'silent' };
const originalRecord = computed(() => snapshot.value ? { ...snapshot.value.document, suppress_report_qr:true } : null);
const matchedReport = () => snapshot.value?.reports?.find(r=>r.language === language.value && r.audience === audience.value) || null;
function chooseSaved() { report.value = matchedReport(); reviewed.value = Boolean(report.value?.reviewed_at); theme.value = report.value?.content?.design || 'teal'; pages.value=[]; output.value=null; }
watch([language,audience],chooseSaved);
watch([theme,redesign,withBackground],()=>{ pages.value=[]; output.value=null; });
async function load() {
  const version=++ticket; busy.value=true; error.value=''; info.value=''; snapshot.value=null; report.value=null; pages.value=[]; output.value=null; reviewed.value=false; redesign.value=false;
  try { const {data}=await $http.get(endpoint.value,silent); if(version!==ticket)return; snapshot.value=data; withBackground.value=Boolean(data.settings.report_background && data.settings.report_form_default); chooseSaved(); }
  catch(e){if(version===ticket)error.value=e.response?.data?.message||'تعذر تحميل التقرير.';}
  finally{if(version===ticket)busy.value=false;}
}
watch(()=>[props.modelValue,props.invoiceId],()=>{if(props.modelValue&&props.invoiceId)load();else {ticket++;snapshot.value=null;report.value=null;pages.value=[];output.value=null;}},{immediate:true});
onBeforeUnmount(()=>ticket++);
function close(){if(!busy.value)emit('update:modelValue',false);}
async function generate(regenerate=false){
  const version=ticket; busy.value=true; error.value=''; info.value='';
  try{const {data}=await $http.post(endpoint.value,{source_hash:snapshot.value.source_hash,language:language.value,audience:audience.value,regenerate},{...silent,timeout:110000});if(version!==ticket)return;report.value=data;reviewed.value=Boolean(data.reviewed_at);theme.value=data.content.design;pages.value=[];output.value=null;snapshot.value.reports=[data,...snapshot.value.reports.filter(r=>r.id!==data.id)];}
  catch(e){if(version===ticket)error.value=e.response?.data?.message||'تعذر توليد الشرح. أعد المحاولة.';}
  finally{if(version===ticket)busy.value=false;}
}
async function prepare(){
  const version=ticket;
  const assertCurrent=()=>{if(version!==ticket||!props.modelValue)throw new Error('أُغلقت المعاينة أو تغيّر المريض. أعد فتح التقرير.');};
  assertCurrent();
  if(!report.value||!reviewed.value)throw new Error('راجع الشرح وحدد تأكيد المراجعة أولاً.');
  if(!report.value.reviewed_at){const {data}=await $http.post(`${endpoint.value}/${report.value.id}/review`,{reviewed:true},silent);assertCurrent();report.value=data;}
  await $http.post(`${endpoint.value}/${report.value.id}/verify`,{},silent);
  assertCurrent();
  if(output.value)return output.value;
  await nextTick();
  assertCurrent();
  const supplements=await renderMedicalReportPages({element:documentRef.value.$el,css:visualReportCss,margins:snapshot.value.settings.print_margins,background:withBackground.value?snapshot.value.settings.report_background:null});
  assertCurrent();
  const original=await originalRef.value.prepareReport({withBackground:withBackground.value,pagesOnly:true,...(redesign.value?{customTheme:theme.value}:{})});
  // One PDF and one page sequence for preview, print, download and WhatsApp.
  assertCurrent();
  const combined=[...supplements,...original.pages];
  const pdf=await createMedicalReportPdf({pages:combined});
  assertCurrent();
  await $http.post(`${endpoint.value}/${report.value.id}/verify`,{},silent);
  assertCurrent();
  output.value={pages:combined,blob:pdf.output('blob'),filename:`visual-report-${props.invoiceId}.pdf`,withBackground:withBackground.value};
  return output.value;
}
async function exportReport(action){
  const tab=action==='print'||action==='whatsapp'?window.open('about:blank','_blank'):null;
  const version=ticket;
  busy.value=true;error.value='';info.value='';
  try{
    const prepared=await prepare();
    if(version!==ticket||!props.modelValue)throw new Error('تغيّر التقرير المحدد. أعد فتح المعاينة.');
    if(action==='preview'){pages.value=prepared.pages;return;}
    const result=await executeReportAction({action,output:prepared,record:originalRecord.value,settings:snapshot.value.settings,store,printTab:action==='print'?tab:null,whatsappTab:action==='whatsapp'?tab:null});
    if(result.statusError)error.value=reportActionStatusError;
    else if(action==='whatsapp')info.value='تم تنزيل PDF وفتح واتساب. أرفق الملف بالمحادثة ثم اضغط إرسال.';
  }catch(e){tab?.close();error.value=e.response?.data?.message||e.message||'تعذر تجهيز التقرير.';if(e.response?.status===409){output.value=null;pages.value=[];reviewed.value=false;}}
  finally{busy.value=false;}
}
</script>
<template>
<Teleport to="body"><div v-if="modelValue" class="fixed inset-0 z-[120] flex items-center justify-center bg-slate-950/70 p-2 sm:p-5" role="dialog" aria-modal="true" aria-labelledby="ai-report-title" dir="rtl" @keydown.esc.stop="close">
  <div class="flex max-h-[96vh] w-full max-w-6xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
    <header class="flex items-center justify-between border-b px-5 py-4"><div><h2 id="ai-report-title" class="text-xl font-bold text-teal-900">التقرير البصري بالذكاء الاصطناعي</h2><p class="text-sm text-slate-500">شرح ورسومات للنتائج المكتملة، مع إرفاق التقرير الأصلي</p></div><button type="button" :disabled="busy" @click="close" aria-label="إغلاق التقرير البصري" class="rounded-xl border px-3 py-2">×</button></header>
    <div class="overflow-y-auto p-4 sm:p-6">
      <p v-if="error" role="alert" class="mb-3 rounded-xl bg-red-50 p-4 text-red-800">{{ error }} <button v-if="!busy" type="button" @click="load" class="underline">تحديث البيانات</button></p>
      <p v-if="info" role="status" class="mb-3 rounded-xl bg-teal-50 p-3">{{ info }}</p>
      <p v-if="busy" role="status" class="mb-4 rounded-xl bg-slate-100 p-4">جاري تجهيز التقرير… قد يستغرق توليد الشرح بعض الوقت.</p>
      <template v-if="snapshot">
        <PatientDebtWarning :invoice="snapshot.document" :active="modelValue" @checking="debtChecking=$event" />
        <p class="mb-4 text-sm text-slate-600">هذا الخيار يشمل كل النتائج المكتملة في الفاتورة الحالية، وليس تحديد العناصر في نافذة الطباعة السابقة. تُرسل قيم التحاليل والعمر والجنس لخدمة الذكاء الاصطناعي المهيأة بالمختبر؛ لا تُرسل بيانات الاتصال أو اسم المريض أو ملفات المرفقات.</p>
        <div class="grid gap-3 rounded-xl border bg-slate-50 p-4 sm:grid-cols-3">
          <label>لغة الشرح<select v-model="language" :disabled="busy" class="mt-1 block w-full rounded-lg border p-2"><option value="ar">العربية</option><option value="en">English</option></select></label>
          <label>مستوى التفاصيل<select v-model="audience" :disabled="busy" class="mt-1 block w-full rounded-lg border p-2"><option value="patient">شرح مبسط للمريض</option><option value="clinician">تفصيلي للكوادر الطبية</option></select></label>
          <label>التصميم<select v-model="theme" :disabled="busy" class="mt-1 block w-full rounded-lg border p-2"><option value="teal">تركواز</option><option value="navy">كحلي</option><option value="minimal">بسيط</option></select></label>
          <label v-if="snapshot.settings.report_background" class="flex items-center gap-2"><input v-model="withBackground" type="checkbox" :disabled="busy" /> فورمة المختبر</label>
          <label v-if="hasCustom" class="flex items-center gap-2 sm:col-span-2"><input v-model="redesign" type="checkbox" :disabled="busy" /> إعادة تصميم التقارير المخصصة في هذه النسخة مع إبقاء نفس المحتوى</label>
        </div>
        <p v-if="!snapshot.ai_enabled" class="my-3 text-amber-800">فعّل الذكاء الاصطناعي وأدخل إعدادات API في إعدادات المختبر.</p>
        <div class="my-4 flex flex-wrap gap-3"><button type="button" :disabled="busy||!snapshot.ai_enabled||!snapshot.context.report.analyses.length" @click="generate(false)" class="rounded-xl bg-teal-700 px-5 py-3 font-bold text-white disabled:opacity-40">{{ report ? 'استرجاع الشرح المحفوظ' : 'توليد التقرير البصري' }}</button><button v-if="report" type="button" :disabled="busy||!snapshot.ai_enabled" @click="generate(true)" class="rounded-xl border px-4 py-3">توليد شرح جديد</button></div>
        <p v-if="!snapshot.context.report.analyses.length" class="p-4">لا توجد نتائج مكتملة. احفظ النتائج وأكمل التحاليل أولاً.</p>
        <template v-if="report">
          <div class="rounded-xl border bg-slate-100 p-3 sm:p-6"><div class="mx-auto max-w-[760px] bg-white p-5 shadow-sm"><AiVisualDocument ref="documentRef" :snapshot="snapshot" :report="report" :theme="theme" /></div></div>
          <label class="my-4 flex items-start gap-2 rounded-xl bg-amber-50 p-4 text-sm"><input v-model="reviewed" :disabled="busy" type="checkbox" class="mt-1" /> راجعت الشرح ومطابقته للنتائج. الأرقام الأصلية ثابتة، والشرح المولّد قابل للخطأ ولا يمثل تشخيصاً.</label>
          <div class="flex flex-wrap gap-2"><button v-for="a in [{key:'preview',label:'معاينة صفحات الطباعة'},{key:'print',label:'طباعة التقرير البصري'},{key:'download',label:'حفظ PDF'},...(canShare?[{key:'whatsapp',label:'حفظ وإرسال واتساب'}]:[])]" :key="a.key" type="button" :disabled="busy||debtChecking||!reviewed" @click="exportReport(a.key)" class="rounded-xl border border-teal-700 px-4 py-3 font-semibold text-teal-800 disabled:opacity-40">{{ a.label }}</button></div>
          <div v-if="pages.length" class="mt-6 space-y-3 bg-slate-200 p-3"><p>{{ pages.length }} صفحة · المعاينة مطابقة لملف PDF والطباعة</p><img v-for="(page,i) in pages" :key="i" :src="page" :alt="`صفحة ${i+1}`" class="mx-auto w-full max-w-[794px] shadow" /></div>
          <PrintResult ref="originalRef" :record-override="originalRecord" :settings-override="snapshot.settings" />
        </template>
      </template>
    </div>
  </div>
</div></Teleport>
</template>
<style>
@import '../../../styles/ai-visual-report.css';
</style>
