<script setup>
import { computed } from 'vue';

const props = defineProps({ images: Object, report: Boolean });
const panels = computed(() => ['WBC', 'RBC', 'PLT'].flatMap(name => {
  const src = props.images?.[name];
  return typeof src === 'string' && src.length <= 65560 &&
    /^data:image\/png;base64,iVBORw0KGgo[A-Za-z0-9+/]*={0,2}$/.test(src) ? [{ name, src }] : [];
}));
</script>

<template>
  <div v-if="panels.length" data-dh3x-histograms data-report-keep-together dir="ltr"
       style="margin:10px 0 4px;break-inside:avoid;page-break-inside:avoid;text-align:left;line-height:1.3">
    <div style="font-size:11px;font-weight:700;letter-spacing:.06em;color:#294954;margin:0 0 5px">
      CBC HISTOGRAMS <span style="font-weight:400;letter-spacing:0"> / Dymind DH3x</span>
    </div>
    <div style="display:flex;gap:10px;align-items:stretch">
      <div v-for="panel in panels" :key="panel.name" :data-dh3x-panel="panel.name"
           style="flex:1;min-width:0;padding:5px 4px;border:1px solid #cfdfe2;border-radius:6px;text-align:center;background:white">
        <div style="font-size:11px;font-weight:700;color:#203740;margin-bottom:2px">{{ panel.name }}</div>
        <img :src="panel.src" :alt="panel.name + ' histogram — Dymind DH3x'" loading="eager"
             :style="{display:'block', width:'auto', height:'auto', maxWidth:'100%', maxHeight: report ? '105px' : '155px', margin:'0 auto'}" />
      </div>
    </div>
    <p v-if="!report && panels.length < 3" dir="rtl" style="color:#92400e;font-size:13px">
      المتوفر {{ panels.length }} من 3 صور. راجع تنبيهات الجهاز قبل إعادة الإرسال.
    </p>
  </div>
</template>
