<script setup>
import { computed, ref } from "vue";
import { t } from "@/utils/helper";

const props = defineProps({
     labs: { type: Array, required: true },
     label: { type: String, required: true },
     exclude: Number,
});
const selected = defineModel({ type: Number, default: null });
const query = ref("");
const normalize = (text) => String(text).trim().toLowerCase()
     .replace(/[٠-٩]/g, d => String(d.charCodeAt(0) - 1632))
     .replace(/[أإآ]/g, "ا").replace(/[ً-ْـ]/g, "");
const matches = computed(() => {
     const key = normalize(query.value).replace(/^#/, "");
     return props.labs.filter(lab => lab.id !== props.exclude &&
          (!key || normalize(lab.name).includes(key) || String(lab.id).includes(key)));
});
const current = computed(() => props.labs.find(lab => lab.id === selected.value));
</script>

<template>
     <div class="min-w-0">
          <label class="block text-sm font-semibold text-slate-700 dark-mode:text-slate-200">
               {{ label }} · {{ matches.length }}
               <input type="search" v-model="query" :placeholder="t('search') + ' · #ID'"
                    class="block w-full my-2 rounded-xl border border-slate-200 px-3 py-2 text-sm font-normal dark-mode:bg-slate-800" />
          </label>
          <select v-model="selected" :aria-label="label" @change="query = ''"
               class="w-full px-3 py-2.5 bg-slate-50 dark-mode:bg-slate-800 border border-slate-200 rounded-xl text-sm dark-mode:text-slate-200 cursor-pointer">
               <option :value="null" disabled>{{ t("select_lab") }}</option>
               <option v-if="current && !matches.includes(current)" :value="current.id" disabled>{{ current.name }} · #{{ current.id }}</option>
               <option v-for="lab in matches" :key="lab.id" :value="lab.id">{{ lab.name }} · #{{ lab.id }}</option>
          </select>
          <p v-if="!matches.length" role="status" class="mt-1 text-xs text-gray-500">{{ t("no_results") }}</p>
     </div>
</template>
