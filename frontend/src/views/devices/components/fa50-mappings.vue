<script setup>
import { computed, onMounted, ref } from 'vue';
import Dialog from 'primevue/dialog';
import { $http } from '@/plugins/axios';
import { useToast } from '@/composables/useToast';

const props = defineProps({ device: { type: Object, required: true }, sourceKey: String });
const emit = defineEmits(['close', 'saved']);
const url = '/devices/' + props.device.id + '/test-mappings';
const toast = useToast();
const ar = (localStorage.getItem('locale') || 'ar') === 'ar';
const label = (arabic, english) => ar ? arabic : english;
const model = ref('');
const rows = ref([]), tests = ref([]), selected = ref(null), target = ref(null);
const busy = ref(false), error = ref(''), query = ref(''), search = ref(''), pending = ref(false);
const match = (values, term) => values.join(' ').toLowerCase().includes(term.trim().toLowerCase());
const options = computed(() => tests.value.filter(test =>
    selected.value?.unit && test.unit?.trim() === selected.value.unit &&
    match([test.name, test.shortcut, test.interface_code, test.id], search.value)));
const valid = row => row.test_id && tests.value.some(test => test.id === row.test_id && test.unit?.trim() === row.unit);
const linked = computed(() => rows.value.filter(valid).length);
const filtered = computed(() => rows.value.filter(row =>
    (!pending.value || !valid(row)) && match([row.name, row.code, row.unit], query.value)));
const saved = computed(() => tests.value.find(test => test.id === selected.value?.test_id));
function select(row) {
    selected.value = row;
    target.value = valid(row) ? row.test_id : null;
    error.value = search.value = '';
}
async function load() {
    busy.value = true;
    error.value = '';
    try {
        const {data} = await $http.get(url);
        model.value = data.model || 'Genrui FA50';
        rows.value = data.rows;
        tests.value = data.tests;
        const key = selected.value?.key || props.sourceKey;
        if (rows.value.length) select(rows.value.find(r => r.key === key) || rows.value[0]);
    } catch (e) {
        error.value = e.response?.data?.message || label('تعذر تحميل التحاليل', 'Unable to load tests');
    } finally { busy.value = false; }
}
async function save(id) {
    const row = selected.value;
    busy.value = true;
    error.value = '';
    try {
        const {data} = await $http.put(url, {key: row.key, test_id: id, previous_id: row.test_id});
        row.test_id = data.test_id;
        if (id) pending.value = false;
        select(row);
        toast.success(id ? label('تم حفظ الربط', 'Mapping saved') : label('تم إلغاء الربط', 'Mapping removed'));
        emit('saved');
    } catch (e) {
        error.value = e.response?.data?.message || label('تعذر حفظ الربط', 'Could not save mapping');
    } finally { busy.value = false; }
}
onMounted(load);
</script>

<template>
    <Dialog visible modal :closable="!busy" :closeOnEscape="!busy" @update:visible="emit('close')"
        :header="label('ربط التحاليل', 'Test mapping') + ' · ' + device.name"
        :dir="ar ? 'rtl' : 'ltr'" :style="{width:'58rem',maxWidth:'96vw'}">
        <div class="flex items-center justify-between gap-2 pb-3 text-sm">
            <bdi class="text-teal-800 font-semibold">{{ model }} · {{ linked }} / {{ rows.length }} {{ label('مربوط', 'mapped') }}</bdi>
            <button class="text-blue-700 underline" :disabled="busy" @click="load">{{ label('تحديث القائمة', 'Refresh list') }}</button>
        </div>
        <p v-if="error" role="alert" class="p-3 mb-3 bg-red-50 text-red-800 rounded-lg">{{ error }}</p>
        <p v-if="busy && !rows.length">{{ label('جارٍ التحميل…', 'Loading…') }}</p>
        <fieldset v-if="selected" :disabled="busy" class="grid grid-cols-1 md:grid-cols-5 gap-4 min-w-0">
            <div class="md:col-span-2 rounded-xl border border-slate-200 overflow-hidden">
                <div class="p-3 bg-slate-50 space-y-2">
                    <input type="search" v-model="query" class="w-full border rounded-lg px-3 py-2 text-sm" :placeholder="label('بحث باسم أو كود الجهاز', 'Search analyzer tests')" />
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" v-model="pending" />{{ label('غير المربوطة فقط', 'Unmapped only') }}</label>
                </div>
                <div class="max-h-44 md:max-h-80 overflow-y-auto">
                    <p v-if="!filtered.length" class="p-4 text-slate-500">{{ label('لا توجد نتائج', 'No results') }}</p>
                    <button v-for="row in filtered" :key="row.key" @click="select(row)" :aria-pressed="row.key === selected.key"
                        class="w-full flex items-center gap-2 justify-between text-start border-t p-3 hover:bg-slate-50"
                        :class="row.key === selected.key ? 'bg-teal-50 border-s-4 border-s-teal-600' : ''">
                        <span class="min-w-0 break-all"><bdi class="block font-semibold">{{ row.name }}</bdi>
                            <bdi class="block text-xs text-slate-600">{{ row.unit || '—' }} · {{ row.last_seen_at ? label('وارد', 'Received') : label('مبدئي', 'Preset') }}</bdi>
                        </span>
                        <span class="text-xs shrink-0" :class="valid(row) ? 'text-teal-700' : 'text-amber-800'">
                            {{ valid(row) ? label('مربوط', 'Linked') : label('غير مربوط', 'Unmapped') }}
                        </span>
                    </button>
                </div>
            </div>
            <div class="md:col-span-3 p-4 rounded-xl border border-slate-200 space-y-3 min-w-0">
                <div class="text-sm text-slate-500">{{ label('تحليل الجهاز', 'Analyzer test') }}</div>
                <bdi class="block text-lg font-bold break-all">{{ selected.name }} · {{ selected.unit || '—' }}</bdi>
                <bdi class="block text-sm font-mono">{{ selected.code }}</bdi>
                <p v-if="selected.test_id" class="text-sm break-words">{{ label('الربط الحالي:', 'Current mapping:') }}
                    <bdi>{{ saved?.name }} #{{ selected.test_id }}</bdi>
                    <span v-if="!valid(selected)" class="text-amber-800">{{ label('غير متاح أو تغيرت الوحدة', 'Unavailable or unit changed') }}</span>
                </p>
                <label for="fa50-search" class="block font-semibold">{{ label('تحليل المختبر الرقمي', 'Digital Lab test') }}</label>
                <input id="fa50-search" type="search" v-model="search" @input="target = null" class="w-full px-3 py-2 rounded-lg border"
                    :placeholder="label('الاسم، الاختصار أو كود الربط', 'Name, shortcut or interface code')" />
                <select v-model="target" id="fa50-target" dir="ltr" class="w-full px-3 py-2 rounded-lg border" :aria-label="label('اختر التحليل', 'Select test')">
                    <option :value="null" disabled>{{ label('اختر التحليل المطابق', 'Choose matching test') }}</option>
                    <option v-for="test in options" :key="test.id" :value="test.id">
                        {{ [test.name, test.shortcut, test.unit, '#' + test.id].filter(Boolean).join(' · ') }}
                    </option>
                </select>
                <p class="text-sm text-slate-600">{{ label('تظهر فقط التحاليل الرقمية بنفس الوحدة. لا يجري تحويل القيم. الربط لا يعدّل النتائج المطبّقة.', 'Only numeric tests with identical units are shown. No value conversion or changes to applied results.') }}</p>
                <p v-if="!options.length" class="text-amber-800 text-sm">{{ label('لا يوجد تطابق. راجع البحث والوحدة في دليل التحاليل.', 'No match. Check your search and catalog units.') }}</p>
                <div class="flex gap-3 items-center">
                    <button @click="save(target)" :disabled="!target || target === selected.test_id" class="bg-teal-700 text-white px-4 py-2 rounded-lg disabled:opacity-50">{{ label('حفظ الربط', 'Save mapping') }}</button>
                    <button v-if="selected.test_id" @click="save(null)" class="text-red-700 px-2 py-2">{{ label('إلغاء الربط', 'Unlink') }}</button>
                </div>
            </div>
        </fieldset>
    </Dialog>
</template>
