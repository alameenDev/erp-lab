<script setup>
import { computed, nextTick, ref } from 'vue'
import { tr, sales, register, trial, tour } from './locale'
import { journey } from './journey'
import TourSample from './TourSample.vue'

const dialog = ref(null)
const heading = ref(null)
const stage = ref(0)
const plan = ref('')
const step = computed(() => journey[stage.value])
const isLast = computed(() => stage.value === journey.length - 1)
const close = tr('إغلاق','Close','داخستن')
const message = tr('مرحباً، أود طلب نسخة تجريبية من نظام المختبر الرقمي.', 'Hello, I would like a trial of Digital Lab.', 'سڵاو، داوای وەشانی تاقیکردنەوەی لابی دیجیتاڵ دەکەم.')
const whatsapp = computed(() => 'https://wa.me/' + sales.slice(1) + '?text=' +
  encodeURIComponent([message, plan.value].filter(Boolean).join('\n')))

async function open(index, choice = '') {
  stage.value = index
  plan.value = choice
  await nextTick()
  if (!dialog.value) return
  if (!dialog.value.open) dialog.value.showModal()
  dialog.value.scrollTop = 0
  heading.value.focus({ preventScroll: true })
}

defineExpose({ start: (index = 0) => open(index), request: (choice = '') => open(journey.length, choice) })
</script>

<template>
  <dialog ref="dialog" aria-labelledby="dl-dialog-title" :class="{ request: !step }" @click.self="dialog.close()">
    <div v-if="step" class="tour-content">
      <header>
        <div><i class="pi pi-compass"></i> {{ tour }}</div>
        <button class="dl-square" :aria-label="close" @click="dialog.close()"><i class="pi pi-times"></i></button>
      </header>
      <div class="steps">
        <button v-for="(item,i) in journey" :key="item.id"
          :aria-label="(i+1)+'. '+item.title" :aria-current="stage === i ? 'step' : undefined"
          :title="item.title" :class="{ viewed: i <= stage }" @click="open(i)"></button>
      </div>
      <div class="slide" :key="step.id">
        <div class="dl-rise">
          <div class="dl-kicker">{{ tr('المحطة','Step','هەنگاو') }} <bdi dir="ltr">{{ stage + 1 }} / {{ journey.length }}</bdi></div>
          <h2 id="dl-dialog-title" ref="heading" tabindex="-1">{{ step.title }}</h2>
          <p>{{ step.story }}</p>
          <ul><li v-for="feature in step.features" :key="feature"><i class="pi pi-check-circle"></i>{{ feature }}</li></ul>
        </div>
        <TourSample :step="step" />
      </div>
      <footer>
        <button class="dl-link" :disabled="!stage" @click="open(stage-1)"><i class="pi pi-arrow-left dl-arrow"></i>{{ tr('السابق','Back','پێشوو') }}</button>
        <button v-if="!isLast" class="dl-link skip" @click="open(journey.length)">{{ trial }}</button>
        <button class="dl-btn main" data-next @click="open(stage+1)">
          {{ isLast ? tr('إنهاء الجولة','Finish tour','کۆتایی گەشت') : tr('التالي','Next','دواتر') }} <i class="pi pi-arrow-right dl-arrow"></i>
        </button>
      </footer>
    </div>
    <div v-else class="trial-panel dl-rise">
      <button class="dl-square" :aria-label="close" @click="dialog.close()"><i class="pi pi-times"></i></button>
      <img src="/logo-192x192.png" alt="">
      <h2 id="dl-dialog-title" ref="heading" tabindex="-1">{{ tr('اطلب الآن النسخة التجريبية','Request your trial now','ئێستا داوای وەشانی تاقیکردنەوە بکە') }}</h2>
      <strong v-if="plan">{{ plan }}</strong>
      <p>{{ tr('افتح واتساب وأرسل الطلب الجاهز إلى فريق المبيعات لتنسيق تجربة مختبرك.',
        'Open WhatsApp and send the prepared request to sales to arrange your trial.',
        'واتساپ بکەرەوە و داواکاریی ئامادەکراو بۆ فرۆشتن بنێرە بۆ ڕێکخستنی تاقیکردنەوە.') }}</p>
      <a class="dl-btn main" :href="whatsapp" target="_blank" rel="noopener noreferrer"><i class="pi pi-whatsapp"></i>
        {{ tr('اطلب عبر واتساب','Request via WhatsApp','داواکردن بە واتساپ') }}
      </a>
      <RouterLink class="dl-btn" to="/register">{{ register }}</RouterLink>
      <a class="dl-link" :href="'tel:'+sales"><i class="pi pi-phone"></i><bdi dir="ltr">{{ sales }}</bdi></a>
    </div>
  </dialog>
</template>

<style scoped>
:global(html:has(.dl-site dialog[open])) { overflow:hidden }
dialog { color:var(--ink); width:min(940px,94vw); max-height:92dvh; padding:0; border:0; border-radius:26px; margin:auto; background:white; box-shadow:0 24px 80px #0a213d33; overscroll-behavior:contain }
dialog::backdrop { background:#071f3c99; backdrop-filter:blur(6px) }
.tour-content { padding:22px 30px 0 }
header,header div,footer,.steps,li { display:flex; align-items:center; gap:12px }
header,footer { justify-content:space-between; font-size:18px; font-weight:700 }
header i,.slide i,strong { color:var(--teal) }
.steps { gap:5px; padding-block:5px }
.steps button { display:grid; align-items:center; flex:1; height:28px }
.steps button:before { content:''; height:5px; border-radius:5px; background:#e4ecef }
.steps button.viewed:before,.steps button:hover:before { background:#12b7a4 }
.steps button[aria-current]:before { background:var(--teal) }
.slide { display:grid; grid-template-columns:1.18fr 1fr; align-items:stretch; gap:24px; padding:16px 0 24px; min-height:415px }
h2 { font-size:clamp(24px,3vw,32px); line-height:1.35; font-weight:900; outline:none }
p { color:var(--muted); font-size:17px; margin-block:12px 20px }
li { align-items:baseline; font-weight:700; margin-top:12px; line-height:1.6 }
footer { position:sticky; bottom:0; background:white; border-top:1px solid var(--line); padding-block:15px; z-index:1 }
footer .dl-btn { min-width:136px }
footer .dl-link { font-size:16px }
footer .dl-link:disabled { opacity:.35; cursor:default }
.skip { margin-inline-start:auto; margin-inline-end:10px }
.request { width:min(480px,94vw) }
.trial-panel { text-align:center; padding:38px 32px; background:radial-gradient(circle at 50% 0,#dff9f5,transparent 46%) }
.trial-panel img { width:72px; margin:0 auto 20px }
.trial-panel .dl-square { position:absolute; inset-inline-end:18px; top:18px }
.trial-panel .dl-btn { width:100%; margin-bottom:12px }
.trial-panel .dl-link { margin-top:10px }
@media(max-width:700px) {
  .tour-content { padding:14px 16px 0 }
  header { font-size:16px }
  header div>i { display:none }
  .slide { grid-template-columns:1fr; gap:16px; min-height:0; padding:4px 0 12px }
  .slide .dl-kicker { margin-bottom:4px; font-size:14px }
  p,li { font-size:15px; margin:7px 0 }
  footer { padding-block:10px; gap:8px }
  footer .dl-btn { min-width:95px; min-height:44px; padding:10px 12px }
  .skip { display:none }
  .trial-panel { padding:32px 18px }
  .trial-panel p { margin-block:14px 24px }
}
</style>
