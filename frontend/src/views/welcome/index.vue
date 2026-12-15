<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import ClientLabsMap from '@/components/client-map/ClientLabsMap.vue'
import PublicHeader from './PublicHeader.vue'
import LabPreview from './LabPreview.vue'
import JourneyDialog from './JourneyDialog.vue'
import Offers from './Offers.vue'
import { brand, lang, register, sales, signIn, tour, tr, trial } from './locale'
import { journey, searchable } from './journey'

const dialog = ref(null)
const query = ref('')
const features = tr('خصائص النظام','Features','تایبەتمەندییەکان')
const pricing = tr('الأسعار','Pricing','نرخەکان')
const faq = tr('الأسئلة الشائعة','FAQs','پرسیارە باوەکان')
const matches = computed(() => {
  const words = searchable(query.value).split(/\s+/)
  return journey.filter(item => {
    const contents = searchable([item.id, item.title, item.story, ...item.features].join(' '))
    return words.every(word => contents.includes(word))
  })
})
const sections = ref(null)
let observer
onMounted(() => {
  if (!window.IntersectionObserver || matchMedia('(prefers-reduced-motion: reduce)').matches) return
  observer = new IntersectionObserver(entries => {
    for (const item of entries) {
      if (!item.isIntersecting) continue
      item.target.classList.add('dl-rise')
      observer.unobserve(item.target)
    }
  }, { rootMargin:'0px 0px -50px' })
  sections.value.querySelectorAll('[data-reveal]').forEach(el => observer.observe(el))
})
onUnmounted(() => observer?.disconnect())
</script>

<template>
  <div ref="sections" class="dl-site" :lang="lang" :dir="lang === 'en' ? 'ltr' : 'rtl'">
    <PublicHeader>
      <a href="#features">{{ features }}</a>
      <button @click="dialog.start()">{{ tr('جولة تفاعلية','Take a tour','گەشتی کارلێککار') }}</button>
      <a href="#pricing">{{ pricing }}</a>
      <a href="#faq">{{ faq }}</a>
      <template #action>
        <RouterLink to="/login" class="dl-btn dark">{{ signIn }} <i class="pi pi-sign-in dl-arrow"></i></RouterLink>
      </template>
    </PublicHeader>

    <main>
      <section class="hero">
        <div class="dl-width stage">
          <div class="intro dl-rise">
            <span class="eyebrow"><i class="pi pi-wave-pulse"></i>{{ tr('نظام إدارة المختبرات الطبية','Medical laboratory management','سیستەمی بەڕێوەبردنی تاقیگەی پزیشکی') }}</span>
            <h1>{{ tr('مختبرك بالكامل،','Your whole lab,','هەموو تاقیگەکەت،') }}<br>
              <span>{{ tr('في نظام واحد.','in one system.','لە یەک سیستەمدا.') }}
                <svg viewBox="0 0 345 20" preserveAspectRatio="none" aria-hidden="true">
                  <path d="M3 17Q144 -5 341 11 Q182 2 45 18" fill="#74e6d4"/>
                </svg>
              </span>
            </h1>
            <p>{{ tr('من استقبال المريض إلى وصول النتيجة على هاتفه. أدِر الفواتير والعينات والأجهزة وتابع أداء مختبرك من مكان واحد.',
              'From check-in to results on a patient’s phone. Manage billing and samples, connect analyzers and track performance in one place.',
              'لە پێشوازیی نەخۆشەوە تا گەیشتنی ئەنجام بۆ مۆبایلی. پسوڵە و نموونە بەڕێوە ببە، ئامێرەکان ببەستەوە و کارایی تاقیگەکەت ببینە.') }}</p>
            <div class="hero-actions">
              <button class="dl-btn main" data-trial @click="dialog.request()">{{ trial }} <i class="pi pi-arrow-right dl-arrow"></i></button>
              <button class="dl-btn" data-tour :aria-label="tour" @click="dialog.start()">
                <i class="pi pi-play-circle"></i>{{ tr('تعرّف على النظام','Explore the system','سیستەمەکە بناسە') }}
              </button>
            </div>
            <div class="footnote"><i class="pi pi-compass"></i>
              {{ tr('جولة تفاعلية بدون تسجيل أو تحميل','Interactive tour · No login or download','گەشتی کارلێککار بەبێ تۆمارکردن و داگرتن') }}
            </div>
          </div>
          <div class="showcase dl-rise">
            <div class="orbits" aria-hidden="true"><span></span><span></span><span></span></div>
            <LabPreview />
          </div>
        </div>
      </section>

      <section class="dl-width walkthrough" data-reveal>
        <div>
          <h2>{{ tour }}</h2>
          <p>{{ tr('تابع رحلة عيّنة خطوة بخطوة، ثم راجع حصيلة اليوم بعين المالك.',
            'Follow a sample, then review the day from the owner’s perspective.',
            'هەنگاو بە هەنگاو نموونەیەک ببینە، پاشان لە دیدی خاوەنەوە ڕۆژەکە بپشکنە.') }}</p>
        </div>
        <div class="path" aria-hidden="true">
          <i v-for="symbol in ['users','barcode','wave-pulse','file-check','mobile']" :key="symbol" :class="'pi pi-'+symbol"></i>
        </div>
        <button class="dl-btn" @click="dialog.start()">
          <i class="pi pi-play"></i>{{ tr('ابدأ الجولة','Start the tour','دەست پێ بکە') }}
        </button>
      </section>

      <section id="features" class="dl-width dl-section">
        <div class="feature-head" data-reveal>
          <div>
            <div class="dl-kicker">{{ features }}</div>
            <h2 class="dl-title">{{ tr('استكشف كل قسم في مختبرك','Explore every department','بەشەکانی تاقیگەکەت ببینە') }}</h2>
          </div>
          <label class="search">
            <i class="pi pi-search"></i>
            <input type="search" v-model="query" class="dl-input" :aria-label="features"
              :placeholder="tr('ابحث عن ميزة، مثل الباركود أو الدوام','Find a feature, e.g. barcode or shifts','بگەڕێ، بۆ نموونە بارکۆد یان دەوام')">
          </label>
        </div>
        <div class="catalogue">
          <button v-for="item in matches" :key="item.id" class="feature" :data-feature="item.id"
            @click="dialog.start(journey.indexOf(item))">
            <span class="feature-title"><i :class="'pi pi-'+item.icon"></i>{{ item.title }}<i class="pi pi-arrow-right dl-arrow"></i></span>
            <span v-for="point in item.features" :key="point" class="point">{{ point }}</span>
          </button>
        </div>
        <div v-if="!matches.length" class="empty" role="status">
          {{ tr('ما لقينا خاصية بهذا الاسم.','No matches found.','هیچ نەدۆزرایەوە.') }}
          <button class="dl-link" @click="query = ''">{{ tr('اعرض كل الخصائص','Show all features','هەمووی ببینە') }}</button>
        </div>
      </section>

      <ClientLabsMap />
      <Offers :pricing="pricing" :faq="faq" @request="dialog.request($event)" />
    </main>
    <footer>
      <div class="dl-width">
        <b>{{ brand }} © {{ new Date().getFullYear() }}</b>
        <RouterLink to="/login">{{ signIn }}</RouterLink>
        <RouterLink to="/register">{{ register }}</RouterLink>
        <a href="https://www.youtube.com/@widesight1456" target="_blank" rel="noopener noreferrer"><i class="pi pi-youtube"></i>{{ tr('شرح النظام','Tutorials','فێرکاری') }}</a>
        <a :href="'tel:'+sales" dir="ltr"><i class="pi pi-phone"></i>{{ sales }}</a>
      </div>
    </footer>
    <JourneyDialog ref="dialog" />
  </div>
</template>
<style scoped>
.hero {
  background:radial-gradient(ellipse at 15% 58%,#c7f6ef 0,transparent 41%),radial-gradient(ellipse at 40% 10%,#e3f2ff,transparent 52%),linear-gradient(160deg,#f9fdff 50%,#f2fcfa);
  position:relative; overflow:hidden;
}
.hero::before {
  content:''; position:absolute; inset:0; opacity:.45; background-image:radial-gradient(#8db8c8 .9px,transparent 1px);
  background-size:20px 20px; mask-image:linear-gradient(to right,black,transparent 68%);
}
:dir(ltr) .hero::before { transform:scaleX(-1) }
.stage { position:relative; display:grid; grid-template-columns:.94fr 1.06fr; gap:4%; align-items:center; padding:clamp(58px,6.4vw,98px) 0 clamp(86px,8vw,126px) }
.intro { z-index:1 }
.eyebrow,.footnote,.hero-actions,.walkthrough,.path,footer div,footer a,.feature-title,.feature-head { display:flex; align-items:center; gap:12px }
.eyebrow { display:inline-flex; background:#dff7f4; border:1px solid #bcf1e9; color:#00776f; font-weight:700; font-size:15px; border-radius:24px; padding:6px 16px }
.eyebrow i { font-size:19px }
h1 { font-weight:900; font-size:clamp(39px,4.36vw,62px); line-height:1.26; margin:19px 0 24px }
h1 span { position:relative; color:#009c91; background:linear-gradient(100deg,#0085a2,#03aa93); background-clip:text; -webkit-text-fill-color:transparent }
h1 svg { position:absolute; bottom:-.21em; width:78%; inset-inline-start:16%; height:.29em; transform-origin:right; animation:stroke .8s .45s both }
@keyframes stroke { from { transform:scaleX(0) } }
.intro p { color:var(--muted); font-size:clamp(17px,1.45vw,20px); line-height:1.85; max-width:520px; text-wrap:pretty }
.hero-actions { margin:28px 0 16px; flex-wrap:wrap }
.hero-actions .dl-btn { min-height:56px }
.pi-play-circle { color:var(--teal); font-size:23px }
.footnote { color:#506b81; font-size:15px; gap:8px }
.footnote i { color:var(--teal) }
.showcase { position:relative; animation-delay:.16s; min-width:0 }
.orbits,.orbits::before,.orbits::after { position:absolute; border:1px solid #45baa642; border-radius:50%; pointer-events:none }
.orbits { width:105%; aspect-ratio:1; top:50%; left:50%; transform:translate(-50%,-50%) }
.orbits::before,.orbits::after { content:''; inset:5%; border-style:dashed }
.orbits::after { inset:12%; background:#6ae1d326 }
.orbits span { position:absolute; left:16%; top:12%; width:12px; height:12px; border-radius:50%; background:#4fcebc; box-shadow:0 0 0 7px #84dfcf36 }
.orbits span:nth-child(2) { top:7%; left:76%; background:#89b7ec; box-shadow:0 0 0 6px #9cc9f93d }
.orbits span:nth-child(3) { top:91%; left:22%; width:9px; height:9px }
.walkthrough { position:relative; margin-top:-40px; padding:34px 4%; border-radius:26px; color:white; justify-content:space-between; gap:28px; background:radial-gradient(ellipse at 66% 140%,#0c6f75,transparent 62%),#0d2845; box-shadow:0 18px 36px #122f4617 }
.walkthrough h2 { font-size:clamp(22px,2vw,28px); font-weight:900 }
.walkthrough p { color:#cee5ef; margin-top:4px }
.walkthrough button { flex-shrink:0; color:var(--teal) }
.path { flex:1; max-width:350px; justify-content:space-between; position:relative }
.path::before { content:''; position:absolute; width:98%; height:1px; background:repeating-linear-gradient(to right,#6ecacb 0 4px,transparent 4px 8px) }
.path i { z-index:1; display:grid; place-items:center; width:42px; height:42px; font-size:19px; background:#174461; color:#a0f7ed; border:1px solid #477185; border-radius:50% }
.path i:nth-child(3) { background:#08ad9e; color:white; width:52px; height:52px; font-size:24px; border:0; box-shadow:0 0 0 7px #1cc3ad25 }
.dl-section { padding-block:90px }
.feature-head { justify-content:space-between; margin-bottom:34px; align-items:end }
.search { position:relative; width:min(365px,100%) }
.search input { padding-inline-start:45px; font-size:16px }
.search i { position:absolute; inset-inline-start:17px; top:17px; color:var(--teal) }
.catalogue { display:grid; grid-template-columns:repeat(3,1fr); gap:18px }
.feature { padding:24px; border-radius:20px; border:1px solid var(--line); text-align:start; transition:transform .22s,box-shadow .22s,border-color .22s; display:flex; flex-direction:column; gap:9px }
.feature:hover { transform:translateY(-4px); box-shadow:0 15px 35px #1c425810; border-color:#8fddd4 }
.feature-title { font-size:21px; font-weight:900; margin-bottom:6px; width:100% }
.feature-title i:first-child { font-size:20px; color:var(--teal); background:var(--mint); border-radius:13px; padding:13px }
.feature:nth-child(3n+2) .feature-title i:first-child { background:#edf3ff; color:#3564b9 }
.feature:nth-child(3n) .feature-title i:first-child { background:#f2efff; color:#7552b7 }
.feature-title i:last-child { margin-inline-start:auto; color:var(--teal) }
.point { color:var(--muted); display:flex; gap:9px; font-size:15px; line-height:1.6 }
.point::before { content:''; margin-top:9px; border-radius:100%; width:5px; flex-shrink:0; height:5px; background:#69b4ac }
.empty { text-align:center; padding:36px 0 }
footer { background:#0c2640; color:#e8f4f7; padding-block:32px }
footer div { flex-wrap:wrap; justify-content:center; gap:18px 30px }
footer b { margin-inline-end:auto }
footer a:hover { color:#77ede1 }
@media(max-width:1100px){
  .path { display:none }
  .catalogue { grid-template-columns:1fr 1fr }
  .hero-actions .dl-btn { font-size:16px; padding-inline:14px }
}
@media(max-width:900px){
  .stage { grid-template-columns:1fr; text-align:center; gap:22px; padding:46px 0 75px }
  .intro p { margin:auto }
  .hero-actions,.footnote { justify-content:center }
  .orbits { width:min(100%,600px); max-height:100% }
  .feature-head { align-items:start; flex-direction:column }
}
@media(max-width:680px){
  .hero-actions { gap:8px; margin:20px 0 13px }
  .hero-actions .dl-btn { font-size:14px; padding-inline:9px; min-height:48px; gap:5px }
  .hero-actions .pi { font-size:16px }
  .intro p { font-size:17px; line-height:1.7 }
  .eyebrow,.footnote { font-size:14px }
  h1 { font-size:clamp(33px,10vw,50px); margin:16px 0 19px }
  .walkthrough { flex-direction:column; text-align:center; gap:16px; padding:24px 18px }
  .walkthrough h2 { font-size:21px }
  .dl-section { padding-block:54px }
  .catalogue { grid-template-columns:1fr }
  .feature { padding:18px }
  .feature-head { margin-bottom:22px }
  footer b { margin:0; width:100%; text-align:center }
}
@media(max-width:379px){
  .hero-actions .dl-btn { width:100% }
}
</style>
