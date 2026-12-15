<script setup>
import { ref } from 'vue'
import { plans } from './plans'
import { tr, trial, patientAccess, signIn } from './locale'

defineProps({ pricing:String, faq:String })
defineEmits(['request'])
const annual = ref(false)
const month = tr('شهري','Monthly','مانگانە')
const year = tr('سنوي','Yearly','ساڵانە')
const questions = [
  [tr('كيف أدخل إلى حسابي؟','How do I sign in?','چۆن بچمە هەژمارەکەم؟'),
    tr('اختر تسجيل الدخول ثم أدخل البريد وكلمة المرور. يفتح حسابك حسب صلاحياتك. لحساب الحضور فقط، اختر بصمة الموظف وأدخل اسم المستخدم وكلمة المرور.',
      'Sign in with email and password to open the workspace assigned to your account. For attendance-only accounts choose Attendance and use your username and password.',
      'بە ئیمەیل و وشەی نهێنی بچۆ ژوورەوە. بۆ هەژماری ئامادەبوون، ئامادەبوون هەڵبژێرە و ناوی بەکارهێنەر و وشەی نهێنی بنووسە.')],
  [tr('أين أجد نتائجي كمريض؟','Where are my patient results?','ئەنجامەکانم لە کوێ ببینم؟'), patientAccess],
  [tr('هل يمكن ربط أجهزة مختبري؟','Can I connect my analyzers?','دەتوانم ئامێرەکانم ببەستمەوە؟'),
    tr('يعتمد الربط على طراز الجهاز وبروتوكول الاتصال. أرسل اسم الجهاز وموديله مع طلب التجربة ليتحقق الفريق من توافقه.',
      'Compatibility depends on the model and communication protocol. Include the model in your trial request so the team can check it.',
      'بە مۆدێل و شێوازی پەیوەندیی ئامێرەکەوە بەستراوە. مۆدێلەکە لەگەڵ داواکارییەکەت بنێرە بۆ پشکنین.')],
  [tr('هل تتوفر كل الخصائص في كل باقة؟','Are all features in every plan?','هەموو تایبەتمەندییەکان لە هەموو پلانێکدان؟'),
    tr('تختلف الخصائص حسب الباقة والصلاحيات والإعدادات. اسأل فريق المبيعات عن تفعيل البوابات والذكاء الاصطناعي وربط الأجهزة لمختبرك.',
      'Access depends on your plan, permissions and settings. Ask sales about portals, AI and analyzer connections for your lab.',
      'بە پلان، دەسەڵات و ڕێکخستنەکان دەگۆڕێت. لە فرۆشتن لەبارەی پۆرتاڵ، زیرەکی دەستکرد و بەستنی ئامێر بپرسە.')],
]
</script>

<template>
  <section id="pricing">
    <div class="dl-width">
      <div data-reveal>
        <div class="dl-kicker">{{ pricing }}</div>
        <h2 class="dl-title">{{ tr('اختر باقة تناسب مختبرك','Find your lab’s plan','پلانی تاقیگەکەت هەڵبژێرە') }}</h2>
        <div class="period">
          <button v-for="(period,i) in [month,year]" :key="period" :aria-pressed="annual === !!i" @click="annual = !!i">{{ period }}</button>
        </div>
      </div>
      <div class="plans">
        <article v-for="plan in plans" :key="plan.name" :class="{ wide:plan.note }">
          <div>
            <h3>{{ plan.name }}</h3>
            <p>{{ plan.users }}</p>
            <p v-if="plan.note">{{ plan.note }}</p>
            <div v-else><b>{{ annual ? plan.year : plan.month }}</b> {{ tr('د.ع','IQD','د.ع') }} / {{ annual ? year : month }}</div>
          </div>
          <ul><li v-for="point in plan.features" :key="point"><i class="pi pi-check"></i>{{ point }}</li></ul>
          <button class="dl-btn" @click="$emit('request',plan.name + (plan.note ? '' : ' · ' + (annual ? year : month)))">{{ trial }}</button>
        </article>
      </div>
    </div>
  </section>

  <section id="faq" class="dl-width">
    <div data-reveal>
      <h2 class="dl-title">{{ faq }}</h2>
      <div class="links">
        <button class="dl-btn main" @click="$emit('request')">{{ trial }}</button>
        <RouterLink class="dl-link" to="/login">{{ signIn }} <i class="pi pi-arrow-right dl-arrow"></i></RouterLink>
      </div>
    </div>
    <div>
      <details v-for="[question,answer] in questions" :key="question">
        <summary>{{ question }}<i class="pi pi-plus"></i></summary>
        <p>{{ answer }}</p>
      </details>
    </div>
  </section>
</template>

<style scoped>
section { padding-block:78px }
#pricing { background:#f2f9fa; text-align:center }
.period { background:#deecef; display:inline-flex; padding:4px; border-radius:14px; margin:24px 0 32px }
.period button { font-weight:700; padding:8px 24px; border-radius:11px }
.period button[aria-pressed=true] { background:white; color:var(--teal); box-shadow:0 3px 9px #08334713 }
.plans { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; text-align:start }
article { display:flex; flex-direction:column; gap:20px; border-radius:22px; border:1px solid var(--line); padding:24px; background:white }
article:nth-child(3) { background:#0c304c; color:white }
article:nth-child(3) :is(p,ul,b,i) { color:#d5fffb }
article b { display:inline-block; font-size:30px; color:var(--teal); margin-top:14px }
h3 { font-size:24px; font-weight:900 }
p,ul { color:var(--muted) }
ul { flex:1; padding-top:16px; border-top:1px solid #b5cdd45e; font-size:15px }
li,summary,.links { display:flex; align-items:center; gap:12px }
li { padding-block:5px }
i { color:var(--teal) }
article button { font-size:16px; padding-inline:10px; color:var(--teal) }
.wide { grid-column:1/-1; flex-direction:row; align-items:center; gap:5% }
.wide ul { display:grid; grid-template-columns:1fr 1fr; gap:6px; border:0; padding:0 }
.wide button { padding-inline:24px }
#faq { display:grid; grid-template-columns:.8fr 1.2fr; gap:42px }
.links { flex-wrap:wrap; margin-top:24px; gap:24px }
details { border-bottom:1px solid var(--line) }
summary { justify-content:space-between; padding-block:20px; font-size:19px; font-weight:700; list-style:none }
summary::-webkit-details-marker { display:none }
details[open] i { transform:rotate(45deg) }
details p { padding-bottom:20px; font-size:17px }
@media(max-width:1040px) {
  .plans { grid-template-columns:1fr 1fr }
  .wide { flex-wrap:wrap; gap:16px }
}
@media(max-width:720px) {
  section { padding-block:52px }
  #faq,.plans,.wide ul { grid-template-columns:1fr; gap:14px }
  .wide { flex-direction:column; align-items:stretch }
  .wide ul { gap:0 }
}
</style>
