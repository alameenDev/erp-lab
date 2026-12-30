import { ref, computed, onUnmounted, provide } from "vue";
import { $http } from "@/plugins/axios";

export function useManualResults(record, flush, finish, canReload) {
  const heldPanels = ref([]), mapped = ref([]), enabled = ref(false), rows = ref([]), choices = ref({}), error = ref("");
  const busy = ref(false), unmapped = ref(false), review = ref(false), confirmed = ref(false);
  const selected = computed(() => Object.values(choices.value));
  const alerts = computed(() => [...new Set(selected.value.flatMap(r => r.alerts || []))]);
  const id = item => Number(item.test_id_fk || item.id);
  const current = item => choices.value[id(item)];
  const tests = computed(() => {
    const r = record.value;
    return [...(r.tests || []), ...[...(r.packages || []), ...(r.test_groups || [])].flatMap(p => p.tests || [])];
  });
  const open = t => !Number(t.is_done) && (t.result == null || t.result === "") && !t.content?.bridge_cbc;
  const options = item => open(item) ? rows.value.filter(r => Number(r.test_id) === id(item)) : [];
  const identity = () => ({invoice_id: record.value.id, patient_id: record.value.patient?.id, barcode: String(record.value.barcode)});
  let timer, loading = false, stopped = false;
  async function refresh() {
    if (loading || busy.value || stopped) return;
    loading = true;
    try {
      const requested = identity();
      const {data} = await $http.post("/manual-results/options?silent=1", requested);
      if (stopped || busy.value) return;
      if (JSON.stringify(requested) !== JSON.stringify(identity())) { heldPanels.value = []; return; }
      heldPanels.value = data.enabled ? data.held_panels || [] : [];
      if (data.manual_version != null && Number(data.manual_version) > Number(record.value.manual_version)) {
        if (!selected.value.length && !review.value && canReload?.()) {
          stopped = true;
          clearInterval(timer);
          finish();
        } else {
          error.value = "وصلت نتيجة جهاز مرتبطة بالباركود. احتفظ بتعديلاتك قبل إعادة فتح التقرير.";
        }
        return;
      }
      enabled.value = !!data.enabled;
      unmapped.value = !!data.unmapped;
      rows.value = data.rows || [];
      mapped.value = (data.mapped || []).map(Number);
      error.value = "";
      for (const r of selected.value) {
        if (!rows.value.some(t => t.id === r.id && t.test_id === r.test_id && t.value === r.value)) {
          choices.value = {};
          review.value = false;
          error.value = "تغيّرت النتائج المتاحة. أعد الاختيار بعد التحقق من العينة.";
          break;
        }
      }
    } catch (e) {
      heldPanels.value = [];
      error.value = e.response?.data?.message || "تعذر تحديث قائمة الأجهزة";
    } finally { loading = false; }
  }
  async function start() {
    if (record.value.manual_version == null || record.value.is_signed || Number(record.value.is_done)) return;
    await refresh();
    if (!stopped && (enabled.value || error.value)) timer = setInterval(() => {
      if (!document.hidden && !review.value) refresh();
    }, 5000);
  }
  onUnmounted(() => { stopped = true; clearInterval(timer); });
  function pick(item, key) {
    confirmed.value = false;
    const row = options(item).find(r => String(r.id) === key);
    if (!row) { delete choices.value[id(item)]; return; }
    const was = choices.value[id(item)];
    if (was?.related && was.related !== row.related) {
      for (const other of selected.value) {
        if (other.related === was.related) delete choices.value[other.test_id];
      }
    }
    choices.value[id(item)] = row;
    if (!row.related) return;
    const others = rows.value.filter(r => r.related === row.related && r.device_id === row.device_id
      && r.test_id !== row.test_id && !choices.value[r.test_id]
      && tests.value.some(t => id(t) === Number(r.test_id) && open(t)));
    if (others.length && new Set(others.map(r => r.test_id)).size === others.length &&
        window.confirm("العينة " + row.sample + " / " + row.sample_number + " · " + record.value.patient.name
        + "\n" + others.map(r => r.name + ": " + r.value + " " + r.unit).join("\n")
        + "\nبعد التأكد من الهوية: موافق لإضافة الكل للمعاينة، إلغاء للمحددة فقط.")) {
      for (const r of others) choices.value[r.test_id] = r;
    }
  }
  function show() { confirmed.value = false; review.value = true; }
  async function save() {
    if (!confirmed.value || busy.value || !selected.value.length) return;
    busy.value = true;
    try {
      const items = selected.value.map(({id,test_id,value}) => ({id,test_id,value}));
      await flush();
      const {data} = await $http.post("/manual-results/apply", {...identity(),items,confirmed:true,alerts_reviewed:alerts.value.length > 0});
      if (data.applied !== items.length || data.invoice_id !== record.value.id) throw Error("أعد فتح الفاتورة للتحقق من الحفظ.");
      finish();
    } catch (e) {
      error.value = e.response?.data?.message || e.message;
      confirmed.value = false;
      busy.value = false;
    }
  }
  provide("manualDevice", {enabled,options,pick,current,available:item=>open(item) && mapped.value.includes(id(item))});
  return {alerts,heldPanels,selected,current,start,show,save,busy,error,unmapped,review,confirmed,
    target:r => tests.value.find(t=>id(t)===Number(r.test_id))?.name};
}
