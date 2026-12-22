<script setup>
import { inject, computed } from "vue";
const props = defineProps({ item: Object });
const box = inject("manualDevice");
const rows = computed(() => box.options(props.item));
const picked = computed(() => box.current(props.item));
</script>

<template>
  <div v-if="box.enabled.value && (box.available(item) || picked)" class="my-1 min-w-[180px] flex-1 print:hidden">
    <select dir="ltr" :disabled="!rows.length && !picked" :aria-label="'Device Results · ' + item.name" :value="picked?.id ?? ''"
      class="w-full max-w-[360px] rounded-lg border border-teal-300 bg-teal-50 p-2 text-xs text-teal-950"
      @change="box.pick(item, $event.target.value)">
      <option value="">Select Result ({{ rows.length }}) · إدخال يدوي</option>
      <option v-for="r in rows" :key="r.id" :value="r.id">
        {{ r.panel ? 'CBC · ' + r.value : r.value + ' ' + r.unit }} | Sample: {{ r.sample || '—' }} {{ r.sample_number }} | {{ r.received_at }} | {{ r.device }} | #{{ r.id }} {{ r.flags }}
      </option>
    </select>
    <p v-if="picked" class="text-xs text-teal-800 mt-1">معاينة فقط · {{ picked.flags }}</p>
  </div>
</template>
