<script setup>
import { computed } from 'vue';
import { visualItems, visualThemes, rangeText, historyPoints } from '@/utils/aiVisualReport';
import { historyDisplayDate } from '@/utils/resultHistory';
const props = defineProps({ snapshot: { type: Object, required: true }, report: { type: Object, required: true }, theme: String });
const items = computed(() => visualItems(props.snapshot));
const section = key => props.report.content.sections.find(s => s.key === key);
const patient = computed(() => props.snapshot.document.patient || {});
const patientAgeUnit = computed(() => ({ years:'سنة', year:'سنة', months:'شهر', month:'شهر', days:'يوم', day:'يوم' }[String(patient.value.age_unit || '').toLowerCase()] || patient.value.age_unit || ''));
const patientGender = computed(() => ({ male:'ذكر', female:'أنثى' }[String(patient.value.gender || '').toLowerCase()] || patient.value.gender || '—'));
</script>
<template>
  <article class="ai-report" :class="{ 'report-monochrome': snapshot.settings.print_black_white }" :style="{ '--ai-color': visualThemes[theme] || visualThemes.teal }">
    <header class="hero" data-report-keep-together>
      <div class="eyebrow">{{ snapshot.settings.lab_display_name || snapshot.document.lab || 'DIGITAL LABS' }}</div>
      <h1>التقرير البصري للنتائج المختبرية</h1>
      <p class="note">شرح مساعد بالذكاء الاصطناعي · {{ report.audience === 'clinician' ? 'نسخة تفصيلية للكوادر الطبية' : 'نسخة مبسطة للمريض' }}</p>
      <div class="patient"><strong>{{ patient.name }}</strong><br>العمر: <bdi>{{ patient.age ?? '—' }} {{ patientAgeUnit }}</bdi> · الجنس: {{ patientGender }}<br>الباركود: {{ snapshot.document.barcode }} · تاريخ التسجيل: {{ historyDisplayDate(snapshot.document.registration_date) }}</div>
    </header>
    <div class="summary"><h2>قراءة عامة</h2><p :dir="report.language === 'en' ? 'ltr' : 'rtl'">{{ report.content.overview }}</p></div>
    <p class="note">يتضمن هذا الملحق {{ items.length }} تحليلاً مكتملاً. {{ snapshot.context.report.pending ? `توجد ${snapshot.context.report.pending} نتائج غير مكتملة لم يشملها الشرح.` : '' }} التقرير الأصلي مرفق بعد صفحات الشرح. المقارنة بالمجال المرجعي لا تثبت تشخيصاً.</p>
    <section v-for="(item, i) in items" :key="item.key" class="analysis">
      <div data-report-keep-together><div class="eyebrow">{{ [item.container, item.group].filter(Boolean).join(' · ') || 'التحاليل المختبرية' }}</div><h2>{{ i + 1 }}. {{ item.name }}</h2></div>
      <div v-for="(row, j) in item.rows" :key="j" class="result-card">
        <div data-report-keep-together>
        <div class="row-title" dir="auto">{{ row.field || item.name }}</div>
        <div dir="auto"><span class="result-value">{{ row.value }}</span> <span v-if="!row.unit_hidden">{{ row.unit }}</span></div>
        <p v-if="!row.reference_range_hidden && rangeText(row)" class="note" dir="auto">المجال المرجعي: {{ rangeText(row) }}</p>
        <template v-if="row.range"><div class="range"><span class="normal-band"></span><span class="marker" :style="{ left: `${row.range.position}%` }"></span></div><div class="range-labels"><span>{{ row.range.from }}</span><span>{{ row.range.to }}</span></div><p class="note">{{ row.range.state }} وفق المجال المسجل.</p></template>
        <p v-if="row.comment" class="note" dir="auto">{{ row.comment }}</p>
        </div>
        <template v-if="row.history.length">
          <h3>النتائج السابقة</h3>
          <svg data-report-keep-together v-if="historyPoints(row)" viewBox="0 0 500 115" role="img" aria-label="تغير القراءات السابقة بترتيب التاريخ؛ القيم والتواريخ في الجدول" dir="ltr">
            <line x1="20" y1="95" x2="480" y2="95" stroke="#94a3b8" />
            <polyline v-for="(path,k) in historyPoints(row).paths" :key="k" :points="path" fill="none" stroke="#0f766e" stroke-width="2" />
            <g v-for="(p,k) in historyPoints(row).points" :key="k"><circle :cx="p.x" :cy="p.y" r="4" fill="#0f766e" /><text :x="p.x" :y="p.y-9" text-anchor="middle" font-size="11">{{ p.value }}</text></g>
          </svg>
          <table><thead><tr><th>التاريخ</th><th>النتيجة</th><th>الوحدة</th></tr></thead><tbody><tr v-for="(h,k) in row.history" :key="k"><td>{{ historyDisplayDate(h.date) }}<small v-if="h.date_source === 'registration'"> (تسجيل)</small></td><td dir="auto">{{ h.value }}</td><td>{{ h.unit }}</td></tr></tbody></table>
          <p class="note">مقارنة لنفس التحليل والوحدة. ترتيب النقاط حسب التاريخ؛ المسافات الأفقية متساوية ولا تمثل مدة زمنية.</p>
        </template>
      </div>
      <p v-if="item.comment && item.value == null" dir="auto">{{ item.comment }}</p>
      <template v-if="section(item.key)"><p :dir="report.language === 'en' ? 'ltr' : 'rtl'">{{ section(item.key).explanation }}</p><p class="follow-up" :dir="report.language === 'en' ? 'ltr' : 'rtl'">{{ section(item.key).follow_up }}</p></template>
      <p v-else class="note">تفاصيل هذا التحليل ضمن التقرير الأصلي المرفق؛ لم يُفسَّر المحتوى غير المقروء بالذكاء الاصطناعي.</p>
    </section>
    <footer class="footnote">شرح تثقيفي مساعد لا يحل محل تقييم الطبيب. لا يتضمن قراءة للمرفقات أو الصور المجهرية. تم إنشاؤه: {{ historyDisplayDate(report.created_at) }} · {{ report.reviewed_at ? 'تمت مراجعة الشرح داخل المختبر' : 'مسودة للمراجعة' }}</footer>
  </article>
</template>
