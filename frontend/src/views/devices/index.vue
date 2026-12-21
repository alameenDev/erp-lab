<script setup>
import Dh3xHistograms from '@/components/Dh3xHistograms.vue';
import { ref, reactive, watch, computed, onMounted, onUnmounted } from "vue";
import { storeToRefs } from "pinia";
import { useRoute, useRouter } from "vue-router";
import Dialog from "primevue/dialog";
import { useDevicesStore } from "@/store/modules/devices";
import { useAuthStore } from "@/store/modules/auth";
import { t, showAlertWithConfirm } from "@/utils/helper";
import { useToast } from "@/composables/useToast";
import Fa50Mappings from './components/fa50-mappings.vue';
import DeviceModal from "./components/device-modal.vue";

const toast = useToast();
const devicesStore = useDevicesStore();
const authStore = useAuthStore();
const { havePermission } = authStore;

const { devices, deviceResults, resultsPagination, resultsLoading, resultsError, totalCount, pendingCount, record, dialog, newTokenDialog, newToken } = storeToRefs(devicesStore);
const { GetDeviceOptions, GetDevices, GetDeviceResults, RemoveDevice, ApplyResult, RegenerateToken, startPolling, stopPolling } = devicesStore;

const isLoading = ref(true);
const route = useRoute();
const router = useRouter();
const activeTab = computed(() => route.query.tab === 'results' ? 'results' : 'devices');
const filters = reactive({ search: '', status: 'all', device_id: '' });
const allowedStatuses = ['all', 'pending,matched', 'pending', 'matched', 'applied', 'failed'];
const resultsParams = (page = 1) => ({
     page, per_page: 25,
     ...(filters.status !== 'all' ? { status: filters.status } : {}),
     ...(filters.search.trim() ? { search: filters.search.trim() } : {}),
     ...(filters.device_id ? { device_id: filters.device_id } : {}),
});
const refreshResults = () => GetDeviceResults();
const changePage = (page) => router.replace({ query: { ...route.query, page: String(page) } });
const searchResults = () => {
     const query = { tab: 'results', status: filters.status };
     if (filters.search.trim()) query.search = filters.search.trim();
     if (filters.device_id) query.device_id = filters.device_id;
     const target = router.resolve({ query });
     if (target.fullPath === route.fullPath) return GetDeviceResults(resultsParams());
     return router.replace({ query });
};
const selectTab = (tab, status = 'all') => router.replace({ query: tab === 'results' ? { tab, status } : {} });
watch(() => route.fullPath, () => {
     if (activeTab.value !== 'results') return;
     filters.search = typeof route.query.search === 'string' ? route.query.search.slice(0, 150) : '';
     filters.status = allowedStatuses.includes(route.query.status) ? route.query.status : 'all';
     filters.device_id = /^\d+$/.test(route.query.device_id || '') ? route.query.device_id : '';
     const page = Number(route.query.page);
     void GetDeviceResults(resultsParams(Number.isSafeInteger(page) && page > 0 ? page : 1));
}, { immediate: true });
const patientName = (result) => result.invoice?.patient?.user?.name || t(result.invoice ? 'device_patient_unavailable' : 'device_patient_unlinked');
const resultStatusLabel = (status) => t('device_result_' + status);
const exactDate = (date) => date ? new Date(date).toLocaleString(lang.value === 'ar' ? 'ar-IQ' : 'en-GB') : '—';
const detailResult = ref(null);
const mapping = ref(null);
const mappedDevice = device => ['genrui_fa50','bioline_bc230'].includes(device.bridge_settings?.adapter);
const isMappedAnalyzer = result => ['genrui_fa50','bioline_bc230'].includes(result.instrument_metadata?.adapter);
const openMappingLink = () => {
     const device = devices.value.find(d => d.id === Number(route.query.map_device));
     if (device && mappedDevice(device) && havePermission('devices edit')) mapping.value = {device};
};
const afterMapping = () => {
     if (activeTab.value === 'results') GetDeviceResults();
};
const lang = computed(() => localStorage.getItem("locale") || "ar");
const onlineCount = computed(() => devices.value.filter((d) => d.status === "online").length);

onMounted(async () => {
     startPolling(30000, () => activeTab.value === 'results');
     try {
          await GetDevices();
          openMappingLink();
     } catch (error) {
          toast.error(t('error'));
     } finally {
          isLoading.value = false;
     }
});

onUnmounted(() => {
     stopPolling();
     devicesStore.resultsRequestId++;
     devicesStore.resultsLoading = false;
});
const openDevice = async (device = null) => {
     try {
          await GetDeviceOptions();
          record.value = {
               id: device?.id || "",
               lab_id_fk: device?.lab_id_fk || (devicesStore.options.can_select_lab ? "" : devicesStore.options.labs[0]?.id || ""),
               lab: device?.lab || "",
               name: device?.name || "",
               device_type: device?.device_type || "hematology",
               serial_number: device?.serial_number || "",
               connection_type: device?.connection_type || "tcp",
               connection_config: {
                    com_port: "", baud_rate: 9600,
                    ...JSON.parse(JSON.stringify(device?.connection_config || {})),
                    bridge_adapter: device?.bridge_settings?.adapter || "dxh500",
                    cbc_interface_code: device?.bridge_settings?.cbc_interface_code || "12345678",
                    automatic_invoice_apply: device?.bridge_settings?.automatic_invoice_apply ?? true,
               },
          };
          dialog.value = true;
     } catch (error) {
          toast.error(error.response?.data?.message || "Unable to load laboratory device settings");
     }
};
const addDevice = () => openDevice();
const editDevice = (device) => openDevice(device);

const deleteDevice = (device) => {
     showAlertWithConfirm(t("AlertWithConfirm")).then((res) => {
          if (res.value) {
               record.value.id = device.id;
               RemoveDevice().then(() => toast.success(t("alertSuccess")));
          }
     });
};

const regenerateToken = (device) => {
     showAlertWithConfirm(t("AlertWithConfirm")).then((res) => {
          if (res.value) {
               RegenerateToken(device.id).then(() => toast.success(t("alertSuccess")));
          }
     });
};

const applyingResult = ref(null);
const applyResult = async (result, replaceExisting = false) => {
     if (applyingResult.value !== null) return;
     if (isMappedAnalyzer(result)) {
          const item = result.parsed_results[0];
          const confirmation = await showAlertWithConfirm('تأكيد نقل النتيجة إلى المسودة', (result.review_required ? 'الجهاز لم يحدد حالة نهائية. راجع القراءة والعينة قبل النقل. ' : '') + 'نقل ' + item.test_name + ' (' + item.value + ' ' + item.unit +
               ') إلى مسودة ' + result.mapped_test.name + ' #' + result.mapped_test.id + ' للباركود ' + result.specimen_barcode + '؟');
          if (!confirmation.isConfirmed) return;
     }
     if (replaceExisting) {
          const confirmation = await showAlertWithConfirm(`استبدال نتيجة CBC الحالية بنتائج هذا الإرسال للعينة ${result.specimen_barcode}؟ سيتم إلغاء اكتمال التحليل حتى تراجعه وتحفظه مجدداً.`);
          if (!confirmation.isConfirmed) return;
     }
     applyingResult.value = result.id;
     try {
          const data = await ApplyResult(result.id, replaceExisting, result.mapped_test?.id);
          toast.success(`${data.applied_count} / ${data.total_results} ${t("apply_results")}`);
     } catch (error) {
          toast.error(error.response?.data?.message || t("error"));
     } finally { applyingResult.value = null; }
};

const copyToken = () => {
     navigator.clipboard.writeText(newToken.value);
     toast.success(t("copied"));
};

const statusBadge = (status) => {
     const map = { online: "bg-green-100 text-green-700", offline: "bg-gray-100 text-gray-600", error: "bg-red-100 text-red-700" };
     return map[status] || map.offline;
};

const statusLabel = (status) => {
     const map = { online: t("online"), offline: t("offline"), error: t("error") };
     return map[status] || status;
};

const resultStatusBadge = (status) => {
     const map = { pending: "bg-yellow-100 text-yellow-700", matched: "bg-blue-100 text-blue-700", applied: "bg-green-100 text-green-700", failed: "bg-red-100 text-red-700" };
     return map[status] || map.pending;
};

const timeAgo = (dateStr) => {
     if (!dateStr) return "-";
     const diff = Date.now() - new Date(dateStr).getTime();
     const mins = Math.floor(diff / 60000);
     if (mins < 1) return t("just_now") || "just now";
     if (mins < 60) return `${mins} ${t("minutes") || "m"}`;
     const hours = Math.floor(mins / 60);
     if (hours < 24) return `${hours} ${t("hours") || "h"}`;
     return `${Math.floor(hours / 24)} ${t("days") || "d"}`;
};
</script>

<template>
     <div class="space-y-6">
          <!-- ==================== HEADER SECTION ==================== -->
          <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-slate-900 via-slate-800 to-slate-900 shadow-2xl">
               <div class="absolute inset-0">
                    <div class="absolute inset-0 bg-[url('data:image/svg+xml,%3Csvg width=\'60\' height=\'60\' viewBox=\'0 0 60 60\' xmlns=\'http://www.w3.org/2000/svg\'%3E%3Cg fill=\'none\' fill-rule=\'evenodd\'%3E%3Cg fill=\'%23ffffff\' fill-opacity=\'0.03\'%3E%3Cpath d=\'M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z\'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E')]"></div>
                    <div class="absolute -top-24 -end-24 w-96 h-96 bg-primary-500/20 rounded-full blur-3xl"></div>
                    <div class="absolute -bottom-12 -start-12 w-64 h-64 bg-primary-600/15 rounded-full blur-2xl"></div>
               </div>

               <div class="relative p-6 lg:p-8">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                         <div class="flex-1">
                              <div class="flex items-center gap-3 mb-3">
                                   <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-primary-400 to-primary-600 flex items-center justify-center shadow-xl shadow-primary-500/30">
                                        <svg class="w-7 h-7 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                             <path stroke-linecap="round" stroke-linejoin="round" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" />
                                        </svg>
                                   </div>
                                   <div>
                                        <span class="px-3 py-1 bg-primary-500/20 text-primary-300 text-xs font-semibold rounded-full">{{ totalCount }} {{ t("devices") }}</span>
                                   </div>
                              </div>
                              <h1 class="text-2xl lg:text-3xl font-bold text-white mb-2">{{ t("devices") }}</h1>
                              <p class="text-slate-400 text-sm lg:text-base">{{ t("device_management") }}</p>
                         </div>

                         <div class="flex gap-3 flex-wrap">
                              <div class="bg-white/10 backdrop-blur-md rounded-xl p-4 border border-white/10 min-w-[120px]">
                                   <div class="flex items-center gap-2 mb-2">
                                        <div class="w-8 h-8 rounded-lg bg-green-500/30 flex items-center justify-center">
                                             <div class="w-2.5 h-2.5 bg-green-400 rounded-full animate-pulse"></div>
                                        </div>
                                        <span class="text-xs text-slate-400">{{ t("online") }}</span>
                                   </div>
                                   <p class="text-2xl font-bold text-white">{{ onlineCount }}</p>
                              </div>
                              <div class="bg-white/10 backdrop-blur-md rounded-xl p-4 border border-white/10 min-w-[120px]">
                                   <div class="flex items-center gap-2 mb-2">
                                        <div class="w-8 h-8 rounded-lg bg-amber-500/30 flex items-center justify-center">
                                             <svg class="w-4 h-4 text-amber-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                             </svg>
                                        </div>
                                        <span class="text-xs text-slate-400">{{ t("pending_results") }}</span>
                                   </div>
                                   <p class="text-2xl font-bold text-white">{{ pendingCount }}</p>
                              </div>
                         </div>
                    </div>
               </div>
          </div>

          <!-- ==================== ACTION BAR ==================== -->
          <div class="flex flex-wrap items-center justify-between gap-3">
               <div class="flex flex-wrap gap-2">
                    <button @click="selectTab('devices')" :class="['px-4 py-2 text-sm font-medium rounded-xl transition-colors', activeTab === 'devices' ? 'bg-primary-600 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50']">
                         {{ t("devices") }} ({{ totalCount }})
                    </button>
                    <button @click="selectTab('results', 'pending,matched')" :class="['px-4 py-2 text-sm font-medium rounded-xl transition-colors', activeTab === 'results' && filters.status === 'pending,matched' ? 'bg-amber-600 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50']">
                         {{ t("pending_results") }} ({{ pendingCount }})
                    </button>
                    <button @click="selectTab('results')" :class="['px-4 py-2 text-sm font-medium rounded-xl transition-colors', activeTab === 'results' && filters.status !== 'pending,matched' ? 'bg-primary-600 text-white' : 'bg-white text-slate-600 border border-slate-200']">{{ t('all_device_results') }}</button>
               </div>
               <button v-if="havePermission('devices create')" @click="addDevice" class="flex items-center gap-2 px-4 py-2.5 bg-primary-600 text-white rounded-xl hover:bg-primary-700 transition-colors shadow-sm">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                         <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    {{ t("add") }}
               </button>
          </div>

          <!-- ==================== DEVICES TABLE ==================== -->
          <div v-if="activeTab === 'devices'" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
               <table class="w-full">
                    <thead>
                         <tr class="bg-slate-50/80 border-b border-slate-200/80">
                              <th class="px-5 py-4 text-start text-xs font-semibold text-slate-500 uppercase tracking-wider">#</th>
                              <th class="px-5 py-4 text-start text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ t("name") }}</th>
                              <th class="px-5 py-4 text-start text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ t("device_type") }}</th>
                              <th class="px-5 py-4 text-center text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ t("status") }}</th>
                              <th class="px-5 py-4 text-center text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ t("last_seen") }}</th>
                              <th class="px-5 py-4 text-center text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ t("pending_results") }}</th>
                              <th class="px-5 py-4 text-center text-xs font-semibold text-slate-500 uppercase tracking-wider">{{ t("actions") }}</th>
                         </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                         <tr v-for="device in devices" :key="device.id" class="hover:bg-slate-50/50 transition-colors">
                              <td class="px-5 py-4 text-sm text-slate-500">{{ device.index }}</td>
                              <td class="px-5 py-4">
                                   <p class="text-sm font-semibold text-slate-800">{{ device.name }}</p>
                                   <p class="text-xs text-slate-500 mt-0.5">{{ device.lab || '-' }}</p>
                                   <p class="text-xs text-slate-400 mt-0.5" dir="ltr">{{ device.bridge_settings?.adapter === 'bioline_bc230' ? 'Bioline BC 230 Plus · USB / COM · 115200' : device.bridge_settings?.adapter === 'genrui_fa50' ? 'Genrui FA50 · HL7 / MLLP · Inbox' : device.bridge_settings?.adapter === 'madina_dh3x' ? 'Dymind DH3x · HL7 / MLLP · OBR-3 · WBC / RBC / PLT' : device.bridge_settings?.adapter === 'horiba_es60' ? 'HORIBA ABX Micros ES60 · ASTM / TCP' : device.bridge_settings?.adapter === 'bm850' ? 'Boule BM850 · HL7 / MLLP · OBR-4' : device.bridge_settings?.adapter === 'np21h' ? 'Nipigon NP-21H · HL7 / MLLP' : 'Beckman Coulter DxH 500 · ASTM' }}</p>
                                   <button v-if="mappedDevice(device) && havePermission('devices edit')" @click="mapping = {device}" class="mt-2 px-3 py-1.5 bg-teal-50 text-teal-800 rounded-lg text-sm font-semibold">{{ lang === 'ar' ? 'ربط التحاليل' : 'Test mapping' }}</button>
                                   <p v-else-if="!mappedDevice(device)" class="text-xs text-slate-400 mt-0.5" dir="ltr">CBC: {{ device.bridge_settings?.cbc_interface_code || '12345678' }} · {{ device.bridge_settings?.automatic_invoice_apply === false ? 'Inbox only' : 'Invoice draft' }}</p>
                              </td>
                              <td class="px-5 py-4 text-sm text-slate-600 capitalize">{{ device.device_type || '-' }}</td>
                              <td class="px-5 py-4 text-center">
                                   <span :class="['px-2.5 py-1 text-xs font-medium rounded-full', statusBadge(device.status)]">{{ statusLabel(device.status) }}</span>
                              </td>
                              <td class="px-5 py-4 text-center text-xs text-slate-500">{{ timeAgo(device.last_seen_at) }}</td>
                              <td class="px-5 py-4 text-center">
                                   <span v-if="device.pending_results_count > 0" class="px-2.5 py-1 text-xs font-bold bg-amber-100 text-amber-700 rounded-full">{{ device.pending_results_count }}</span>
                                   <span v-else class="text-xs text-slate-400">0</span>
                              </td>
                              <td class="px-5 py-4">
                                   <div class="flex items-center justify-center gap-1">
                                        <button v-if="havePermission('devices edit')" @click="editDevice(device)" class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" :title="t('edit')">
                                             <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                  <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                             </svg>
                                        </button>
                                        <button v-if="havePermission('devices edit')" @click="regenerateToken(device)" class="p-2 text-amber-600 hover:bg-amber-50 rounded-lg transition-colors" :title="t('regenerate_token')">
                                             <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                  <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                             </svg>
                                        </button>
                                        <button v-if="havePermission('devices delete')" @click="deleteDevice(device)" class="p-2 text-red-600 hover:bg-red-50 rounded-lg transition-colors" :title="t('delete')">
                                             <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                  <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                             </svg>
                                        </button>
                                   </div>
                              </td>
                         </tr>
                         <tr v-if="!devices.length">
                              <td colspan="7" class="px-5 py-16 text-center">
                                   <svg class="w-16 h-16 mx-auto text-slate-200 mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" />
                                   </svg>
                                   <p class="text-slate-400 text-sm">{{ t("no_data") }}</p>
                              </td>
                         </tr>
                    </tbody>
               </table>
          </div>

          <!-- Received deliveries, including failed and already applied results. -->
          <section v-if="activeTab === 'results'" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 min-w-0" data-testid="device-results-inbox" :aria-busy="resultsLoading">
               <div class="p-4 border-b space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                         <h2 class="font-semibold text-slate-800">{{ filters.status === 'pending,matched' ? t('pending_results') : t('all_device_results') }} <span class="text-slate-500">({{ resultsPagination.total }})</span></h2>
                         <span class="text-xs text-slate-500">{{ t('device_results_auto_refresh') }}</span>
                    </div>
                    <form @submit.prevent="searchResults" class="flex flex-wrap items-end gap-3">
                         <label class="flex-1 min-w-[180px] text-sm text-slate-600">{{ t('device_results_search') }}
                              <input v-model="filters.search" maxlength="150" type="search" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2" :placeholder="t('device_results_search')" />
                         </label>
                         <label class="text-sm text-slate-600">{{ t('status') }}
                              <select v-model="filters.status" :aria-label="t('status')" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
                                   <option value="all">{{ t('all') }}</option><option value="pending,matched">{{ t('pending_results') }}</option>
                                   <option v-for="status in ['pending', 'matched', 'applied', 'failed']" :key="status" :value="status">{{ resultStatusLabel(status) }}</option>
                              </select>
                         </label>
                         <label class="text-sm text-slate-600">{{ t('devices') }}
                              <select v-model="filters.device_id" :aria-label="t('devices')" class="mt-1 block max-w-full rounded-lg border border-slate-300 px-3 py-2">
                                   <option value="">{{ t('all') }}</option><option v-for="device in devices" :key="device.id" :value="String(device.id)">{{ device.name }}</option>
                              </select>
                         </label>
                         <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-white">{{ t('search') }}</button>
                         <button type="button" @click="refreshResults" :disabled="resultsLoading" class="rounded-lg border px-4 py-2 disabled:opacity-50">{{ t('device_results_refresh') }}</button>
                    </form>
                    <p v-if="resultsError" role="alert" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">{{ t('device_results_refresh_error') }}</p>
                    <p v-if="resultsLoading" role="status" class="text-sm text-slate-500">{{ t('loading') }}</p>
               </div>
               <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-sm">
                         <thead><tr class="bg-slate-50 border-b text-slate-500">
                              <th class="p-4 text-start">{{ t('Pationt_name') }}</th><th class="p-4 text-start">{{ t('barcode') }}</th>
                              <th class="p-4 text-start">{{ t('devices') }}</th><th class="p-4">{{ t('tests') }}</th>
                              <th class="p-4">{{ t('status') }}</th><th class="p-4">{{ t('device_received_at') }}</th><th class="p-4">{{ t('actions') }}</th>
                         </tr></thead>
                         <tbody class="divide-y divide-slate-100">
                              <tr v-for="result in deviceResults" :key="result.id" :data-result-id="result.id" class="hover:bg-slate-50/50">
                                   <td class="p-4 min-w-[170px]"><p class="font-semibold text-slate-800 break-words">{{ patientName(result) }}</p><p v-if="result.invoice" class="mt-1 text-xs text-slate-500">{{ t('device_invoice') }} #{{ result.invoice.id }} <span v-if="result.invoice.deleted_at">· {{ t('device_archived') }}</span></p></td>
                                   <td class="p-4"><bdi class="font-mono font-semibold select-all text-slate-800">{{ result.specimen_barcode }}</bdi></td>
                                   <td class="p-4 text-slate-600">{{ result.device?.name || '—' }} <span v-if="result.device?.deleted_at" class="text-xs">({{ t('device_archived') }})</span></td>
                                   <td class="p-4 text-center">
                                        <template v-if="isMappedAnalyzer(result)">
                                             <bdi class="block font-semibold">{{ result.parsed_results[0].test_name }} · {{ result.parsed_results[0].value }} {{ result.parsed_results[0].unit }} {{ result.parsed_results[0].flags }}</bdi>
                                             <span class="block text-xs">{{ lang === 'ar' ? 'كود الربط' : 'Interface code' }}: <bdi class="select-all">{{ result.parsed_results[0].test_code }}</bdi></span>
                                             <span v-if="result.review_required || result.instrument_metadata?.review_required" class="block text-xs text-amber-800">{{ lang === 'ar' ? 'حالة الجهاز غير محددة — للمراجعة فقط' : 'Unspecified status — review required' }}</span>
                                             <bdi v-if="result.mapped_test" class="block text-xs text-teal-800">{{ result.mapped_test.name }} #{{ result.mapped_test.id }}</bdi>
                                             <span v-else class="text-xs text-amber-800">{{ lang === 'ar' ? 'بانتظار ربط التحليل' : 'Test mapping needed' }}</span>
                                        </template>
                                        <template v-else>{{ result.parsed_results?.length || 0 }}</template>
                                   </td>
                                   <td class="p-4 text-center"><span :class="['inline-block px-2.5 py-1 text-xs font-medium rounded-full', resultStatusBadge(result.status)]">{{ resultStatusLabel(result.status) }}</span><p v-if="result.error_message" class="mt-2 max-w-sm text-xs text-amber-800 break-words">{{ result.error_message }}</p></td>
                                   <td class="p-4 text-center text-xs text-slate-500"><time :datetime="result.created_at">{{ exactDate(result.created_at) }}</time><p>#{{ result.id }}</p></td>
                                   <td class="p-4 text-center"><div class="flex flex-wrap justify-center gap-2 min-w-[170px]">
                                        <button v-if="isMappedAnalyzer(result) && result.device && !result.device.deleted_at && havePermission('devices edit')" @click="mapping = { device: result.device, sourceKey: result.instrument_metadata.mapping_key }" class="px-3 py-1.5 text-xs text-teal-800 bg-teal-50 rounded-lg">{{ lang === 'ar' ? 'ربط التحاليل' : 'Test mapping' }}</button>
                                        <button v-if="havePermission('medical reports update') && (!isMappedAnalyzer(result) || (result.mapped_test && (result.review_required || !result.instrument_metadata.warnings?.length))) && (result.status === 'matched' || (result.delivery_id && result.status === 'pending')) && !result.device?.deleted_at" :disabled="applyingResult !== null" @click="applyResult(result)" class="px-3 py-1.5 text-xs font-medium text-white bg-green-600 rounded-lg disabled:opacity-50">{{ t('apply_results') }}</button>
                                        <button v-if="result.delivery_id && !result.instrument_metadata?.basket && !isMappedAnalyzer(result) && havePermission('medical reports update') && !result.device?.deleted_at" :disabled="applyingResult !== null" @click="applyResult(result, true)" class="rounded-lg border border-amber-400 px-3 py-1.5 text-xs font-semibold text-amber-800 disabled:opacity-50">استبدال نتيجة CBC بهذا الإرسال</button>
                                        <button @click="detailResult = result" class="px-3 py-1.5 text-xs text-blue-700 border rounded-lg">{{ t('device_result_details') }}</button>
                                   </div></td>
                              </tr>
                              <tr v-if="!deviceResults.length && !resultsLoading && !resultsError"><td colspan="7" class="p-12 text-center text-slate-400">{{ t('no_data') }}</td></tr>
                         </tbody>
                    </table>
               </div>
               <div class="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm">
                    <span>{{ t('device_results_page') }} {{ resultsPagination.current_page }} / {{ resultsPagination.last_page }} · {{ t('device_results_total') }} {{ resultsPagination.total }}</span>
                    <div class="flex gap-2"><button @click="changePage(resultsPagination.current_page - 1)" :disabled="resultsLoading || resultsPagination.current_page <= 1" class="rounded-lg border px-4 py-2 disabled:opacity-40">{{ t('previous') }}</button><button @click="changePage(resultsPagination.current_page + 1)" :disabled="resultsLoading || resultsPagination.current_page >= resultsPagination.last_page" class="rounded-lg border px-4 py-2 disabled:opacity-40">{{ t('next') }}</button></div>
               </div>
          </section>

          <Dialog :visible="!!detailResult" @update:visible="visible => { if (!visible) detailResult = null; }" modal :header="t('device_result_details')" :style="{ width: '64rem', maxWidth: 'calc(100vw - 2rem)' }" :dir="lang === 'ar' ? 'rtl' : 'ltr'">
               <div v-if="detailResult" class="space-y-3" data-testid="device-result-details">
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl bg-slate-50 p-4 text-sm">
                         <div><dt class="text-slate-500">{{ t('Pationt_name') }}</dt><dd class="font-semibold break-words">{{ patientName(detailResult) }}</dd></div>
                         <div><dt class="text-slate-500">{{ t('barcode') }}</dt><dd><bdi class="font-mono select-all">{{ detailResult.specimen_barcode }}</bdi></dd></div>
                         <div><dt class="text-slate-500">{{ t('devices') }}</dt><dd>{{ detailResult.device?.name || '—' }}</dd></div>
                         <div><dt class="text-slate-500">{{ t('status') }}</dt><dd>{{ resultStatusLabel(detailResult.status) }} · #{{ detailResult.id }}</dd></div>
                         <div><dt class="text-slate-500">{{ t('device_received_at') }}</dt><dd>{{ exactDate(detailResult.created_at) }}</dd></div>
                         <div><dt class="text-slate-500">{{ t('device_applied_at') }}</dt><dd>{{ exactDate(detailResult.applied_at) }}</dd></div>
                         <div v-if="detailResult.invoice"><dt class="text-slate-500">{{ t('device_invoice_barcode') }}</dt><dd><bdi class="font-mono">{{ detailResult.invoice.barcode }}</bdi> · #{{ detailResult.invoice.id }} <span v-if="detailResult.invoice.deleted_at">({{ t('device_archived') }})</span></dd></div>
                         <div v-if="detailResult.invoice?.patient?.age != null"><dt class="text-slate-500">{{ t('age') }}</dt><dd>{{ detailResult.invoice.patient.age }} {{ detailResult.invoice.patient.age_unit?.unit_name }}</dd></div>
                    </dl>
                         <p v-if="detailResult.error_message" class="bg-amber-50 p-3 rounded-lg mb-3">{{ detailResult.error_message }}</p>
                         <p v-if="detailResult.instrument_metadata?.adapter === 'bioline_bc230'" class="bg-teal-50 p-3 rounded-lg mb-3">
                              BC 230 Plus · PID: <bdi>{{ detailResult.instrument_metadata.orders[0].pid || '—' }}</bdi>
                              · {{ detailResult.instrument_metadata.orders[0].source === 'manual' ? 'باركود يدوي' : 'باركود الجهاز' }}
                              · {{ detailResult.instrument_metadata.orders[0].date }}
                              · {{ detailResult.instrument_metadata.orders[0].reason }}
                         </p>
                         <div v-if="detailResult.instrument_metadata?.basket" class="bg-teal-50 text-teal-900 p-3 rounded-lg mb-3">
                              <strong>{{ lang === 'ar' ? 'سلة النتائج · نُقلت إلى المسودة' : 'Result basket · Saved to draft' }}</strong>
                              <div dir="ltr" class="break-words">Sample: {{ detailResult.instrument_metadata.source_id || '—' }} · Invoice barcode: {{ detailResult.specimen_barcode }} · Operator #{{ detailResult.instrument_metadata.applied_by }}</div>
                              <div>{{ detailResult.instrument_metadata.assignment_reason }}</div>
                              <div class="text-xs font-mono break-all">{{ detailResult.instrument_metadata.submission }}</div>
                         </div>
                         <p v-else-if="detailResult.delivery_id && !isMappedAnalyzer(detailResult)" class="bg-blue-50 p-3 rounded-lg mb-3">تُنقل نتائج CBC إلى الفاتورة المطابقة للباركود عندما يكون كود ربط التحليل 12345678. النقل لا يعتمد التقرير. يمكنك اختيار استبدال نتيجة CBC بهذا الإرسال من القائمة؛ راجع القيم ووقت الاستلام قبل التأكيد. التقارير الموقعة أو المرسلة تحتاج إعادة فتحها وفق إجراءات المختبر أولاً. الفحوصات التي تبدأ بـ @ تبقى هنا لأنها بحثية فقط.</p>
                         <p class="mb-3">حالة المطابقة: {{ detailResult.invoice ? 'مرتبطة بالفاتورة #' + detailResult.invoice.id : 'لا توجد فاتورة مطابقة؛ راجع باركود العينة' }}</p>
                         <div v-for="(warning, index) in detailResult.instrument_metadata?.warnings || []" :key="'w'+index" class="bg-amber-50 text-amber-900 rounded-lg p-3 mb-2">{{ warning }}</div>
                         <div v-for="(comment, index) in detailResult.instrument_metadata?.comments || []" :key="'c'+index" class="border rounded-lg p-3 mb-2">{{ comment.code || 'العينة' }}: {{ comment.text }}</div>
                         <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-sm"><thead><tr><th class="p-2 text-start">الرمز</th><th>القيمة</th><th>الوحدة</th><th>المدى من الجهاز</th><th>العلامة</th><th>الحالة</th></tr></thead><tbody>
                              <tr v-for="(item,index) in detailResult.parsed_results || []" :key="index" class="border-t"><td class="p-2">{{ item.test_code }} <span v-if="item.test_name" class="block text-xs text-slate-500">{{ item.test_name }}</span> <span v-if="item.research_only || item.test_code?.startsWith('@')" class="text-amber-700">بحثي</span></td><td class="p-2 text-center" dir="ltr">{{ item.value }}</td><td class="p-2 text-center" dir="ltr">{{ item.unit }}</td><td class="p-2 text-center" dir="ltr">{{ item.reference_range }}</td><td class="p-2 text-center">{{ item.flags }}</td><td class="p-2 text-center">{{ item.result_status }}</td></tr>
                         </tbody></table></div>
                         <Dh3xHistograms v-if="detailResult.instrument_metadata?.adapter === 'madina_dh3x'" :images="detailResult.instrument_metadata.dh3x_histograms" />
                         <details class="mt-4"><summary class="cursor-pointer">معرّفات العينة كما وصلت</summary><pre class="text-xs whitespace-pre-wrap break-all p-3" dir="ltr">{{ JSON.stringify(detailResult.instrument_metadata?.orders || [], null, 2) }}</pre></details>
                         <details class="mt-4"><summary class="cursor-pointer">الرسالة الأصلية</summary><pre class="text-xs whitespace-pre-wrap break-all p-3" dir="ltr">{{ detailResult.raw_message }}</pre></details>
               </div>
          </Dialog>

          <!-- Device Modal -->
          <Fa50Mappings v-if="mapping" :key="mapping.device.id" v-bind="mapping" @close="mapping = null" @saved="afterMapping" />
          <DeviceModal />

          <!-- Token Display Modal -->
          <Teleport to="body">
               <Transition name="modal">
                    <div v-if="newTokenDialog" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                         <div class="fixed inset-0 bg-black/50" @click="newTokenDialog = false"></div>
                         <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-md p-6" :dir="lang === 'ar' ? 'rtl' : 'ltr'">
                              <div class="flex items-center gap-3 mb-4">
                                   <div class="w-10 h-10 rounded-full bg-amber-100 flex items-center justify-center">
                                        <svg class="w-5 h-5 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                             <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
                                        </svg>
                                   </div>
                                   <div>
                                        <h3 class="text-lg font-semibold text-slate-800">{{ t("api_token") || "API Token" }}</h3>
                                        <p class="text-xs text-amber-600">{{ t("token_warning") }}</p>
                                   </div>
                              </div>
                              <div class="bg-slate-50 rounded-lg p-3 mb-4 flex items-center gap-2">
                                   <code class="text-xs font-mono text-slate-700 flex-1 break-all select-all">{{ newToken }}</code>
                                   <button @click="copyToken" class="p-2 text-primary-600 hover:bg-primary-50 rounded-lg shrink-0" :title="t('copy')">
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                             <path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                        </svg>
                                   </button>
                              </div>
                              <button @click="newTokenDialog = false" class="w-full px-4 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 transition-colors text-sm font-medium">
                                   {{ t("close") }}
                              </button>
                         </div>
                    </div>
               </Transition>
          </Teleport>
     </div>
</template>
