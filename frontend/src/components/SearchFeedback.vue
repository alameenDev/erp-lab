<script setup>
import { ref, watch, onUnmounted } from 'vue';
const props = defineProps({ busy: Boolean, error: String });
defineEmits(['retry']);
const visible = ref(false);
const english = localStorage.getItem('locale') === 'en';
let timer;
watch(() => props.busy, busy => {
  clearTimeout(timer);
  visible.value = false;
  if (busy) timer = setTimeout(() => { visible.value = true; }, 400);
}, { immediate: true });
onUnmounted(() => clearTimeout(timer));
</script>
<template>
  <div class="min-h-6 text-xs mt-1" data-testid="search-feedback" aria-live="polite">
    <span v-if="error" role="alert" class="text-red-700">
      {{ english ? 'Search could not be updated. Previous results are still shown.' : 'تعذر تحديث البحث. النتائج السابقة ما زالت معروضة.' }}
      <button type="button" class="underline ms-2" :disabled="busy" @click="$emit('retry')">{{ english ? 'Retry' : 'إعادة المحاولة' }}</button>
    </span>
    <span v-else-if="visible" role="status" class="text-slate-500">{{ english ? 'Updating results…' : 'جارٍ تحديث النتائج…' }}</span>
  </div>
</template>
