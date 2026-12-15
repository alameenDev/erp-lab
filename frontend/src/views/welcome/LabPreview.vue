<script setup>
import { tr } from './locale'

const stats = [
  ['users', tr('المرضى','Patients','نەخۆش'), '128'],
  ['wave-pulse', tr('التحاليل','Tests','پشکنین'), '346'],
  ['file-check', tr('تقارير جاهزة','Reports ready','ڕاپۆرتی ئامادە'), '102'],
]
const curve = 'M0 106 C23 104 30 63 60 74 S98 101 128 72 S165 22 192 44 S228 94 256 76 S292 22 320 34 S359 76 384 58 S422 14 448 14'
</script>

<template>
  <div class="preview" aria-hidden="true">
    <div class="board">
      <aside>
        <img src="/logo-192x192.png" alt="">
        <i v-for="icon in ['th-large','users','receipt','barcode','file','chart-bar','cog']" :key="icon" :class="'pi pi-' + icon"></i>
      </aside>
      <div class="data">
        <div class="bar">
          <strong>{{ tr('لوحة التحكم','Dashboard','داشبۆرد') }}</strong>
          <i class="pi pi-search"></i><i class="pi pi-bell"></i><i class="pi pi-user"></i>
        </div>
        <div class="metrics">
          <div v-for="[icon, name, value] in stats" :key="name">
            <i :class="'pi pi-' + icon"></i><span>{{ name }}</span><b>{{ value }}</b>
          </div>
        </div>
        <div class="chart">
          <div class="bar">
            <strong>{{ tr('نشاط المختبر','Lab activity','چالاکیی تاقیگە') }}</strong>
            <span>{{ tr('آخر ٧ أيام','Last 7 days','٧ ڕۆژی ڕابردوو') }}</span>
          </div>
          <svg viewBox="0 0 486 148" dir="ltr">
            <defs>
              <linearGradient id="dl-wash" x1="0" y1="0" x2="0" y2="1">
                <stop stop-color="#14c6b6" stop-opacity=".36"/><stop offset="1" stop-color="#14c6b6" stop-opacity=".01"/>
              </linearGradient>
            </defs>
            <g transform="translate(28,8)">
              <g v-for="(y, i) in [0,40,80,120]" :key="y">
                <path :d="'M0 '+y+' h448'" stroke="#dae6ed" stroke-dasharray="4 4"/>
                <text x="-9" :y="y+4" text-anchor="end" font-size="10" fill="#7990a4">{{ 150-i*50 }}</text>
              </g>
              <path :d="curve+' V120 H0 Z'" fill="url(#dl-wash)" class="area"/>
              <path :d="curve" stroke="#05af9f" stroke-width="3.8" fill="none" stroke-linecap="round" pathLength="1" class="trace"/>
              <g class="area">
                <path d="M320 34V120" stroke="#06b399" stroke-dasharray="4"/>
                <circle cx="320" cy="34" r="10" fill="#07b5a4" opacity=".24"/>
                <circle cx="320" cy="34" r="5" stroke="white" stroke-width="2" fill="#04988f"/>
                <rect x="296" y="-1" rx="7" width="48" height="21" fill="#102d49"/>
                <text x="320" y="14" font-size="13" font-weight="bold" text-anchor="middle" fill="white">108</text>
                <circle cx="448" cy="14" r="5" stroke="white" stroke-width="2" fill="#04988f"/>
              </g>
              <text v-for="(n, i) in [8,9,10,11,12,13,14,15]" :key="n" :x="i*64" y="137" font-size="12" text-anchor="middle" fill="#7990a4">{{ n }}</text>
            </g>
          </svg>
        </div>
        <div class="orders">
          <div class="bar" v-for="(test,i) in ['CBC','TSH · T3 · T4']" :key="test">
            <i class="pi pi-file"></i><b dir="ltr">#{{ 1042 - i }}</b><span>{{ test }}</span>
            <em>{{ i ? tr('قيد الفحص','Processing','پشکنین') : tr('مكتمل','Complete','تەواو') }}</em>
          </div>
        </div>
      </div>
    </div>
    <div class="float notice">
      <i class="pi pi-whatsapp"></i>
      <div><b>{{ tr('تم إرسال النتيجة','Result sent','ئەنجام نێردرا') }}</b>
        <span>{{ tr('عبر واتساب','via WhatsApp','لە واتساپ') }}</span></div>
      <i class="pi pi-check-circle"></i>
    </div>
    <div class="float sample">
      <svg viewBox="0 0 60 115" width="60" fill="none">
        <defs>
          <linearGradient id="glass"><stop stop-color="#9ccad5"/><stop offset=".28" stop-color="#fff"/><stop offset=".73" stop-color="#dfedf6"/><stop offset="1" stop-color="#9bb9d3"/></linearGradient>
          <linearGradient id="cap"><stop stop-color="#5338b1"/><stop offset=".27" stop-color="#ac9cff"/><stop offset=".85" stop-color="#7e61e1"/><stop offset="1" stop-color="#4e30bb"/></linearGradient>
          <linearGradient id="blood"><stop stop-color="#931a44"/><stop offset=".38" stop-color="#f64e6a"/><stop offset="1" stop-color="#a21d43"/></linearGradient>
        </defs>
        <g transform="rotate(14 30 57)">
          <rect x="16" y="8" width="28" height="100" rx="14" fill="url(#glass)"/>
          <path d="M19 49 Q30 51 41 49V94a11 11 0 1 1-22 0Z" fill="url(#blood)"/>
          <rect x="16" y="39" width="28" height="42" fill="white"/>
          <path d="M21 45H39 M21 49H39M21 52H39M21 58H39M21 60H39M21 65H39M21 69H39M21 74H39" stroke="#243755" stroke-width="2"/>
          <rect x="22" y="20" width="3" height="79" rx="1.5" fill="white" opacity=".5"/>
          <rect x="12" y="6" width="36" height="26" rx="5" fill="url(#cap)"/>
          <path d="M15 10H46M15 27H46" stroke="#472293" stroke-width="2" opacity=".45"/>
        </g>
      </svg>
      <div><b dir="ltr">CBC · #1042</b><span class="code"></span></div>
    </div>
  </div>
</template>
<style scoped>
.preview { position:relative; width:100%; font-size:clamp(8px,1.03vw,14px); padding:3.6em 2.4em; isolation:isolate; user-select:none }
.board { background:#f5f9fc; display:flex; border-radius:1.55em; border:.48em solid white; overflow:hidden; box-shadow:0 2em 5em #0e506229,0 .3em 1em #0e456319,0 0 0 1px #dcebee }
aside { display:flex; align-items:center; flex-direction:column; gap:.85em; background:#102b47; width:10%; padding:1.3em 0; color:#a6c0d4 }
aside img { width:65%; margin-bottom:1em }
aside i { display:grid; place-items:center; width:2.4em; height:2.4em; font-size:1.1em }
aside i:first-of-type { background:#0ab6a6; color:white; border-radius:.65em }
.data { flex:1; min-width:0; padding:1.2em }
.bar,.metrics { display:flex; align-items:center; gap:.82em }
.bar strong { margin-inline-end:auto; font-size:1.32em }
.bar i { color:#61758a; font-size:1.15em }
.bar .pi-user { color:var(--teal); padding:.48em; border-radius:50%; background:#cbf2ef }
.metrics { margin:1em 0 }
.metrics div,.chart,.orders { border:1px solid #e8eff5; background:white; border-radius:.85em; padding:.85em; box-shadow:0 .18em .55em #13305e06 }
.metrics div { flex:1; display:grid; grid-template-columns:auto 1fr; align-items:center; column-gap:.66em; line-height:1.35 }
.metrics i { grid-row:1/3; font-size:1.2em; border-radius:.68em; padding:.62em; color:#079f94; background:#def9f6 }
.metrics div:nth-child(2) i { background:#eeeaff; color:#8561de }
.metrics div:last-child i { background:#e5f1ff; color:#4284ee }
.metrics b { font-size:1.55em }
.metrics span,.chart span { font-size:.84em; font-weight:700; color:#546e85 }
.chart { padding:1em 1.3em .7em }
.chart strong { font-size:1.1em }
.chart svg { width:100%; margin-top:.7em; font-family:Arial }
.trace { stroke-dasharray:1; animation:trace 1.75s .28s both ease-in-out }
.area { animation:appear .7s 1.35s both }
.orders { margin-top:.92em; padding:.4em 1em }
.orders .bar { font-size:.93em; padding:.38em 0; font-weight:700 }
.orders .bar+.bar { border-top:1px solid #e8eef2 }
.orders span { color:#60728d; margin-inline-start:1.6em }
.orders em { color:#027764; background:#e1faf3; font-style:normal; margin-inline-start:auto; font-size:.85em; border-radius:2em; padding:.16em .8em }
.orders .bar:last-child em { color:#a35b06; background:#fff2de }
.float { position:absolute; display:flex; gap:.85em; align-items:center; background:#fffffffa; padding:.9em 1.25em; border-radius:1.2em; box-shadow:0 1em 2.3em #18446320,0 .2em .6em #1844630d; border:1px solid #e6f0f4; line-height:1.5; animation:dlRise .7s .7s both, drift 2.7s 1.4s ease-in-out 1 }
.float b { display:block; font-size:1.1em }
.float span { display:block; color:var(--muted); font-size:.92em }
.notice { top:.35em; inset-inline-end:-.4em }
.notice .pi-whatsapp { color:white; background:#21be77; border-radius:50%; font-size:1.75em; padding:.37em }
.notice .pi-check-circle { color:#159f76; margin-inline-start:.4em; font-size:1.15em }
.sample { bottom:-.1em; inset-inline-start:-.55em; direction:ltr; padding-inline-start:.65em; animation-delay:.35s,2.2s }
.preview:dir(rtl) .sample { left:auto; right:-.55em }
.sample svg { width:4.45em; margin-block:-2em; filter:drop-shadow(0 .4em .3em #1d375b26) }
.code { height:2em; margin-top:.2em; position:relative; background:repeating-linear-gradient(90deg,#122d49 0 2px,transparent 2px 4px,#122d49 4px 5px,transparent 5px 7px,#122d49 7px 10px,transparent 10px 13px) }
.code::after { content:""; position:absolute; inset:0 -3px auto; height:2px; background:#04e5cd; box-shadow:0 0 6px #05dbbd; animation:scan 2.4s 2 }
@keyframes trace { from{stroke-dashoffset:1} }
@keyframes scan { 0%,100% {top:0; opacity:0} 20%,75% {opacity:1} 90% {top:100%;opacity:0} }
@keyframes appear { from{ opacity:0 } }
@keyframes drift { 50% { translate:0 -.6em } }
@media(max-width:900px){ .preview { max-width:590px; font-size:min(2.05vw,13px); margin-inline:auto } }
</style>
