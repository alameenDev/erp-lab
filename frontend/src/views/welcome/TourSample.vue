<script setup>
import { computed } from 'vue'
import { tr } from './locale'

const props = defineProps({ step: { type: Object, required: true } })
const total = tr('الإجمالي','Total','کۆی گشتی')
const paid = tr('المدفوع','Paid','دراو')
const due = tr('المتبقي','Due','ماوە')
const name = tr('سارة · ملف تجريبي','Sara · Sample file','سارا · فایلی نموونە')
const patient = tr('المريض','Patient','نەخۆش')
const test = tr('التحليل','Test','پشکنین')
const status = tr('الحالة','Status','دۆخ')
const done = tr('مكتمل','Complete','تەواو')
const examples = {
  setup: [[tr('الشعار','Logo','لۆگۆ'), 'Digital Lab'],['PDF', 'A4 · 12 mm'],[tr('الملصقات','Labels','لیبڵ'),'50 × 25 mm']],
  tests: [[test,'CBC'],[tr('التصنيف','Category','پۆل'),'Hematology'],[tr('العينة','Specimen','نموونە'),'EDTA']],
  patients: [[patient,name],[tr('العمر','Age','تەمەن'),'32'],[tr('رقم الملف','File','ژمارەی فایل'),'DL-204']],
  invoice: [['CBC + TSH','25,000 IQD'],[paid,'15,000 IQD'],[due,'10,000 IQD']],
  samples: [['EDTA','CBC × 1'],['Serum','TSH × 1']],
  devices: [[tr('الجهاز','Device','ئامێر'),'Hematology 01'],[test,'CBC'],[status,tr('تطابق الباركود','Barcode matched','بارکۆد گونجاوە')]],
  results: [['CBC',tr('السابق ← الحالي','Previous → Now','پێشوو ← ئێستا')],['WBC','5.8 → 6.2'],['RBC','4.6 → 4.7'],['HGB','13.1 → 13.3']],
  reports: [['CBC',done],['TSH',done],[tr('صيغة التقرير','Report format','فۆڕمات'),'PDF · A4']],
  portal: [[patient,name],[tr('التقرير','Report','ڕاپۆرت'),'CBC + TSH'],['WhatsApp',tr('تم الإرسال','Sent','نێردرا')]],
  partners: [[tr('الإحالة','Referral','ناردن'),tr('عيادة النور','Al Noor Clinic','کلینیکی نوور')],[patient,'DL-204'],[status,done]],
  team: [[tr('الشفت','Shift','دەوام'),'08:00 – 16:00'],[tr('الحضور','Clock in','هاتن'),'07:56'],[tr('الانصراف','Clock out','ڕۆیشتن'),'16:02']],
  stock: [['EDTA', '48 / 100'],['Serum', '62 / 100'],['TSH', '26 / 100']],
  owner: [[total,'2,400,000 IQD'],[paid,'2,150,000 IQD'],[due,'250,000 IQD']],
}
const rows = computed(() => examples[props.step.id])
</script>

<template>
  <div class="example">
    <div class="paper dl-rise">
      <div class="document"><img src="/logo-192x192.png" alt="">Digital Lab <span dir="ltr">{{ ['setup','tests','team','stock','owner'].includes(step.id) ? 'DEMO' : '#1042' }}</span></div>
      <div v-if="step.id === 'samples' || step.id === 'devices'" class="label"><div></div>DL-1042</div>
      <div v-else-if="step.id === 'owner' || step.id === 'reports'" class="bars">
        <span v-for="(height,i) in [28,50,37,64,40,92,75,100]" :key="i" :style="{height:height+'%',animationDelay:i*55+'ms'}"></span>
      </div>
      <i v-else class="pi mark" :class="'pi-'+step.icon"></i>
      <div v-for="([label, value],i) in rows" :key="label" class="row" :style="{animationDelay:(i+1)*90+'ms'}">
        {{ label }} <b dir="auto">{{ value }}</b>
        <span v-if="step.id === 'stock'" class="meter" :style="{width:parseInt(value)+'%'}"></span>
      </div>
    </div>
    <small>{{ tr('معاينة ببيانات توضيحية','Illustrative data preview','پیشاندان بە داتای نموونە') }}</small>
  </div>
</template>

<style scoped>
.example { background:radial-gradient(ellipse at 90% 4%,#d4fcf4,transparent 70%),linear-gradient(130deg,#e9f4ff,#e8f4f7); padding:32px; border-radius:20px; display:grid; align-content:center; justify-items:center; gap:18px; color:var(--muted) }
.paper { width:min(100%,320px); background:white; border-radius:18px; box-shadow:0 18px 40px #103e6119; padding:20px; text-align:center }
.document,.row { display:flex; align-items:center; gap:8px; font-size:15px }
.document { font:bold 15px Arial; color:var(--ink); margin-bottom:18px; direction:ltr }
.document img { width:30px }
.document span { margin-left:auto; font-size:12px; color:var(--teal) }
.row { justify-content:space-between; border-top:1px solid var(--line); padding:11px 0; position:relative; animation:dlRise .4s both }
.row b { color:var(--ink) }
.row:last-child b { color:var(--teal) }
.mark { font-size:32px; background:var(--mint); color:var(--teal); padding:18px; border-radius:20px; margin-bottom:20px }
.label { font:12px monospace; letter-spacing:6px; margin:12px auto; width:75% }
.label div { position:relative; height:58px; margin-bottom:6px; background:repeating-linear-gradient(90deg,#113554 0 3px,white 3px 5px,#113554 5px 6px,white 6px 9px,#113554 9px 13px,white 13px 15px) }
.label div:after { content:''; position:absolute; inset:0 -5px auto; background:#08d0b1; height:3px; box-shadow:0 0 7px #08d0b1; animation:read 1.6s both }
.bars { height:75px; display:flex; align-items:end; gap:6%; justify-content:center; margin-bottom:18px; direction:ltr }
.bars span,.meter { width:6%; border-radius:5px; background:linear-gradient(#0cb4a0,#9ce6df); transform-origin:bottom; animation:grow .45s both }
.meter { position:absolute; bottom:0; height:4px }
@keyframes grow { from { transform:scaleY(.1) } }
@keyframes read { to { transform:translateY(56px) } }
@media(max-width:700px) {
  .example { padding:12px; gap:6px }
  .paper { width:100%; padding:10px 14px }
  .document { display:none }
  .mark,.label,.bars { display:none }
  .row { padding:6px 0; font-size:14px }
  .row:first-of-type,.row:nth-child(3) { border:0 }
}
</style>
