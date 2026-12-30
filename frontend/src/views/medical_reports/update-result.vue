<template>
  <div class="min-h-screen bg-slate-50/80" :style="lang === 'en' ? 'direction:ltr' : 'direction: rtl'">

    <!-- Focused result-entry header -->
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 shadow-sm backdrop-blur">
      <div class="mx-auto flex max-w-[1500px] flex-wrap items-center justify-between gap-3 px-4 py-3 lg:px-8">
        <div class="flex min-w-0 items-center gap-3">
          <button type="button" @click="goBack" :aria-label="t('back') || 'رجوع'" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50">
            <svg class="h-5 w-5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
          </button>
          <div class="min-w-0">
            <p class="text-[11px] font-semibold tracking-wide text-primary-700">{{ t('medical_reports') }} / {{ updateResultRecord?.barcode || route.params.id }}</p>
            <h1 class="truncate text-lg font-bold text-slate-900">{{ t('update_result') }} <span v-if="updateResultRecord?.patient?.name" class="font-medium text-slate-500">· {{ updateResultRecord.patient.name }}</span></h1>
            <ReportActionStatus v-if="!isLoading" :record="updateResultRecord" class="mt-1" />
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <ResultTrends :endpoint="`/invoices/${route.params.id}/result-trends`" :disabled="isLoading" staff />
          <span v-if="autoSaveReady" class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-2 text-xs" :class="autoSaveState === 'error' ? 'bg-red-50 text-red-700' : autoSaveState === 'saving' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700'">
            <span class="h-2 w-2 rounded-full" :class="autoSaveState === 'saving' ? 'animate-pulse bg-amber-500' : autoSaveState === 'error' ? 'bg-red-500' : 'bg-emerald-500'"></span>
            {{ autoSaveState === 'saving' ? 'جاري الحفظ' : autoSaveState === 'error' ? 'تعذر الحفظ' : 'حفظ تلقائي' }}
          </span>
          <button type="button" @click="openReportActions" :disabled="isLoading || reportActionBusy" class="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2 2v4h10z" /></svg>
            <span>إخراج التقرير</span>
          </button>
          <button type="button" @click="update" :disabled="isLoading" class="inline-flex h-10 items-center gap-2 rounded-xl bg-primary-600 px-4 text-sm font-bold text-white shadow-sm hover:bg-primary-700 disabled:opacity-50">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
            {{ t('save') }}
          </button>
        </div>
      </div>
      <div v-for="panel in heldPanels" :key="'review-'+panel.id" dir="rtl" role="status"
           class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 print:hidden">
        <strong>CBC · للمراجعة فقط · لم تُربط بالفاتورة</strong>
        <div><bdi>{{ panel.device }} · #{{ panel.id }} · {{ panel.received_at }} · Sample: {{ panel.sample }}</bdi></div>
        <div v-if="panel.flags"><bdi>{{ panel.flags }}</bdi></div>
        <div>{{ panel.hold }}</div>
      </div>
      <div v-if="deviceDraft.length || deviceUnmapped || deviceError" dir="rtl" class="flex flex-wrap items-center justify-center gap-3 bg-teal-50 p-2 text-sm print:hidden">
        <span v-if="deviceUnmapped">تحليل جديد يحتاج ربطاً من إعدادات المختبر ← ربط تحاليل الأجهزة</span>
        <span v-if="deviceError" role="alert" class="text-red-700">{{ deviceError }}</span>
        <button v-if="deviceDraft.length" type="button" @click="manual.show" class="rounded-lg bg-teal-800 px-4 py-2 text-white">مراجعة وحفظ نتائج الأجهزة ({{ deviceDraft.length }})</button>
      </div>
    </header>
    <Teleport to="body">
      <div v-if="deviceReview" class="fixed inset-0 z-[9999] flex items-center justify-center bg-slate-900/60 p-4" dir="rtl">
        <section role="dialog" aria-modal="true" aria-label="مراجعة نتائج الأجهزة" class="w-full max-w-2xl max-h-[90vh] overflow-auto rounded-2xl bg-white p-6 shadow-xl">
          <h2 class="text-lg font-bold">{{ updateResultRecord.patient?.name }} · {{ updateResultRecord.barcode }}</h2>
          <p class="mb-3 text-sm">طابق هوية المريض مع ملصق العينة. ترتيب الوصول لا يثبت الهوية.</p>
          <div v-for="r in deviceDraft" :key="r.id" class="my-2 rounded-xl border p-3 text-sm">
            <b>{{ manual.target(r) }}</b> · <bdi>{{ r.name }}: {{ r.value }} {{ r.unit }}</bdi>
            <p dir="ltr">#{{r.id}} · {{ r.device }} · Sample ID: {{ r.sample || '—' }} · No: {{ r.sample_number || '—' }}</p>
            <p dir="ltr">Received: {{r.received_at}} · Measured: {{r.measured}}</p>
            <p class="text-amber-800">{{r.flags}}</p>
            <div v-if="r.panel" dir="ltr" class="grid grid-cols-2 gap-1 mt-2">
              <span v-for="c in r.panel" :key="c.test_name">{{c.test_name}}: {{c.value}} {{c.unit}} {{c.flags}}</span>
            </div>
          </div>
          <p v-if="deviceError" role="alert" class="text-red-700">{{ deviceError }}</p>
          <div v-if="deviceAlerts.length" role="status" class="my-3 rounded-lg border border-amber-400 bg-amber-50 p-3 text-sm text-amber-950">
            <strong>تنبيه من الجهاز عن دقة النتيجة:</strong> <bdi>{{ deviceAlerts.join(' • ') }}</bdi>
            <div>افحص العينة (تخثر أو تكتل) وتأكد من القيمة قبل الحفظ. التنبيه للموظف فقط ولا يظهر بتقرير المريض.</div>
          </div>
          <label class="block my-4"><input type="checkbox" v-model="deviceChecked" :disabled="deviceBusy"/> تحققت من هوية المريض وكل عينة وراجعت القيم والتنبيهات<template v-if="deviceAlerts.length">، وفحصت العينة</template></label>
          <button type="button" @click="manual.save" :disabled="!deviceChecked || deviceBusy" class="rounded-lg bg-teal-800 px-4 py-2 text-white disabled:opacity-40">حفظ النتائج كمسودة</button>
          <button type="button" :disabled="deviceBusy" @click="deviceReview=false" class="p-2">رجوع للاختيار</button>
        </section>
      </div>
    </Teleport>

    <!-- Loading State -->
    <div
      v-if="isLoading"
      class="flex items-center justify-center min-h-[60vh]"
    >
      <div class="text-center">
        <svg
          class="animate-spin h-10 w-10 text-primary-600 mx-auto mb-4"
          xmlns="http://www.w3.org/2000/svg"
          fill="none"
          viewBox="0 0 24 24"
        >
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <p class="text-slate-500 text-sm">{{ t("loading") }}...</p>
      </div>
    </div>

    <!-- Main Content -->
    <template v-else>
      <div class="mx-auto max-w-[1500px] space-y-5 px-4 py-5 pb-24 lg:px-8">

        <!-- ==================== PATIENT SEARCH + ADD ==================== -->
        <details class="rounded-2xl border border-slate-200 bg-white shadow-sm">
          <summary class="flex cursor-pointer list-none items-center justify-between px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            <span>إدارة المريض والفاتورة <small class="ms-2 font-normal text-slate-500">بحث، إضافة مريض، أو إنشاء فاتورة</small></span>
            <span class="text-slate-400">⌄</span>
          </summary>
          <div class="flex flex-col gap-2 border-t border-slate-100 p-4 sm:flex-row">
          <div class="relative flex-1" @click.stop>
            <div class="absolute inset-y-0 start-0 flex items-center ps-3 pointer-events-none">
              <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 100-15 7.5 7.5 0 000 15z" />
              </svg>
            </div>
            <input
              type="text"
              v-model="patientSearch"
              @input="onPatientSearchInput"
              @focus="onPatientSearchFocus"
              @blur="setTimeout(() => (patientSearchOpen = false), 200)"
              :placeholder="t('search_pationt') || t('search')"
              class="w-full ps-9 pe-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none transition-all"
            />
            <div
              v-if="patientSearchOpen && (patientSearchResults.length || patientSearchLoading)"
              class="absolute z-30 top-full mt-1 start-0 end-0 bg-white border border-slate-200 rounded-lg shadow-lg max-h-80 overflow-y-auto"
            >
              <div v-if="patientSearchLoading" class="px-4 py-3 text-xs text-slate-400">{{ t("loading") || "..." }}</div>
              <button
                v-for="p in patientSearchResults"
                :key="p.id"
                type="button"
                @click="selectPatientFromSearch(p)"
                class="w-full text-start px-4 py-2.5 hover:bg-primary-50 transition-colors border-b border-slate-50 last:border-b-0 flex items-center justify-between gap-3"
              >
                <div class="min-w-0">
                  <p class="text-sm font-semibold text-slate-800 truncate">{{ p.name }}</p>
                  <p class="text-xs text-slate-500 truncate" dir="rtl">
                    <span v-if="p.code">#{{ p.code }}</span>
                    <span v-if="p.phone" class="ms-2">{{ p.phone }}</span>
                  </p>
                </div>
                <svg class="w-4 h-4 text-slate-300 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                </svg>
              </button>
              <div v-if="!patientSearchLoading && !patientSearchResults.length" class="px-4 py-3 text-xs text-slate-400">{{ t("no_records_found") || "—" }}</div>
            </div>
          </div>
          <button
            type="button"
            @click="openAddPatient"
            class="px-4 py-2.5 rounded-lg text-sm font-semibold text-white bg-gradient-to-br from-emerald-600 to-emerald-700 hover:from-emerald-700 hover:to-emerald-800 shadow-sm shadow-emerald-500/20 inline-flex items-center justify-center gap-2 transition-all focus:outline-none focus:ring-4 focus:ring-emerald-300/40"
          >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
            </svg>
            <span>{{ t("add_patient") }}</span>
          </button>
          <button
            type="button"
            v-if="updateResultRecord?.patient?.id"
            @click="addInvoiceForPatient"
            :title="t('add_invoice_for_patient') || 'فاتورة جديدة لنفس المريض'"
            class="px-4 py-2.5 rounded-lg text-sm font-semibold text-white bg-gradient-to-br from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 shadow-sm shadow-primary-500/20 inline-flex items-center justify-center gap-2 transition-all focus:outline-none focus:ring-4 focus:ring-primary-300/40"
          >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
            <span>{{ t("add_invoice_for_patient") || "فاتورة جديدة" }}</span>
          </button>
          </div>
        </details>

        <nav v-if="orderedResultItems.length" aria-label="الفحوصات حسب ترتيب الفاتورة" class="bg-white border border-slate-200 rounded-xl p-4 mb-4" data-result-selection-order>
          <h2 class="font-semibold text-slate-800 mb-2">الفحوصات حسب ترتيب الفاتورة</h2>
          <ol class="flex flex-wrap gap-2">
            <li v-for="(entry, index) in orderedResultItems" :key="entry.field + ':' + entry.index">
              <button type="button" @click="openOrderedResult(entry)" class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm hover:bg-primary-50">
                <span class="font-bold text-primary-700">{{ index + 1 }}.</span> {{ entry.item.group_name || entry.item.name }}
              </button>
            </li>
          </ol>
        </nav>
        <!-- ==================== PATIENT INFO (full width) ==================== -->
        <div class="grid grid-cols-1 gap-4">

          <!-- Patient Info Banner — full width -->
          <div class="bg-white rounded-xl border border-slate-200 shadow-sm">
            <div class="p-5">
              <div class="flex items-start gap-4">
                <!-- Avatar -->
                <div class="w-14 h-14 rounded-full bg-gradient-to-br from-primary-500 to-primary-700 flex items-center justify-center text-white font-bold text-xl shrink-0 shadow-md" aria-hidden="true">
                  {{ updateResultRecord?.patient?.name?.charAt(0)?.toUpperCase() || '?' }}
                </div>
                <!-- Info Grid + status badge -->
                <div class="flex-1 min-w-0">
                  <div class="flex items-center justify-between gap-3 mb-3">
                    <div class="min-w-0">
                      <h2 class="text-base font-bold text-slate-900 truncate">{{ updateResultRecord?.patient?.name || '---' }}</h2>
                      <p v-if="updateResultRecord?.patient?.code || updateResultRecord?.patient?.title" class="text-xs text-slate-500">
                        <span v-if="updateResultRecord?.patient?.code">{{ updateResultRecord.patient.code }}</span>
                        <span v-if="updateResultRecord?.patient?.code && updateResultRecord?.patient?.title" class="mx-1 text-slate-300">•</span>
                        <span v-if="updateResultRecord?.patient?.title">{{ updateResultRecord.patient.title }}</span>
                      </p>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2 shrink-0">
                      <!-- Status pill -->
                      <span
                        v-if="updateResultRecord?.is_done !== undefined"
                        :class="[
                          'inline-flex items-center gap-2 px-3 py-1.5 text-xs font-semibold rounded-full whitespace-nowrap ring-1 ring-inset',
                          updateResultRecord.is_done
                            ? 'bg-green-50 text-green-700 ring-green-200'
                            : 'bg-amber-50 text-amber-700 ring-amber-200'
                        ]"
                      >
                        <span class="relative flex h-2 w-2 shrink-0">
                          <span :class="['absolute inline-flex h-full w-full rounded-full opacity-60 animate-ping', updateResultRecord.is_done ? 'bg-green-400' : 'bg-amber-400']"></span>
                          <span :class="['relative inline-flex rounded-full h-2 w-2', updateResultRecord.is_done ? 'bg-green-500' : 'bg-amber-500']"></span>
                        </span>
                        {{ updateResultRecord.is_done ? t("done") : t("pendening") }}
                      </span>

                      <!-- Edit -->
                      <button
                        v-if="updateResultRecord?.patient?.id"
                        type="button"
                        @click="openPatientEdit"
                        :aria-label="t('edit_patient_info') || 'تعديل معلومات المريض'"
                        :title="t('edit_patient_info') || 'تعديل معلومات المريض'"
                        class="inline-flex items-center gap-2 px-3 h-9 rounded-lg text-xs font-semibold text-white bg-gradient-to-br from-amber-500 to-orange-600 hover:from-amber-600 hover:to-orange-700 shadow-sm shadow-amber-500/20 transition-colors cursor-pointer focus:outline-none focus:ring-4 focus:ring-amber-300/40 shrink-0 whitespace-nowrap"
                      >
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                        <span>{{ t("edit_patient_info") || "تعديل معلومات المريض" }}</span>
                      </button>

                      <!-- Medical history CTA -->
                      <button
                        v-if="updateResultRecord?.patient?.id"
                        type="button"
                        @click="openPatientMedicalHistory"
                        class="group inline-flex items-center gap-2 px-3.5 h-9 rounded-lg text-xs font-semibold text-white bg-gradient-to-br from-primary-600 to-primary-700 hover:from-primary-700 hover:to-primary-800 shadow-sm shadow-primary-500/20 transition-colors cursor-pointer focus:outline-none focus:ring-4 focus:ring-primary-300/40 whitespace-nowrap shrink-0"
                      >
                        <svg class="w-4 h-4 opacity-90 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>{{ t("view_medical_history") || "عرض التاريخ الطبي" }}</span>
                      </button>
                      <!-- Patient lab history (tests + cultures results across visits) -->
                      <button
                        v-if="updateResultRecord?.patient?.id"
                        type="button"
                        @click="openPatientHistory"
                        class="inline-flex items-center gap-2 px-3.5 h-9 rounded-lg text-xs font-semibold text-white bg-gradient-to-br from-indigo-500 to-violet-600 hover:from-indigo-600 hover:to-violet-700 shadow-sm shadow-indigo-500/20 transition-colors cursor-pointer focus:outline-none focus:ring-4 focus:ring-indigo-300/40 whitespace-nowrap shrink-0"
                      >
                        <svg class="w-4 h-4 opacity-90 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                        </svg>
                        <span>{{ t("pationtHistory") || "سجل المريض" }}</span>
                      </button>
                    </div>
                  </div>
                  <div class="grid grid-cols-2 sm:grid-cols-3 gap-x-4 gap-y-2.5">
                    <div v-if="updateResultRecord?.patient?.age || updateResultRecord?.patient?.gender">
                      <p class="text-xs text-slate-400 font-medium mb-0.5">{{ t("age") }} / {{ t("gender") }}</p>
                      <p class="text-sm font-semibold text-slate-800 truncate">
                        <template v-if="updateResultRecord?.patient?.age">{{ updateResultRecord.patient.age }}{{ updateResultRecord.patient.age_unit }}</template>
                        <template v-if="updateResultRecord?.patient?.age && updateResultRecord?.patient?.gender"> / </template>
                        <template v-if="updateResultRecord?.patient?.gender">{{ updateResultRecord.patient.gender }}</template>
                      </p>
                    </div>
                    <div v-if="updateResultRecord?.patient?.phone">
                      <p class="text-xs text-slate-400 font-medium mb-0.5">{{ t("phone") }}</p>
                      <p class="text-sm font-semibold text-slate-800 truncate" dir="rtl">{{ updateResultRecord.patient.phone }}</p>
                    </div>
                    <div v-if="updateResultRecord?.patient?.email">
                      <p class="text-xs text-slate-400 font-medium mb-0.5">{{ t("email") }}</p>
                      <p class="text-sm font-semibold text-slate-800 truncate" dir="rtl">{{ updateResultRecord.patient.email }}</p>
                    </div>
                    <div v-if="updateResultRecord?.patient?.dob">
                      <p class="text-xs text-slate-400 font-medium mb-0.5">{{ t("dob") }}</p>
                      <p class="text-sm font-semibold text-slate-800 truncate">{{ updateResultRecord.patient.dob }}</p>
                    </div>
                    <div v-if="updateResultRecord?.patient?.national_id_no">
                      <p class="text-xs text-slate-400 font-medium mb-0.5">{{ t("national_id_no") }}</p>
                      <p class="text-sm font-semibold text-slate-800 truncate font-mono">{{ updateResultRecord.patient.national_id_no }}</p>
                    </div>
                    <div v-if="updateResultRecord?.patient?.address">
                      <p class="text-xs text-slate-400 font-medium mb-0.5">{{ t("address") }}</p>
                      <p class="text-sm font-semibold text-slate-800 truncate">{{ updateResultRecord.patient.address }}</p>
                    </div>
                    <div v-if="updateResultRecord?.barcode">
                      <p class="text-xs text-slate-400 font-medium mb-0.5">{{ t("barcode") }}</p>
                      <p class="text-sm font-semibold text-slate-800 font-mono truncate">{{ updateResultRecord.barcode }}</p>
                    </div>
                    <div v-if="updateResultRecord?.registration_date">
                      <p class="text-xs text-slate-400 font-medium mb-0.5">{{ t("registration_date") }}</p>
                      <p class="text-sm font-semibold text-slate-800 truncate">{{ dateFormat(updateResultRecord.registration_date) }}</p>
                    </div>
                    <div v-if="updateResultRecord?.referral?.name">
                      <p class="text-xs text-slate-400 font-medium mb-0.5">{{ t("doctor") }}</p>
                      <p class="text-sm font-semibold text-slate-800 truncate">{{ updateResultRecord.referral.name }}</p>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

        </div>
        <!-- End: Patient row -->

        <section class="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm" aria-label="تقدم إدخال النتائج">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h2 class="text-sm font-bold text-slate-900">تقدم النتائج</h2><p class="mt-1 text-xs text-slate-500">اختر القسم، أدخل النتائج، وراجع آخر نتيجة للمريض قبل اعتماد الفحص.</p></div>
            <span class="rounded-full bg-primary-50 px-3 py-1.5 text-sm font-bold text-primary-700">{{ completedCount }} من {{ resultItems.length }} مكتمل</span>
          </div>
          <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-primary-600 transition-all" :style="{ width: completionPercent + '%' }"></div></div>
        </section>

        <!-- ==================== SECTION NAV + CONTENT (3/9 split) ==================== -->
        <div class="space-y-4">

          <!-- Section Navigation Tabs — col-2 sidebar -->
          <nav aria-label="أقسام النتائج" class="rounded-2xl border border-slate-200 bg-white p-2 shadow-sm">
            <div class="flex gap-2 overflow-x-auto pb-1">
            <button
              v-if="allTabTests.length > 0 || updateResultRecord.tests?.length > 0"
              type="button"
              @click="activeSection = 'tests'"
              :class="[
                'flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-all ',
                activeSection === 'tests'
                  ? 'bg-primary-50 text-primary-700 shadow-sm'
                  : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
              ]"
            >
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
              </svg>
              {{ t("tests") }}
              <span class="px-1.5 py-0.5 text-xs rounded-md bg-primary-100 text-primary-600">{{ allTabTests.length }}</span>
            </button>
            <button
              v-if="updateResultRecord.packages?.length > 0"
              type="button"
              @click="activeSection = 'packages'"
              :class="[
                'flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-all ',
                activeSection === 'packages'
                  ? 'bg-purple-50 text-purple-700 shadow-sm'
                  : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
              ]"
            >
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
              </svg>
              {{ t("packages") }}
              <span class="px-1.5 py-0.5 text-xs rounded-md bg-purple-100 text-purple-600">{{ updateResultRecord.packages?.length || 0 }}</span>
            </button>
            <button
              v-if="updateResultRecord.test_groups?.length > 0"
              type="button"
              @click="activeSection = 'test_groups'"
              :class="[
                'flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-all ',
                activeSection === 'test_groups'
                  ? 'bg-amber-50 text-amber-700 shadow-sm'
                  : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
              ]"
            >
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
              </svg>
              {{ t("test-groups") }}
              <span class="px-1.5 py-0.5 text-xs rounded-md bg-amber-100 text-amber-600">{{ updateResultRecord.test_groups?.length || 0 }}</span>
            </button>
            <button
              v-if="updateResultRecord.cultures?.length > 0"
              type="button"
              @click="activeSection = 'cultures'"
              :class="[
                'flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-all ',
                activeSection === 'cultures'
                  ? 'bg-rose-50 text-rose-700 shadow-sm'
                  : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
              ]"
            >
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
              </svg>
              {{ t("cultures") }}
              <span class="px-1.5 py-0.5 text-xs rounded-md bg-rose-100 text-rose-600">{{ updateResultRecord.cultures?.length || 0 }}</span>
            </button>
            <button
              type="button"
              @click="activeSection = 'extras'"
              :class="[
                'flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-all ',
                activeSection === 'extras'
                  ? 'bg-slate-100 text-slate-700 shadow-sm'
                  : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
              ]"
            >
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
              </svg>
              {{ t("attachments") }} & {{ t("comments") || "تعليقات" }} <span class="text-xs">({{ existingAttachments.length + attachments.filter(a => a.file).length }})</span>
            </button>
            </div>
          </nav>

        <!-- ==================== TEST TABS (full width col-12, only when activeSection === 'tests') ==================== -->
        <div v-if="activeSection === 'tests' && (allTabTests.length > 0 || updateResultRecord.tests?.length > 0)" class="bg-white rounded-xl border border-slate-200 shadow-sm px-3 py-2">
          <div class="flex gap-2 overflow-x-auto pb-1">
            <button
              v-if="allTabTests.length"
              type="button"
              @click="activeTestTab = 'all'"
              :class="[
                'px-4 py-2 rounded-lg text-sm font-semibold transition-all flex items-center gap-2',
                activeTestTab === 'all'
                  ? 'bg-primary-100 text-primary-800 shadow-sm ring-1 ring-primary-200'
                  : 'text-slate-600 hover:text-slate-700 hover:bg-slate-50'
              ]"
            >
              <span>{{ t("all") || "All" }} ({{ allTabTests.length }})</span>
              <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
            </button>
            <button
              type="button"
              v-for="(item, index) in updateResultRecord.tests"
              :key="'tt-' + index"
              @click="activeTestTab = index"
              :class="[
                'px-4 py-2 rounded-lg text-sm font-medium transition-all flex items-center gap-2',
                activeTestTab === index
                  ? 'bg-primary-50 text-primary-700 shadow-sm'
                  : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
              ]"
            >
              <span>{{ item.name }}<span v-if="item.shortcut" class="text-[10px] text-slate-400 font-mono ms-1">({{ item.shortcut }})</span></span>
              <span v-if="item.is_done" class="w-2 h-2 bg-green-500 rounded-full shrink-0"></span>
            </button>
          </div>
          <button
            type="button"
            data-add-report-tests
            @click="openInvoiceEdit"
            :disabled="invoiceEditOpening"
            class="mt-2 px-3 py-2 rounded-lg text-sm font-semibold bg-primary-50 text-primary-700 hover:bg-primary-100 border border-primary-200 inline-flex items-center justify-center gap-2 transition-all focus:outline-none focus:ring-4 focus:ring-primary-300/40"
            :title="t('add_test')"
          >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
            </svg>
            <span>{{ t("add_test") }}</span>
          </button>
        </div>

        <!-- ==================== TEST GROUPS TABS (full width col-12, only when activeSection === 'test_groups') ==================== -->
        <div v-if="activeSection === 'test_groups' && updateResultRecord.test_groups?.length > 0" class="bg-white rounded-xl border border-slate-200 shadow-sm px-3 py-2">
          <div class="flex gap-2 overflow-x-auto pb-1">
            <button
              type="button"
              v-for="(item, index) in updateResultRecord.test_groups"
              :key="'tgt-' + index"
              @click="activeTestGroupTab = index"
              :class="[
                'px-4 py-2 rounded-lg text-sm font-medium transition-all',
                activeTestGroupTab === index
                  ? 'bg-amber-50 text-amber-700 shadow-sm'
                  : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
              ]"
            >
              {{ item.group_name }}
            </button>
          </div>
        </div>

          <!-- Results workspace -->
          <div class="space-y-4">

        <!-- ==================== TESTS SECTION (tabs moved out to full width above) ==================== -->
        <div v-if="activeSection === 'tests' && (allTabTests.length > 0 || updateResultRecord.tests?.length > 0)" class="space-y-4">
          <!-- Quick entry: one consistent column for every piece of result data -->
          <div v-if="activeTestTab === 'all'" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-4 sm:px-6">
              <div>
                <h3 class="font-bold text-slate-900">إدخال نتائج التحاليل</h3>
                <p class="mt-0.5 text-xs text-slate-500">كل تحليل بسطر واحد. اسحب الجدول أفقياً بالشاشات الصغيرة، واضغط Enter للانتقال للتحليل التالي.</p>
              </div>
              <input v-model="testSearch" type="search" placeholder="ابحث عن تحليل..." aria-label="بحث في التحاليل" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm outline-none focus:border-primary-500 sm:w-64" />
            </div>
            <div class="overflow-x-auto">
              <table class="w-full min-w-[1080px] table-fixed text-start text-sm">
                <colgroup><col v-for="(width, i) in quickColumnWidths" :key="i" :style="{ width: width + '%' }" /></colgroup>
                <thead class="bg-slate-50 text-xs font-semibold text-slate-600">
                  <tr>
                    <th scope="col" class="px-4 py-3 text-start">اسم التحليل</th>
                    <th scope="col" class="px-4 py-3 text-start">النتيجة</th>
                    <th scope="col" class="px-4 py-3 text-start">النتيجة السابقة</th>
                    <th v-if="quickFields.show_reference_range" data-result-field="reference" scope="col" class="px-4 py-3 text-start">الطبيعي (Normal)</th>
                    <th v-if="quickFields.show_unit" data-result-field="unit" scope="col" class="px-4 py-3 text-start">الوحدة (Unit)</th>
                    <th scope="col" class="px-4 py-3 text-start">حفظ وتعديل</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                  <template v-for="{ item, index } in filteredAllTabTests" :key="'all-' + index"><tr class="align-middle transition-colors hover:bg-primary-50/30" :class="item.is_done ? 'bg-emerald-50/30' : ''">
                    <th scope="row" class="px-4 py-4 text-start">
                      <div class="flex items-center gap-2"><span class="h-2 w-2 shrink-0 rounded-full" :class="item.is_done ? 'bg-emerald-500' : 'bg-slate-300'"></span><span class="break-words font-semibold text-slate-900">{{ item.name }}</span></div>
                      <span v-if="item.shortcut" class="ms-4 text-xs text-slate-500">{{ item.shortcut }}</span>
                      <span v-if="quickTestSource(item)" class="ms-4 block text-[11px] text-primary-600">{{ quickTestSource(item).label }}</span>
                    </th>
                    <td class="px-4 py-3">
                      <DeviceSelect :item="item" />
                    <input v-if="manual.current(item)" readonly :value="manual.current(item).panel ? 'CBC · 21' : manual.current(item).value" class="h-10 rounded-lg border border-teal-300 bg-white px-3 font-semibold text-teal-900" />
                    <input v-else-if="[1, 2, 3].includes(Number(item.result_type_id_fk)) || !item.result_type_id_fk" type="text" :inputmode="[1, 2].includes(Number(item.result_type_id_fk)) ? 'decimal' : 'text'" v-model="item.result" @input="quickResultChanged(item)" @change="quickResultChanged(item)" @keydown.enter.prevent="confirmAndNext(item, index)" :data-test-row="index" :aria-label="`نتيجة ${item.name}`" class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-900 outline-none focus:border-primary-500 focus:ring-2 focus:ring-primary-100" />
                      <select v-else-if="Number(item.result_type_id_fk) === 4" v-model="item.result" @change="quickResultChanged(item)" @keydown.enter.prevent="confirmAndNext(item, index)" :data-test-row="index" :aria-label="`نتيجة ${item.name}`" class="h-10 w-full rounded-lg border border-slate-300 bg-white px-2 text-sm outline-none focus:border-primary-500"><option value="">{{ t('select') }}</option><option v-for="opt in (item.selction_type_options || item.selection_type_options || [])" :key="opt" :value="opt">{{ opt }}</option></select>
                      <select v-if="Number(item.result_type_id_fk) !== 3" v-model="item.result_status_id_fk" :aria-label="`حالة ${item.name}`" class="mt-1 w-full border-0 bg-transparent px-1 text-xs text-slate-500 outline-none focus:text-primary-700"><option value="">تحديد الحالة</option><option v-for="status in resultStatus" :key="status.value" :value="status.value">{{ status.label }}</option></select>
                    </td>
                    <td class="px-4 py-3"><PreviousResult v-bind="previousLabel('test', item)" class="!min-w-0 !max-w-none" /></td>
                    <td v-if="quickFields.show_reference_range" data-result-field="reference" class="px-4 py-3 text-xs leading-5 text-slate-700"><template v-if="showsReferenceRange(item)"><div v-if="displayRanges(item).length" class="max-h-24 space-y-1 overflow-y-auto"><div v-for="range in displayRanges(item)" :key="range.test_reference_range_id || range.id" class="whitespace-pre-line">{{ range.notes || `${range.from ?? '—'} – ${range.to ?? '—'}` }}</div></div><span v-else class="text-slate-400">—</span></template></td>
                    <td v-if="quickFields.show_unit" data-result-field="unit" class="break-words px-4 py-3 text-xs font-medium text-slate-600" dir="auto">{{ showsUnit(item) ? (item.unit || '—') : '' }}</td>
                    <td class="px-4 py-3">
                      <div class="flex items-center gap-2">
                        <button type="button" @click="saveTestRow(item)" :disabled="savingTestRow === item" class="inline-flex h-9 flex-1 items-center justify-center rounded-lg bg-primary-600 px-2 text-xs font-semibold text-white hover:bg-primary-700 disabled:opacity-60">{{ savingTestRow === item ? 'جاري الحفظ' : item.is_done ? 'حفظ' : 'حفظ ✓' }}</button>
                        <button type="button" @click="openQuickTest(item)" class="inline-flex h-9 flex-1 items-center justify-center rounded-lg border border-slate-200 bg-white px-2 text-xs font-semibold text-slate-700 hover:bg-slate-50" title="فتح تفاصيل التحليل وتعديل النتيجة">تعديل</button>
                      </div>
                      <ResultCommentEditor v-model="item.comment" :options="item.result_comments" :name="item.name" compact />
                    </td>
                  </tr><tr v-if="resultHistoryRows(updateResultRecord, item).length"><td :colspan="quickColumnWidths.length" class="px-4"><ResultHistoryTable :show-unit="showsUnit(item)" :rows="resultHistoryRows(updateResultRecord, item)" /></td></tr></template>
                  <tr v-if="!filteredAllTabTests.length"><td :colspan="quickColumnWidths.length" class="p-10 text-center text-sm text-slate-500">لا توجد تحاليل تطابق البحث.</td></tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Test Content -->
          <div v-else v-for="(item, index) in updateResultRecord.tests" :key="index" v-show="activeTestTab === index">
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
              <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/70 px-5 py-3">
                <div><h3 class="font-semibold text-slate-900">{{ item.name }}</h3><p class="text-xs text-slate-500">تفاصيل التحليل وتعديل النتيجة</p></div>
                <div class="flex gap-2">
                  <button type="button" @click="activeTestTab = 'all'" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700">رجوع للتحاليل</button>
                  <button type="button" @click="openTestEdit(item)" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700">إعدادات التحليل</button>
                </div>
              </div>
              <!-- Done + Last Result toggles (always visible) -->
              <div v-if="item.sub_tests?.length > 0 && selectedTemplate" class="px-6 pt-5 pb-2 flex flex-wrap gap-6">
                <label class="flex items-center gap-3 cursor-pointer">
                  <div class="relative">
                    <input type="checkbox" v-model="item.is_done" class="sr-only peer" />
                    <div class="w-10 h-6 bg-slate-200 rounded-full peer peer-checked:bg-primary-600 peer-focus:ring-2 peer-focus:ring-primary-300 transition-colors"></div>
                    <div class="absolute top-0.5 start-0.5 w-5 h-5 bg-white rounded-full shadow-sm transition-transform peer-checked:translate-x-4 rtl:peer-checked:-translate-x-4"></div>
                  </div>
                  <span class="text-sm font-medium text-slate-700">{{ t("done") }}</span>
                </label>
                <label v-if="!item.content?.bridge_cbc" class="flex items-center gap-3 cursor-pointer">
                  <div class="relative">
                    <input type="checkbox" v-model="item.last_result" class="sr-only peer" />
                    <div class="w-10 h-6 bg-slate-200 rounded-full peer peer-checked:bg-primary-600 peer-focus:ring-2 peer-focus:ring-primary-300 transition-colors"></div>
                    <div class="absolute top-0.5 start-0.5 w-5 h-5 bg-white rounded-full shadow-sm transition-transform peer-checked:translate-x-4 rtl:peer-checked:-translate-x-4"></div>
                  </div>
                  <span class="text-sm font-medium text-slate-700">{{ t("last_result") }}</span>
                </label>
              </div>
              <!-- Dynamic Template -->
              <div v-if="item.sub_tests?.length > 0 && selectedTemplate" class="p-6" style="direction: ltr;">
                <!-- Template already sanitized in loadTemplate() with input/select allowlist -->
                <DeviceSelect :item="item" />
                  <div v-if="!item.content?.bridge_cbc" class="mb-4 flex flex-wrap gap-2" dir="rtl"><div v-for="field in previousTemplateFields(item)" :key="field.name" class="space-y-1"><span class="block text-xs font-medium text-slate-600">{{ field.name }}</span><PreviousResult v-bind="field" :field="field.name" kind="sub_test" /></div></div>
                  <div v-if="item.content?.bridge_cbc" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 print:hidden" dir="rtl"><p v-for="(message, messageIndex) in item.content.review_messages" :key="messageIndex">{{ message }}</p></div>
                  <CbcResultEditor v-if="item.content?.bridge_cbc" :test="item" :record="updateResultRecord" :settings="labSettingsStore.settings" />
                  <div v-else v-html="selectedTemplate" class="dynamic-template"></div>
              </div>

              <!-- Regular Form -->
              <div v-else class="p-6 space-y-5">
                <!-- Row 1: Toggles -->
                <div class="flex flex-wrap gap-6">
                  <label class="flex items-center gap-3 cursor-pointer">
                    <div class="relative">
                      <input type="checkbox" v-model="item.is_done" class="sr-only peer" />
                      <div class="w-10 h-6 bg-slate-200 rounded-full peer peer-checked:bg-primary-600 peer-focus:ring-2 peer-focus:ring-primary-300 transition-colors"></div>
                      <div class="absolute top-0.5 start-0.5 w-5 h-5 bg-white rounded-full shadow-sm transition-transform peer-checked:translate-x-4 rtl:peer-checked:-translate-x-4"></div>
                    </div>
                    <span class="text-sm font-medium text-slate-700">{{ t("done") }}</span>
                  </label>
                  <label class="flex items-center gap-3 cursor-pointer">
                    <div class="relative">
                      <input type="checkbox" v-model="item.last_result" class="sr-only peer" />
                      <div class="w-10 h-6 bg-slate-200 rounded-full peer peer-checked:bg-primary-600 peer-focus:ring-2 peer-focus:ring-primary-300 transition-colors"></div>
                      <div class="absolute top-0.5 start-0.5 w-5 h-5 bg-white rounded-full shadow-sm transition-transform peer-checked:translate-x-4 rtl:peer-checked:-translate-x-4"></div>
                    </div>
                    <span class="text-sm font-medium text-slate-700">{{ t("last_result") }}</span>
                  </label>
                </div>

                <!-- Row 2: Result Type + Result -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1.5 uppercase tracking-wide">{{ t("status") || t("Result_Type") }}</label>
                    <select
                      v-model="item.result_status_id_fk"
                      class="min-w-[180px] flex-1 px-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none bg-white transition-all"
                    >
                      <option value="">{{ t("select") }}</option>
                      <option v-for="status in resultStatus" :key="status.value" :value="status.value">
                        {{ status.label }}
                      </option>
                    </select>
                  </div>
                  <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-3">
                    <label class="block text-xs font-medium text-slate-500 mb-1.5 uppercase tracking-wide">{{ t("Result") }}</label>
                    <div class="flex flex-wrap items-start gap-2">
                    <DeviceSelect :item="item" />
                    <input v-if="manual.current(item)" readonly :value="manual.current(item).panel ? 'CBC · 21' : manual.current(item).value" class="h-10 rounded-lg border border-teal-300 bg-white px-3 font-semibold text-teal-900" />
                    <input v-else-if="item.result_type_id_fk === 1 || item.result_type_id_fk === 2"
                      type="text"
                      inputmode="decimal"
                      pattern="-?[0-9]*\.?[0-9]*"
                      v-model="item.result"
                      @input="autoDetectStatus(item)"
                      @keydown.enter="item.is_done = true"
                      class="min-w-[180px] flex-1 px-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none transition-all"
                    />
                    <input
                      v-else-if="item.result_type_id_fk === 3 || !item.result_type_id_fk"
                      type="text"
                      v-model="item.result"
                      @input="autoDetectStatus(item)"
                      @keydown.enter="item.is_done = true"
                      class="min-w-[180px] flex-1 px-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none transition-all"
                    />
                    <select
                      v-else-if="item.result_type_id_fk === 4"
                      v-model="item.result"
                      class="min-w-[180px] flex-1 px-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none bg-white transition-all"
                    >
                      <option value="">{{ t("select") }}</option>
                      <option v-for="opt in item.selection_type_options" :key="opt" :value="opt">{{ opt }}</option>
                    </select>
                    <PreviousResult v-bind="previousLabel('test', item)" />
                    </div>
                  </div>
                </div>

                <!-- Reference Ranges -->
                <div v-if="showsReferenceRange(item) && item.test_reference_ranges?.length" class="flex items-start gap-3 p-3.5 bg-blue-50/70 border border-blue-100 rounded-lg">
                  <svg class="w-4 h-4 text-blue-500 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                  </svg>
                  <div>
                    <p class="text-xs font-semibold text-blue-700 mb-1">{{ t("tests-reference-ranges") }}</p>
                    <div class="space-y-0.5">
                      <span v-for="range in item.test_reference_ranges" :key="range.test_reference_range_id || range.id" class="block text-sm text-blue-600">
                        <div v-if="range.notes">
                          <p v-for="(line, idx) in range.notes.split('\n')" :key="idx">{{ line }}</p>
                        </div>
                        <p v-else>
                          {{ range.from }} - {{ range.to }}
                          <span v-if="range.gender && range.gender !== 'Both'" class="text-blue-400 text-xs">({{ range.gender }})</span>
                          <span v-if="range.age_from != null" class="text-blue-400 text-xs">({{ range.age_from }}-{{ range.age_to }} {{ range.age_unit }})</span>
                        </p>
                      </span>
                    </div>
                  </div>
                </div>

                <!-- Unit & Price chips -->
                <div class="flex items-center gap-3">
                  <span v-if="showsUnit(item)" data-result-field="unit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-100 text-slate-600 rounded-md text-xs font-medium">
                    {{ t("Unit") }}: {{ item.unit ?? "---" }}
                  </span>
                  <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 text-emerald-700 rounded-md text-xs font-medium">
                    {{ t("Original_Price") }}: {{ item.price ?? 0 }}
                  </span>
                </div>
              </div>

              <div class="px-6 pb-6 border-t border-slate-100">
                <ResultCommentEditor v-model="item.comment" :options="item.result_comments" :name="item.name" />
              </div>
            </div>
          <ResultHistoryTable v-if="!item.content?.bridge_cbc" :show-unit="showsUnit(item)" :rows="resultHistoryRows(updateResultRecord, item, 'test')" /></div>
        </div>

        <div v-if="activeSection === 'tests'" class="rounded-xl border border-slate-200 bg-white p-4">
          <label class="block text-sm text-slate-600 mb-2" for="general-tests-comment">تعليق عام للتحاليل (اختياري)</label>
          <textarea id="general-tests-comment" v-model="updateResultRecord.tests_comment" rows="2" dir="auto" class="w-full rounded-lg border border-slate-200 p-3 text-sm" />
        </div>

        <!-- ==================== PACKAGES SECTION ==================== -->
        <div v-if="activeSection === 'packages' && updateResultRecord.packages?.length > 0" class="space-y-4">
          <!-- Package Tabs -->
          <div class="bg-white rounded-xl border border-slate-200 shadow-sm px-3 py-2">
            <div class="flex gap-2 overflow-x-auto pb-1">
              <button
                type="button"
                v-for="(item, index) in updateResultRecord.packages"
                :key="index"
                @click="activePackageTab = index"
                :class="[
                  'px-4 py-2 rounded-lg text-sm font-medium transition-all',
                  activePackageTab === index
                    ? 'bg-purple-50 text-purple-700 shadow-sm'
                    : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
                ]"
              >
                {{ item.name }}
              </button>
            </div>
          </div>

          <div v-for="(pkg, pIndex) in updateResultRecord.packages" :key="pIndex" v-show="activePackageTab === pIndex">
            <!-- Custom (is_special_test) tests inside a package render their own HTML
                 template, exactly like they do standalone and inside a test group. -->
            <template v-for="(test, tIndex) in pkg.tests" :key="'pkg-tmpl-' + tIndex">
              <div v-if="isCustomTemplateTest(test)" class="bg-white rounded-xl border border-slate-200 shadow-sm mb-4">
                <div class="px-6 py-3 border-b border-slate-100 bg-gradient-to-r from-rose-50 to-pink-50 flex items-center justify-between">
                  <span class="text-sm font-semibold text-slate-700">
                    {{ test.name }}
                    <span v-if="test.shortcut" class="text-xs text-slate-400 font-mono ms-1">({{ test.shortcut }})</span>
                  </span>
                  <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" v-model="test.is_done" class="w-4 h-4 text-primary-600 rounded" />
                    <span class="text-xs text-slate-600">{{ t("done") }}</span>
                  </label>
                </div>
                <div class="p-6" style="direction: ltr;">
                  <DeviceSelect :item="test" />
                  <div v-if="!test.content?.bridge_cbc" class="mb-4 flex flex-wrap gap-2" dir="rtl"><div v-for="field in previousTemplateFields(test)" :key="field.name" class="space-y-1"><span class="block text-xs font-medium text-slate-600">{{ field.name }}</span><PreviousResult v-bind="field" :field="field.name" kind="sub_test" /></div></div>
                  <div v-if="test.content?.bridge_cbc" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 print:hidden" dir="rtl"><p v-for="(message, messageIndex) in test.content.review_messages" :key="messageIndex">{{ message }}</p></div>
                  <CbcResultEditor v-if="test.content?.bridge_cbc" :test="test" :record="updateResultRecord" :settings="labSettingsStore.settings" />
                  <div v-else v-html="getGroupTemplateHtml(test, pIndex, tIndex, 'packages')" class="dynamic-template"></div>
                  <ResultCommentEditor v-model="test.comment" :options="test.result_comments" :name="test.name" />
                </div>
              </div>
            <ResultHistoryTable v-if="isCustomTemplateTest(test) && !test.content?.bridge_cbc" :show-unit="showsUnit(test)" :rows="resultHistoryRows(updateResultRecord, test, 'test')" /></template>

            <div v-if="packageVisibleTests(pkg).length || pkg.cultures?.length" class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
              <div class="divide-y divide-slate-100">
                <!-- Test rows. Tests coming from a whole test group attached to the
                     package carry test_group_name — a caption row is emitted the first
                     time each group appears so the tech sees which group a test is from. -->
                <template
                  v-for="(test, tIndex) in packageVisibleTests(pkg).filter(t => !isPkgGroupFormulaTarget(pkg, t, pIndex))"
                  :key="'test-' + tIndex"
                >
                <div
                  v-if="test.test_group_name && test.test_group_name !== pkg.tests.filter(t => !isFormulaTarget(pkg, t))[tIndex - 1]?.test_group_name"
                  class="flex items-center gap-2 px-4 py-2 bg-amber-50/70 border-y border-amber-100"
                >
                  <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                  </svg>
                  <span class="text-xs font-semibold text-amber-700">{{ test.test_group_name }}</span>
                </div>
                <div
                  data-pkg-test-row
                  class="flex flex-col sm:flex-row sm:items-center gap-3 p-4 hover:bg-slate-50/50 transition-colors"
                >
                  <div class="flex items-center gap-3 flex-1 min-w-0">
                    <span
                      class="w-8 h-8 rounded-md text-xs font-bold flex items-center justify-center shrink-0"
                      :class="test.test_group_name ? 'bg-amber-50 text-amber-600' : 'bg-purple-50 text-purple-600'"
                    >
                      {{ tIndex + 1 }}
                    </span>
                    <div class="min-w-0">
                      <p class="text-sm font-medium text-slate-800 truncate">
                        {{ test.name }}
                        <span v-if="test.shortcut" class="text-xs text-slate-400 font-mono ms-1">({{ test.shortcut }})</span>
                      </p>
                      <p class="text-xs text-slate-400">{{ t("price") }}: {{ test.price ?? 0 }}</p>
                    </div>
                  </div>
                  <div class="flex flex-col gap-0.5 text-xs shrink-0 sm:min-w-[140px] sm:max-w-[220px]">
                    <span v-if="showsUnit(test)" data-result-field="unit" class="text-slate-500">{{ t("Unit") }}: <span class="text-slate-700">{{ test.unit || "—" }}</span></span>
                    <div v-if="showsReferenceRange(test)" data-result-field="reference" class="text-blue-600 space-y-0.5">
                      <template v-if="displayRanges(test).length">
                        <div v-for="range in displayRanges(test)" :key="range.test_reference_range_id || range.id" style="white-space: pre-line;">
                          <template v-if="range.notes">{{ range.notes }}</template>
                          <template v-else>{{ range.from }} - {{ range.to }}</template>
                        </div>
                      </template>
                      <span v-else class="text-slate-400">—</span>
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center gap-2">
                    <DeviceSelect :item="test" />
                    <input v-if="manual.current(test)" readonly :value="manual.current(test).panel ? 'CBC · 21' : manual.current(test).value" class="h-10 rounded-lg border border-teal-300 bg-white px-3 font-semibold text-teal-900" />
                    <input v-else-if="Number(test.result_type_id_fk) === 1 || Number(test.result_type_id_fk) === 2"
                      type="text"
                      inputmode="decimal"
                      pattern="-?[0-9]*\.?[0-9]*"
                      v-model="test.result"
                      @input="autoDetectStatus(test)"
                      @change="autoDetectStatus(test)"
                      @keydown.enter.prevent="confirmAndNextPackage(test, $event)"
                      data-pkg-row
                      class="w-28 px-2.5 py-2 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none"
                      :placeholder="t('Result')"
                    />
                    <select
                      v-else-if="Number(test.result_type_id_fk) === 4"
                      v-model="test.result"
                      @change="autoDetectStatus(test)"
                      @keydown.enter.prevent="confirmAndNextPackage(test, $event)"
                      data-pkg-row
                      class="w-36 px-2.5 py-2 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none bg-white"
                    >
                      <option value="">{{ t("select") }}</option>
                      <option v-for="opt in (test.selction_type_options || test.selection_type_options || [])" :key="opt" :value="opt">{{ opt }}</option>
                    </select>
                    <input
                      v-else
                      type="text"
                      v-model="test.result"
                      @input="autoDetectStatus(test)"
                      @change="autoDetectStatus(test)"
                      @keydown.enter.prevent="confirmAndNextPackage(test, $event)"
                      data-pkg-row
                      class="w-28 px-2.5 py-2 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none"
                      :placeholder="t('Result')"
                    />
                    <PreviousResult v-bind="previousLabel('test', test)" />
                    <select
                      v-if="Number(test.result_type_id_fk) !== 3"
                      v-model="test.result_status_id_fk"
                      class="w-36 px-2.5 py-2 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none bg-white"
                    >
                      <option value="">{{ t("select") }}</option>
                      <option v-for="status in resultStatus" :key="status.value" :value="status.value">{{ status.label }}</option>
                    </select>
                    <label class="flex items-center gap-1.5 px-2.5 py-2 bg-slate-50 rounded-lg cursor-pointer">
                      <input type="checkbox" v-model="test.is_done" class="w-3.5 h-3.5 text-primary-600 rounded border-slate-300" />
                      <span class="text-xs text-slate-500">{{ t("done") }}</span>
                    </label>
                  </div>
                </div>
                <div class="px-4"><ResultCommentEditor v-model="test.comment" :options="test.result_comments" :name="test.name" compact /></div>
                <ResultHistoryTable  :show-unit="showsUnit(test)" :rows="resultHistoryRows(updateResultRecord, test, 'test')" /></template>
                <!-- Culture rows -->
                <template v-for="(culture, cIndex) in pkg.cultures" :key="'culture-' + cIndex"><div
                  class="flex flex-col sm:flex-row sm:items-center gap-3 p-4 bg-purple-50/30 hover:bg-purple-50/50 transition-colors"
                >
                  <div class="flex items-center gap-3 flex-1 min-w-0">
                    <span class="w-8 h-8 rounded-md bg-pink-50 text-pink-600 text-xs font-bold flex items-center justify-center shrink-0">
                      C{{ cIndex + 1 }}
                    </span>
                    <div class="min-w-0">
                      <p class="text-sm font-medium text-slate-800 truncate">{{ culture.name }}</p>
                      <p class="text-xs text-slate-400">{{ t("price") }}: {{ culture.price ?? 0 }}</p>
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center gap-2">
                    <input
                      type="text"
                      v-model="culture.result"
                      @keydown.enter="culture.is_done = true"
                      class="w-28 px-2.5 py-2 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none"
                      :placeholder="t('Result')"
                    />
                    <PreviousResult v-bind="previousLabel('culture', culture)" />
                    <label class="flex items-center gap-1.5 px-2.5 py-2 bg-slate-50 rounded-lg cursor-pointer">
                      <input type="checkbox" v-model="culture.is_done" class="w-3.5 h-3.5 text-primary-600 rounded border-slate-300" />
                      <span class="text-xs text-slate-500">{{ t("done") }}</span>
                    </label>
                  </div>
                </div><div class="px-4"><ResultCommentEditor v-model="culture.comment" :options="culture.result_comments" :name="culture.name" compact /></div><ResultHistoryTable :show-unit="showsUnit(culture)" :rows="resultHistoryRows(updateResultRecord, culture, 'culture')" /></template>
              </div>
              <!-- Formulas belonging to test groups attached to this package -->
              <div
                v-for="(sec, sIdx) in (pkgGroupSections[pIndex] || [])"
                :key="'pgs-' + sIdx"
                class="p-4 bg-amber-50/40 border-t border-amber-100 space-y-2"
              >
                <div class="text-xs font-bold text-amber-700">{{ sec.group_name }}</div>
                <div v-for="(f, fi) in sec.formula" :key="'pgf-' + fi" class="flex flex-wrap items-center gap-3" :data-formula-name="f.name">
                  <span class="text-sm font-semibold text-emerald-700 min-w-[80px]">{{ f.name || t("formula") }}:</span>
                  <span class="text-xs font-mono text-emerald-600 flex-1" dir="ltr">{{ (f.tokens || []).join(" ") }}</span>
                  <span class="text-sm text-slate-500">=</span>
                  <span class="px-3 py-1.5 bg-white border border-emerald-200 rounded-lg text-sm font-mono font-bold text-emerald-700 min-w-[80px] text-center">
                    {{ formulaValue(sec, f) === "" ? "—" : formulaValue(sec, f) }}
                  </span>
                    <small v-if="formulaHint(sec, f)" class="text-xs text-amber-700">{{ formulaHint(sec, f) }}</small>
                    <div v-if="findFormulaTest(sec, f.name)" class="basis-full">
                      <ResultCommentEditor :model-value="findFormulaTest(sec, f.name).comment" @update:model-value="findFormulaTest(sec, f.name).comment = $event" :options="findFormulaTest(sec, f.name).result_comments" :name="f.name" compact />
                    </div>
                </div>
              </div>
              <div v-if="Array.isArray(pkg.formula) && pkg.formula.length" class="p-4 bg-emerald-50/50 border-t border-emerald-100 space-y-2">
                <div v-for="(f, fi) in pkg.formula" :key="'pkg-f-' + fi" class="flex flex-wrap items-center gap-3" :data-formula-name="f.name">
                  <span class="text-sm font-semibold text-emerald-700 min-w-[80px]">{{ f.name || t("formula") }}:</span>
                  <span class="text-xs font-mono text-emerald-600 flex-1" dir="ltr">{{ (f.tokens || []).join(" ") }}</span>
                  <span class="text-sm text-slate-500">=</span>
                  <span class="px-3 py-1.5 bg-white border border-emerald-200 rounded-lg text-sm font-mono font-bold text-emerald-700 min-w-[80px] text-center">
                    {{ formulaValue(pkg, f) === "" ? "—" : formulaValue(pkg, f) }}
                  </span>
                    <small v-if="formulaHint(pkg, f)" class="text-xs text-amber-700">{{ formulaHint(pkg, f) }}</small>
                    <div v-if="findFormulaTest(pkg, f.name)" class="basis-full">
                      <ResultCommentEditor :model-value="findFormulaTest(pkg, f.name).comment" @update:model-value="findFormulaTest(pkg, f.name).comment = $event" :options="findFormulaTest(pkg, f.name).result_comments" :name="f.name" compact />
                    </div>
                </div>
              </div>

              <!-- Package Result Comments -->
              <div class="px-4 py-4 border-t border-slate-100 space-y-2">
                <label class="block text-xs font-medium text-slate-500 mb-1.5 uppercase tracking-wide">{{ t("Result_Comments") }}</label>

                <textarea
                  v-model="updateResultRecord.package_comment"
                  rows="3"
                  class="w-full px-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none resize-none transition-all"
                  :placeholder="t('enter_comment')"
                ></textarea>
              </div>
            </div>
          </div>
        </div>

        <!-- ==================== TEST GROUPS SECTION (tabs moved out to full width above) ==================== -->
        <div v-if="activeSection === 'test_groups' && updateResultRecord.test_groups?.length > 0" class="space-y-4">
          <div v-for="(group, gIndex) in updateResultRecord.test_groups" :key="gIndex" v-show="activeTestGroupTab === gIndex">
            <!-- Template tests inside test group -->
            <template v-for="(test, tIndex) in group.tests" :key="'tg-tmpl-' + tIndex">
              <div v-if="test.sub_tests?.length > 0 && test.content?.html" class="bg-white rounded-xl border border-slate-200 shadow-sm mb-4">
                <div class="px-6 py-3 border-b border-slate-100 bg-gradient-to-r from-rose-50 to-pink-50 flex items-center justify-between">
                  <span class="text-sm font-semibold text-slate-700">{{ test.name }}<span v-if="test.shortcut" class="text-xs text-slate-400 font-mono ms-1">({{ test.shortcut }})</span></span>
                  <div class="flex gap-4">
                    <label class="flex items-center gap-2 cursor-pointer">
                      <input type="checkbox" v-model="test.is_done" class="w-4 h-4 text-primary-600 rounded" />
                      <span class="text-xs text-slate-600">{{ t("done") }}</span>
                    </label>
                  </div>
                </div>
                <div class="p-6" style="direction: ltr;">
                  <DeviceSelect :item="test" />
                  <div v-if="!test.content?.bridge_cbc" class="mb-4 flex flex-wrap gap-2" dir="rtl"><div v-for="field in previousTemplateFields(test)" :key="field.name" class="space-y-1"><span class="block text-xs font-medium text-slate-600">{{ field.name }}</span><PreviousResult v-bind="field" :field="field.name" kind="sub_test" /></div></div>
                  <div v-if="test.content?.bridge_cbc" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 print:hidden" dir="rtl"><p v-for="(message, messageIndex) in test.content.review_messages" :key="messageIndex">{{ message }}</p></div>
                  <CbcResultEditor v-if="test.content?.bridge_cbc" :test="test" :record="updateResultRecord" :settings="labSettingsStore.settings" />
                  <div v-else v-html="getGroupTemplateHtml(test, gIndex, tIndex)" class="dynamic-template"></div>
                  <ResultCommentEditor v-model="test.comment" :options="test.result_comments" :name="test.name" />
                </div>
              </div>
            <ResultHistoryTable v-if="isCustomTemplateTest(test) && !test.content?.bridge_cbc" :show-unit="showsUnit(test)" :rows="resultHistoryRows(updateResultRecord, test, 'test')" /></template>

            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
              <div class="divide-y divide-slate-100">
                <template v-for="(test, tIndex) in groupVisibleTests(group)" :key="tIndex"><div
                  data-tg-test-row
                  class="flex flex-col sm:flex-row sm:items-center gap-3 p-4 hover:bg-slate-50/50 transition-colors"
                >
                  <div class="flex items-center gap-3 flex-1 min-w-0">
                    <span class="w-8 h-8 rounded-md bg-amber-50 text-amber-600 text-xs font-bold flex items-center justify-center shrink-0">
                      {{ tIndex + 1 }}
                    </span>
                    <div class="min-w-0">
                      <p class="text-sm font-medium text-slate-800 truncate">
                        {{ test.name }}
                        <span v-if="test.shortcut" class="text-xs text-slate-400 font-mono ms-1">({{ test.shortcut }})</span>
                      </p>
                      <p class="text-xs text-slate-400">{{ t("price") }}: {{ test.price ?? 0 }}</p>
                    </div>
                  </div>
                  <div class="flex flex-col gap-0.5 text-xs shrink-0 sm:min-w-[140px] sm:max-w-[220px]">
                    <span v-if="showsUnit(test)" data-result-field="unit" class="text-slate-500">{{ t("Unit") }}: <span class="text-slate-700">{{ test.unit || "—" }}</span></span>
                    <div v-if="showsReferenceRange(test)" data-result-field="reference" class="text-blue-600 space-y-0.5">
                      <template v-if="displayRanges(test).length">
                        <div v-for="range in displayRanges(test)" :key="range.test_reference_range_id || range.id" style="white-space: pre-line;">
                          <template v-if="range.notes">{{ range.notes }}</template>
                          <template v-else>{{ range.from }} - {{ range.to }}</template>
                        </div>
                      </template>
                      <span v-else class="text-slate-400">{{ t("tests-reference-ranges") }}: —</span>
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center gap-2">
                    <DeviceSelect :item="test" />
                    <input v-if="manual.current(test)" readonly :value="manual.current(test).panel ? 'CBC · 21' : manual.current(test).value" class="h-10 rounded-lg border border-teal-300 bg-white px-3 font-semibold text-teal-900" />
                    <input v-else-if="Number(test.result_type_id_fk) === 1 || Number(test.result_type_id_fk) === 2"
                      type="text"
                      inputmode="decimal"
                      pattern="-?[0-9]*\.?[0-9]*"
                      v-model="test.result"
                      @input="autoDetectStatus(test)"
                      @change="autoDetectStatus(test)"
                      @keydown.enter.prevent="confirmAndNextGroup(test, $event)"
                      :data-tg-row="gIndex + '-' + tIndex"
                      class="w-28 px-2.5 py-2 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none"
                      :placeholder="t('Result')"
                    />
                    <select
                      v-else-if="Number(test.result_type_id_fk) === 4"
                      v-model="test.result"
                      @change="autoDetectStatus(test)"
                      @keydown.enter.prevent="confirmAndNextGroup(test, $event)"
                      :data-tg-row="gIndex + '-' + tIndex"
                      class="w-36 px-2.5 py-2 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none bg-white"
                    >
                      <option value="">{{ t("select") }}</option>
                      <option v-for="opt in (test.selction_type_options || test.selection_type_options || [])" :key="opt" :value="opt">{{ opt }}</option>
                    </select>
                    <input
                      v-else
                      type="text"
                      v-model="test.result"
                      @input="autoDetectStatus(test)"
                      @change="autoDetectStatus(test)"
                      @keydown.enter.prevent="confirmAndNextGroup(test, $event)"
                      :data-tg-row="gIndex + '-' + tIndex"
                      class="w-28 px-2.5 py-2 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none"
                      :placeholder="t('Result')"
                    />
                    <PreviousResult v-bind="previousLabel('test', test)" />
                    <select
                      v-if="Number(test.result_type_id_fk) !== 3"
                      v-model="test.result_status_id_fk"
                      class="w-36 px-2.5 py-2 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none bg-white"
                    >
                      <option value="">{{ t("select") }}</option>
                      <option v-for="status in resultStatus" :key="status.value" :value="status.value">{{ status.label }}</option>
                    </select>
                    <label class="flex items-center gap-1.5 px-2.5 py-2 bg-slate-50 rounded-lg cursor-pointer">
                      <input type="checkbox" v-model="test.is_done" class="w-3.5 h-3.5 text-primary-600 rounded border-slate-300" />
                      <span class="text-xs text-slate-500">{{ t("done") }}</span>
                    </label>
                  </div>
                </div><div class="px-4"><ResultCommentEditor v-model="test.comment" :options="test.result_comments" :name="test.name" compact /></div><ResultHistoryTable :show-unit="showsUnit(test)" :rows="resultHistoryRows(updateResultRecord, test, 'test')" /></template>
                <div v-if="Array.isArray(group.formula) && group.formula.length" class="p-4 bg-emerald-50/50 border-t border-emerald-100 space-y-2">
                  <div v-for="(f, fi) in group.formula" :key="'g-f-' + fi" class="flex flex-wrap items-center gap-3" :data-formula-name="f.name">
                    <span class="text-sm font-semibold text-emerald-700 min-w-[80px]">{{ f.name || t("formula") }}:</span>
                    <span class="text-xs font-mono text-emerald-600 flex-1" dir="ltr">{{ (f.tokens || []).join(" ") }}</span>
                    <span class="text-sm text-slate-500">=</span>
                    <span class="px-3 py-1.5 bg-white border border-emerald-200 rounded-lg text-sm font-mono font-bold text-emerald-700 min-w-[80px] text-center">
                      {{ formulaValue(group, f) === "" ? "—" : formulaValue(group, f) }}
                    </span>
                    <small v-if="formulaHint(group, f)" class="text-xs text-amber-700">{{ formulaHint(group, f) }}</small>
                    <div v-if="findFormulaTest(group, f.name)" class="basis-full">
                      <ResultCommentEditor :model-value="findFormulaTest(group, f.name).comment" @update:model-value="findFormulaTest(group, f.name).comment = $event" :options="findFormulaTest(group, f.name).result_comments" :name="f.name" compact />
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- ==================== CULTURES SECTION ==================== -->
        <div v-if="activeSection === 'cultures' && updateResultRecord.cultures?.length > 0" class="space-y-4">
          <!-- Culture Tabs -->
          <div class="bg-white rounded-xl border border-slate-200 shadow-sm px-3 py-2">
            <div class="flex gap-2 overflow-x-auto pb-1">
              <button
                type="button"
                v-for="(item, index) in updateResultRecord.cultures"
                :key="index"
                @click="activeCultureTab = index"
                :class="[
                  'px-4 py-2 rounded-lg text-sm font-medium transition-all flex items-center gap-2',
                  activeCultureTab === index
                    ? 'bg-rose-50 text-rose-700 shadow-sm'
                    : 'text-slate-500 hover:text-slate-700 hover:bg-slate-50'
                ]"
              >
                <span>{{ item.name }}<span v-if="item.shortcut" class="text-[10px] text-slate-400 font-mono ms-1">({{ item.shortcut }})</span></span>
                <span v-if="item.is_done" class="w-2 h-2 bg-green-500 rounded-full"></span>
              </button>
            </div>
          </div>

          <div v-for="(culture, cIndex) in updateResultRecord.cultures" :key="cIndex" v-show="activeCultureTab === cIndex">
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
              <div class="p-6 space-y-5">
                <!-- Toggles -->
                <div class="flex flex-wrap gap-6">
                  <label class="flex items-center gap-3 cursor-pointer">
                    <div class="relative">
                      <input type="checkbox" v-model="culture.is_done" class="sr-only peer" />
                      <div class="w-10 h-6 bg-slate-200 rounded-full peer peer-checked:bg-rose-600 peer-focus:ring-2 peer-focus:ring-rose-300 transition-colors"></div>
                      <div class="absolute top-0.5 start-0.5 w-5 h-5 bg-white rounded-full shadow-sm transition-transform peer-checked:translate-x-4 rtl:peer-checked:-translate-x-4"></div>
                    </div>
                    <span class="text-sm font-medium text-slate-700">{{ t("done") }}</span>
                  </label>
                  <label class="flex items-center gap-3 cursor-pointer">
                    <div class="relative">
                      <input type="checkbox" v-model="culture.last_result" class="sr-only peer" />
                      <div class="w-10 h-6 bg-slate-200 rounded-full peer peer-checked:bg-rose-600 peer-focus:ring-2 peer-focus:ring-rose-300 transition-colors"></div>
                      <div class="absolute top-0.5 start-0.5 w-5 h-5 bg-white rounded-full shadow-sm transition-transform peer-checked:translate-x-4 rtl:peer-checked:-translate-x-4"></div>
                    </div>
                    <span class="text-sm font-medium text-slate-700">{{ t("last_result") }}</span>
                  </label>
                </div>

                <!-- Result Type + Result -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1.5 uppercase tracking-wide">{{ t("Result_Type") }}</label>
                    <select
                      v-model="culture.result_status_id_fk"
                      class="min-w-[180px] flex-1 px-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-rose-500 focus:border-rose-500 outline-none bg-white transition-all"
                    >
                      <option value="">{{ t("select") }}</option>
                      <option v-for="status in resultStatus" :key="status.value" :value="status.value">{{ status.label }}</option>
                    </select>
                  </div>
                  <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-3">
                    <label class="block text-xs font-medium text-slate-500 mb-1.5 uppercase tracking-wide">{{ t("Result") }}</label>
                    <div class="flex flex-wrap items-start gap-2">
                    <input
                      type="text"
                      v-model="culture.result"
                      @keydown.enter="culture.is_done = true"
                      class="min-w-[180px] flex-1 px-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-rose-500 focus:border-rose-500 outline-none transition-all"
                    />
                    <PreviousResult v-bind="previousLabel('culture', culture)" />
                    </div>
                  </div>
                </div>

                <!-- Comment -->
                <div>
                  <label class="block text-xs font-medium text-slate-500 mb-1.5 uppercase tracking-wide">{{ t("Test_Group_Comment") }}</label>
                  <ResultCommentEditor v-model="culture.comment" :options="culture.result_comments" :name="culture.name" />
                </div>

                <!-- Attributes -->
                <div v-if="culture.attribute?.length" class="border border-slate-200 rounded-lg overflow-hidden">
                  <button
                    type="button"
                    @click="toggleAttributes(cIndex)"
                    class="w-full flex items-center justify-between p-3.5 bg-slate-50 hover:bg-slate-100 transition-colors"
                  >
                    <span class="text-sm font-medium text-slate-700 flex items-center gap-2">
                      <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                      </svg>
                      {{ t("Show_Attributes") }}
                      <span class="text-xs text-slate-400">({{ culture.attribute.length }})</span>
                    </span>
                    <svg
                      :class="['w-4 h-4 text-slate-400 transition-transform', showAttributes[cIndex] ? 'rotate-180' : '']"
                      fill="none"
                      viewBox="0 0 24 24"
                      stroke="currentColor"
                    >
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                  </button>
                  <div v-show="showAttributes[cIndex]" class="divide-y divide-slate-100">
                    <div
                      v-for="attribute in culture.attribute"
                      :key="attribute.id"
                      class="flex flex-wrap items-center gap-3 p-3.5"
                    >
                      <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-slate-700">{{ attribute.name }}</p>
                        <p class="text-xs text-slate-400">{{ t("Order") }}: {{ attribute.order }}</p>
                      </div>
                      <input
                        type="text"
                        v-model="attribute.result"
                        class="w-36 px-2.5 py-2 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-rose-500 focus:border-rose-500 outline-none"
                        :placeholder="t('Result')"
                      />
                      <PreviousResult v-bind="previousLabel('culture', culture)" :field="attribute.name || attribute.attribute_name" kind="attribute" />
                    </div>
                  </div>
                </div>
              </div>

              <!-- Culture Result Comments -->
              <div class="px-6 pb-6 pt-2 border-t border-slate-100 space-y-2">
                <label class="block text-xs font-medium text-slate-500 mb-1.5 uppercase tracking-wide">{{ t("Result_Comments") }}</label>

                <textarea
                  v-model="updateResultRecord.cultures_comment"
                  rows="3"
                  class="w-full px-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-rose-500 focus:border-rose-500 outline-none resize-none transition-all"
                  :placeholder="t('enter_comment')"
                ></textarea>
              </div>
            </div>
          <ResultHistoryTable  :show-unit="showsUnit(culture)" :rows="resultHistoryRows(updateResultRecord, culture, 'culture')" /></div>
        </div>

        <!-- ==================== EXTRAS SECTION (Attachments + Comment) ==================== -->
        <div v-if="activeSection === 'extras'" class="space-y-6">

          <!-- ===== Saved Files ===== -->
          <div v-if="existingAttachments.length > 0" class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
              <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg bg-emerald-100 flex items-center justify-center">
                  <svg class="w-5 h-5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                  </svg>
                </div>
                <div>
                  <h3 class="text-sm font-bold text-slate-800">{{ t("saved") || "Saved" }} {{ t("attachments") }}</h3>
                  <p class="text-xs text-slate-400">{{ existingAttachments.length }} {{ t("files") || "files" }}</p>
                </div>
              </div>
            </div>
            <div class="divide-y divide-slate-100">
              <div
                v-for="(item, index) in existingAttachments"
                :key="'existing-' + index"
                data-report-saved-attachment
                class="group flex items-center gap-4 px-6 py-3.5 hover:bg-slate-50/60 transition-colors"
              >
                <!-- File type icon -->
                <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0" :class="getFileColor(item.download_name || item.file || item.name).bg">
                  <span class="text-[10px] font-black uppercase tracking-wider" :class="getFileColor(item.download_name || item.file || item.name).text">
                    {{ getFileExtension(item.download_name || item.file || item.name) }}
                  </span>
                </div>

                <!-- File info -->
                <div class="flex-1 min-w-0">
                  <input
                    v-model="item.name"
                    type="text"
                    maxlength="255"
                    aria-label="اسم المرفق في التقرير"
                    placeholder="اسم المرفق في التقرير"
                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-800 focus:border-primary-400 focus:outline-none"
                  />
                  <p class="text-xs text-emerald-500 flex items-center gap-1 mt-0.5">
                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" /></svg>
                    {{ t("saved") || "Saved" }}<span v-if="item.stored_size"> · {{ formatFileSize(item.stored_size) }}<span v-if="item.original_size > item.stored_size"> (توفير {{ Math.round((1 - item.stored_size / item.original_size) * 100) }}%)</span></span>
                  </p>
                  <div class="mt-2 flex flex-wrap gap-3 items-center" data-attachment-print-size>
                    <label class="flex items-center gap-2 text-xs text-slate-600">
                      <span>{{ lang === 'ar' ? 'عرض المرفق' : 'Print width' }}</span>
                      <select v-model.number="item.print_width_percent" class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs text-slate-800" :aria-label="lang === 'ar' ? 'عرض المرفق بالنسبة للصفحة' : 'Attachment page width'">
                        <option v-for="width in [40, 50, 60, 70, 80, 90, 100]" :key="width" :value="width">{{ width }}%</option>
                      </select>
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-600">
                      <span>{{ lang === 'ar' ? 'أقصى ارتفاع' : 'Max height' }}</span>
                      <select v-model.number="item.print_max_height_mm" class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs text-slate-800" :aria-label="lang === 'ar' ? 'أقصى ارتفاع المرفق بالمليمتر' : 'Attachment maximum height in millimeters'">
                        <option v-for="height in [120, 150, 180, 210, 240]" :key="height" :value="height">{{ height }} mm</option>
                      </select>
                    </label>
                    <label class="flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer">
                      <input v-model="item.print_auto_crop" type="checkbox" class="accent-teal-600 w-4 h-4" data-attachment-autofit
                        :aria-label="lang === 'ar' ? 'تكبير محتوى PDF تلقائياً وإزالة الهوامش البيضاء' : 'Auto-fit PDF content and remove blank margins'" />
                      <span>{{ lang === 'ar' ? 'تكبير محتوى PDF تلقائياً (إزالة الفراغات)' : 'Auto-fit PDF content (trim blank margins)' }}</span>
                    </label>
                  </div>
                </div>

                <!-- Actions -->
                <div class="flex items-center gap-1 opacity-60 group-hover:opacity-100 transition-opacity shrink-0">
                  <!-- Open in new tab -->
                  <a
                    :href="item.file"
                    target="_blank"
                    class="w-9 h-9 flex items-center justify-center text-slate-500 hover:text-primary-600 hover:bg-primary-50 rounded-lg transition-all"
                    :title="t('view') || 'Open'"
                  >
                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                    </svg>
                  </a>
                  <!-- Download -->
                  <a
                    :href="item.file"
                    :download="item.name"
                    class="w-9 h-9 flex items-center justify-center text-slate-500 hover:text-emerald-600 hover:bg-emerald-50 rounded-lg transition-all"
                    :title="t('download') || 'Download'"
                  >
                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                  </a>
                  <!-- Delete -->
                  <button
                    type="button"
                    @click="removeExistingAttachment(index)"
                    :aria-label="'حذف المرفق ' + item.name"
                    class="w-9 h-9 flex items-center justify-center text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-all"
                  >
                    <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                    </svg>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- ===== Upload New Files ===== -->
          <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
              <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-lg bg-primary-100 flex items-center justify-center">
                  <svg class="w-5 h-5 text-primary-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
                  </svg>
                </div>
                <div>
                  <h3 class="text-sm font-bold text-slate-800">{{ t("upload") || "Upload" }} {{ t("attachments") }}</h3>
                  <p class="text-xs text-slate-500">ملف PDF أو صورة يظهر محتواها داخل التقرير واسمها في الوسط. للأنواع الأخرى: حوّل الملف إلى PDF أولاً. الحد الأقصى 10 MB لكل ملف.</p>
                </div>
              </div>
              <button
                type="button"
                @click="addAttachment"
                data-report-add-attachment
                class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-primary-700 bg-primary-50 hover:bg-primary-100 border border-primary-200 rounded-lg transition-colors"
              >
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                {{ t("add") || "Add" }}
              </button>
            </div>

            <div class="p-5 space-y-3">
              <div
                v-for="(item, index) in attachments"
                :key="'new-' + index"
                data-report-new-attachment
                class="rounded-xl border-2 border-dashed transition-all overflow-hidden"
                :class="item.file ? 'border-primary-300 bg-primary-50/30' : 'border-slate-200 hover:border-primary-300 bg-slate-50/30'"
              >
                <!-- Drop zone / Upload trigger (when no file) -->
                <div v-if="!item.file" class="p-4">
                  <div class="flex items-center gap-4">
                    <input
                      v-model="item.name"
                      type="text"
                      class="flex-1 min-w-0 px-3 py-2.5 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none bg-white"
                      :placeholder="t('name')"
                    />
                    <input
                      type="file"
                      accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.bmp"
                      @change="(e) => onFileChange(e, index)"
                      class="hidden"
                      :id="'file-' + index"
                    />
                    <label
                      :for="'file-' + index"
                      class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-semibold text-primary-700 bg-primary-50 hover:bg-primary-100 border border-primary-200 rounded-lg cursor-pointer transition-colors shrink-0"
                    >
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
                      </svg>
                      {{ t("choose_file") || "Choose File" }}
                    </label>
                    <button
                      v-if="attachments.length > 1"
                      type="button"
                      @click="removeAttachment(index)"
                      class="w-9 h-9 flex items-center justify-center text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-all shrink-0"
                    >
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                      </svg>
                    </button>
                  </div>
                </div>

                <!-- Selected file preview -->
                <div v-else class="flex items-center gap-4 px-4 py-3">
                  <!-- File type badge -->
                  <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0" :class="getFileColor(item.file.name).bg">
                    <span class="text-[10px] font-black uppercase tracking-wider" :class="getFileColor(item.file.name).text">
                      {{ getFileExtension(item.file.name) }}
                    </span>
                  </div>

                  <!-- Info -->
                  <div class="flex-1 min-w-0">
                    <input
                      v-model="item.name"
                      type="text"
                      class="w-full text-sm font-semibold text-slate-800 bg-transparent border-0 border-b border-transparent hover:border-slate-200 focus:border-primary-500 outline-none pb-0.5 transition-colors"
                      :placeholder="t('name')"
                    />
                    <div class="flex items-center gap-2 mt-1">
                      <span class="text-xs text-slate-400 truncate">{{ item.file.name }}</span>
                      <span class="text-xs text-slate-300">|</span>
                      <span class="text-xs text-slate-400">{{ formatFileSize(item.file.size) }}</span>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-3 items-center" data-attachment-print-size>
                    <label class="flex items-center gap-2 text-xs text-slate-600">
                      <span>{{ lang === 'ar' ? 'عرض المرفق' : 'Print width' }}</span>
                      <select v-model.number="item.print_width_percent" class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs text-slate-800" :aria-label="lang === 'ar' ? 'عرض المرفق بالنسبة للصفحة' : 'Attachment page width'">
                        <option v-for="width in [40, 50, 60, 70, 80, 90, 100]" :key="width" :value="width">{{ width }}%</option>
                      </select>
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-600">
                      <span>{{ lang === 'ar' ? 'أقصى ارتفاع' : 'Max height' }}</span>
                      <select v-model.number="item.print_max_height_mm" class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs text-slate-800" :aria-label="lang === 'ar' ? 'أقصى ارتفاع المرفق بالمليمتر' : 'Attachment maximum height in millimeters'">
                        <option v-for="height in [120, 150, 180, 210, 240]" :key="height" :value="height">{{ height }} mm</option>
                      </select>
                    </label>
                    <label class="flex items-center gap-1.5 text-xs text-slate-700 cursor-pointer">
                      <input v-model="item.print_auto_crop" type="checkbox" class="accent-teal-600 w-4 h-4" data-attachment-autofit
                        :aria-label="lang === 'ar' ? 'تكبير محتوى PDF تلقائياً وإزالة الهوامش البيضاء' : 'Auto-fit PDF content and remove blank margins'" />
                      <span>{{ lang === 'ar' ? 'تكبير محتوى PDF تلقائياً (إزالة الفراغات)' : 'Auto-fit PDF content (trim blank margins)' }}</span>
                    </label>
                  </div>
                  </div>

                  <!-- Actions -->
                  <div class="flex items-center gap-1 shrink-0">
                    <input
                      type="file"
                      accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.bmp"
                      @change="(e) => onFileChange(e, index)"
                      class="hidden"
                      :id="'file-' + index"
                    />
                    <label
                      :for="'file-' + index"
                      class="w-9 h-9 flex items-center justify-center text-slate-500 hover:text-primary-600 hover:bg-primary-50 rounded-lg cursor-pointer transition-all"
                      :title="t('change') || 'Change'"
                    >
                      <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182" />
                      </svg>
                    </label>
                    <button
                      type="button"
                      @click="removeAttachment(index)"
                      class="w-9 h-9 flex items-center justify-center text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-all"
                    >
                      <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                      </svg>
                    </button>
                  </div>
                </div>
              </div>

              <!-- Empty state (when no uploads and no existing) -->
              <div v-if="attachments.length === 0 && existingAttachments.length === 0" class="text-center py-12">
                <div class="w-16 h-16 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto mb-4">
                  <svg class="w-8 h-8 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13" />
                  </svg>
                </div>
                <p class="text-sm font-medium text-slate-400">{{ t("no_attachments") }}</p>
                <p class="text-xs text-slate-300 mt-1">{{ t("add") || "Add" }} {{ t("attachments") }}</p>
              </div>
            </div>
          </div>

          <!-- ===== General Comment ===== -->
          <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="flex items-center gap-3 px-6 py-4 border-b border-slate-100">
              <div class="w-9 h-9 rounded-lg bg-amber-100 flex items-center justify-center">
                <svg class="w-5 h-5 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 01.865-.501 48.172 48.172 0 003.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z" />
                </svg>
              </div>
              <h3 class="text-sm font-bold text-slate-800">{{ t("resultComment") }}</h3>
            </div>
            <div class="p-5">
              <textarea
                v-model="updateResultRecord.notes"
                rows="5"
                class="w-full px-4 py-3 text-sm border border-slate-200 rounded-xl focus:ring-2 focus:ring-primary-500 focus:border-primary-500 outline-none resize-none transition-all bg-slate-50/50 focus:bg-white"
                :placeholder="t('enter_general_comment')"
              ></textarea>
            </div>
          </div>
        </div>

          </div>
          <!-- End: Content (col-9) -->
        </div>
        <!-- End: Section nav + Content grid -->

      </div>
    </template>

    <!-- Print/Download/WhatsApp modal + hidden print-result template -->
    <printSelectModal
      v-model="printSelectVisible"
      :can-share="authStore.havePermission('invoices send whatsapp')"
      :has-background="!!reportBackground"
      :busy="reportActionBusy"
      @execute="handlePrintSelection"
    />
    <printResult ref="printResultRef" />
    <pationtHistoryModal />
  </div>
</template>

<script setup>
import { showsUnit, showsReferenceRange, resultFieldColumns, visibleTemplateFields } from '@/utils/testFieldVisibility';

import ResultCommentEditor from "@/components/ResultCommentEditor.vue";
import { validateReportAttachment, attachmentPrintLayout } from "@/utils/reportAttachments";
import CbcResultEditor from "@/components/CbcResultEditor.vue";
import { orderedInvoiceItems } from "@/utils/invoiceSelectionOrder";
import { evaluateReportFormulas, reportFormulaValue, formulaResultHint, formulaDefinitions, formulaApproved, formulaKey, isFormulaTarget, findFormulaTest } from '@/utils/reportFormulas';
import { selectReportItems } from "@/utils/reportItemSelection";
import { useFastReportPrint } from '@/composables/useFastReportPrint';
import { executeReportAction, reportActionStatusError } from "@/utils/executeReportAction";
import ReportActionStatus from "@/components/ReportActionStatus.vue";
import { downloadMedicalReportFile } from "@/utils/medicalReportOutput";

import { messageTemplate } from '@/utils/labDocuments';
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { useTemplatesStore } from "@/store/modules/template";
import { useinvoicesStore } from "@/store/modules/invoices";
import { useresultStatusStore } from "@/store/modules/result-status";
import { usePatientsStore } from "@/store/modules/patients";
import { useLabSettingsStore } from "@/store/modules/labSettings";
import { useAuthStore } from "@/store/modules/auth";
import { t, sanitizeHtml, showAlertWithConfirm } from "@/utils/helper";
import { $http } from "@/plugins/axios";
import { useToast } from "@/composables/useToast";
import { usePrint } from "@/composables/usePrint";
import printResult from "./componentes/print_Result.vue";
import printSelectModal from "./componentes/printSelectModal.vue";
import pationtHistoryModal from "./componentes/pationtHistory_modal.vue";
import ResultHistoryTable from '@/components/ResultHistoryTable.vue';
import { resultHistoryRows } from '@/utils/resultHistory';
import { useManualResults } from "./useManualResults";
import DeviceSelect from "./componentes/DeviceSelect.vue";
import PreviousResult from "./componentes/PreviousResult.vue";
import ResultTrends from '@/components/ResultTrends.vue';

const route = useRoute();
const router = useRouter();
const toast = useToast();

const templatesStore = useTemplatesStore();
const invoicesStore = useinvoicesStore();
const resultStatusStore = useresultStatusStore();
const patientsStore = usePatientsStore();
const labSettingsStore = useLabSettingsStore();
const authStore = useAuthStore();

const { templates } = storeToRefs(templatesStore);
const { resultStatus } = storeToRefs(resultStatusStore);
const { updateResultRecord, testsComment, cultursComment, printRecord } = storeToRefs(invoicesStore);

const { printWithIframe, printStyles } = usePrint();
const reportBackground = computed(() => labSettingsStore.settings.report_background || "");

// The quick-entry table includes regular tests from invoices, packages and groups.
// Template tests keep their detailed HTML editors in their respective sections.
const orderedResultItems = computed(() => orderedInvoiceItems(updateResultRecord.value || {}));
const allTabTests = computed(() => orderedResultItems.value.flatMap(({ field, item, index }) => {
  if (field === 'tests') return !item.is_special_test && !isCustomTemplateTest(item) ? [item] : [];
  if (field === 'packages') return packageVisibleTests(item).filter(t => !isPkgGroupFormulaTarget(item, t, index));
  if (field === 'test_groups') return groupVisibleTests(item);
  return [];
}));
const openOrderedResult = ({ field, index }) => {
  activeSection.value = field;
  if (field === 'tests') activeTestTab.value = index;
  if (field === 'cultures') activeCultureTab.value = index;
  if (field === 'test_groups') activeTestGroupTab.value = index;
  if (field === 'packages') activePackageTab.value = index;
};
const quickTestSource = (item) => {
  const record = updateResultRecord.value || {};
  const packageIndex = (record.packages || []).findIndex(pkg => (pkg.tests || []).includes(item));
  if (packageIndex >= 0) return { section: "packages", index: packageIndex, label: `باقة: ${record.packages[packageIndex].name || record.packages[packageIndex].package_name || "—"}` };
  const groupIndex = (record.test_groups || []).findIndex(group => (group.tests || []).includes(item));
  if (groupIndex >= 0) return { section: "test_groups", index: groupIndex, label: `كروب: ${record.test_groups[groupIndex].group_name || "—"}` };
  return null;
};
const quickResultChanged = (item) => {
  autoDetectStatus(item);
};
const openQuickTest = (item) => {
  const source = quickTestSource(item);
  if (source?.section === "packages") {
    activeSection.value = "packages";
    activePackageTab.value = source.index;
  } else if (source?.section === "test_groups") {
    activeSection.value = "test_groups";
    activeTestGroupTab.value = source.index;
  } else {
    activeTestTab.value = updateResultRecord.value.tests.indexOf(item);
  }
};
const testSearch = ref("");
const quickFields = computed(() => resultFieldColumns(allTabTests.value,
  allTabTests.value.some(item => !!quickTestSource(item))));
const quickColumnWidths = computed(() => {
  const weights = [21, 18, 17, ...(quickFields.value.show_reference_range ? [18] : []), ...(quickFields.value.show_unit ? [10] : []), 16];
  const total = weights.reduce((a, b) => a + b, 0);
  return weights.map(width => width * 100 / total);
});
const filteredAllTabTests = computed(() => allTabTests.value
  .map((item, index) => ({ item, index }))
  .filter(({ item }) => !testSearch.value.trim() || `${item.name || ''} ${item.shortcut || ''}`.toLocaleLowerCase().includes(testSearch.value.trim().toLocaleLowerCase())));
const resultItems = computed(() => {
  const record = updateResultRecord.value || {};
  return [
    ...(record.tests || []), ...(record.cultures || []),
    ...(record.packages || []).flatMap(pkg => [...(pkg.tests || []), ...(pkg.cultures || [])]),
    ...(record.test_groups || []).flatMap(group => [...(group.tests || []), ...(group.cultures || [])]),
  ];
});
const completedCount = computed(() => {
  const record = updateResultRecord.value || {};
  let count = [...(record.tests || []), ...(record.cultures || [])].filter(t => formulaApproved(t.is_done)).length;
  for (const parent of [...(record.packages || []), ...(record.test_groups || [])]) {
    const results = evaluateReportFormulas(parent);
    for (const test of parent.tests || []) {
      const f = formulaDefinitions(parent).find(f => isFormulaTarget({ formula: [f] }, test));
      if (f ? results[formulaKey(f.name)]?.complete : formulaApproved(test.is_done)) count++;
    }
    count += (parent.cultures || []).filter(t => formulaApproved(t.is_done)).length;
  }
  return count;
});
const completionPercent = computed(() => resultItems.value.length ? Math.round(100 * completedCount.value / resultItems.value.length) : 0);
const previousResults = ref({});
const previousLoading = ref(false);
const previousError = ref(false);
const previousEntry = (type, item) => {
  const id = item?.[type === 'test' ? 'test_id_fk' : 'culture_id_fk'] || item?.id;
  const key = `${type}_${id || String(item?.name || '').trim().toLowerCase()}`;
  return previousResults.value[key] || null;
};
const previousLabel = (type, item) => ({ entry: previousEntry(type, item), loading: previousLoading.value, error: previousError.value });
const previousTemplateFields = (test) => (test?.sub_tests || []).map(sub => ({ name: sub.name, ...previousLabel('test', test) }));
const loadPreviousResults = async (invoiceId) => {
  previousLoading.value = true;
  previousError.value = false;
  try {
    const { data } = await $http.get(`/invoices/${invoiceId}/previous-results`);
    previousResults.value = data || {};
  } catch {
    previousError.value = true;
  } finally {
    previousLoading.value = false;
  }
};

// Print/Download/WhatsApp state — mirrors medical_reports/index.vue
const printResultRef = ref(null);
const printSelectVisible = ref(false);
const downloadInProgress = ref(false);
const reportActionBusy = ref(false);

const lang = computed(() => localStorage.getItem("locale") || "ar");
const isLoading = ref(true);

// ===== Auto-save (debounced, silent) =====
const autoSaveReady = ref(false); // gate: don't save during initial load
const autoSaveState = ref("idle"); // idle | saving | saved | error
const savingTestRow = ref(null);
let autoSaveTimer = null;
let autoSaveInFlight = false;
let autoSavePending = false;
let autoSaveDirty = false; // unsaved change exists
let reconcilingAttachments = false;

// Mirror attachment state (existing URLs + newly-picked Files) onto the record
// so auto-save persists adds AND removals. Returns true if new Files are queued.
const syncAttachmentsToRecord = () => {
  for (const item of attachments.value) {
    if (item.file instanceof File) item.upload_id ||= crypto.randomUUID();
  }
  const newFiles = attachments.value
    .filter((item) => item.file instanceof File)
    .map((item) => ({ name: item.name || '', file: item.file, upload_id: item.upload_id,
      ...attachmentPrintLayout(item) }));
  updateResultRecord.value.attachments = [...existingAttachments.value, ...newFiles];
  return newFiles.length > 0;
};

const runAutoSave = async () => {
  if (autoSaveInFlight) { autoSavePending = true; return; }
  autoSaveInFlight = true;
  autoSaveDirty = false;
  autoSaveState.value = "saving";
  try {
    syncAttachmentsToRecord();
    const submitted = attachments.value.filter(a => a.file instanceof File)
      .map(row => ({row, file: row.file, upload_id: row.upload_id}));
    const data = await invoicesStore.autoSaveResult();
    // Acknowledge only the files submitted in this request. Keep files and names
    // selected while it was in flight, and never replace unsaved test results.
    reconcilingAttachments = true;
    const saved = data?.attachments || [];
    existingAttachments.value = existingAttachments.value.map(item => ({
      ...(saved.find(a => a.file === item.file) || item), name: item.name,
      ...attachmentPrintLayout(item),
    }));
    for (const item of submitted) {
      const uploaded = saved.find(a => a.file === data?.attachment_uploads?.[item.upload_id]);
      if (!uploaded) throw new Error('Attachment upload was not acknowledged');
      if (attachments.value.includes(item.row) && item.row.file === item.file) {
        const existingIndex = existingAttachments.value.findIndex(a => a.file === uploaded.file);
        const acknowledged = {...uploaded, name: item.row.name || '', ...attachmentPrintLayout(item.row)};
        if (existingIndex >= 0) existingAttachments.value[existingIndex] = acknowledged;
        else existingAttachments.value.push(acknowledged);
        attachments.value = attachments.value.filter(a => a !== item.row);
      } else autoSaveDirty = true; // removed/replaced while uploading: reconcile on next save
    }
    if (!attachments.value.length) attachments.value = [{name: '', file: null, ...attachmentPrintLayout()}];
    syncAttachmentsToRecord();
    await nextTick();
    reconcilingAttachments = false;
    autoSaveState.value = "saved";
    return true;
  } catch {
    autoSaveState.value = "error";
    autoSaveDirty = true; // retry on next change / unmount
    return false;
  } finally {
    reconcilingAttachments = false;
    autoSaveInFlight = false;
    if (autoSavePending || (autoSaveDirty && autoSaveState.value !== "error")) {
      autoSavePending = false;
      scheduleAutoSave();
    }
  }
};

const manual = useManualResults(updateResultRecord, async () => {
  clearTimeout(autoSaveTimer);
  while (autoSaveInFlight) await new Promise(resolve => setTimeout(resolve, 80));
  while (autoSaveDirty) {
    clearTimeout(autoSaveTimer);
    if (!(await runAutoSave())) throw Error("تعذر حفظ التعديلات اليدوية، راجع الفاتورة.");
  }
  clearTimeout(autoSaveTimer);
}, () => {
  autoSaveReady.value = false;
  autoSaveDirty = false;
  window.location.reload();
}, () => autoSaveReady.value && !autoSaveDirty && !autoSaveInFlight && !autoSavePending && !savingTestRow.value
  && !document.querySelector("input:focus, textarea:focus, select:focus, [contenteditable]:focus, [role=dialog]"));
const {selected: deviceDraft, review: deviceReview, confirmed: deviceChecked, busy: deviceBusy,
  alerts: deviceAlerts, heldPanels, unmapped: deviceUnmapped, error: deviceError} = manual;

const saveTestRow = async (item) => {
  if (deviceDraft.value.length) return manual.show();
  if (savingTestRow.value) return;
  savingTestRow.value = item;
  item.is_done = true;
  clearTimeout(autoSaveTimer);
  // An older autosave may already be sending the previous value.
  while (autoSaveInFlight) {
    await new Promise(resolve => setTimeout(resolve, 80));
  }
  const saved = await runAutoSave();
  if (saved) toast.success("تم حفظ النتيجة");
  else toast.error("تعذر حفظ النتيجة، حاول مرة أخرى");
  savingTestRow.value = null;
};

const scheduleAutoSave = () => {
  if (!autoSaveReady.value) return;
  autoSaveDirty = true;
  clearTimeout(autoSaveTimer);
  autoSaveState.value = "saving";
  autoSaveTimer = setTimeout(runAutoSave, 1200);
};

const openPatientEdit = () => {
  const pid = updateResultRecord.value?.patient?.id;
  if (!pid) return;
  router.push({ path: "/patients", query: { edit: pid } });
};

const openPatientMedicalHistory = () => {
  const pid = updateResultRecord.value?.patient?.id;
  if (!pid) return;
  router.push({ path: "/medical_reports", query: { patient_id: pid } });
};

const openPatientHistory = async () => {
  const pid = updateResultRecord.value?.patient?.id;
  if (!pid) return;
  try {
    await invoicesStore.patientHistory(pid);
    invoicesStore.pationtHistoryDialog = true;
  } catch (e) {
    toast.error(t("error") || "Error");
  }
};

const invoiceEditOpening = ref(false);
const openInvoiceEdit = async () => {
  if (deviceDraft.value.length) return manual.show();
  const iid = updateResultRecord.value?.id || route.params.id;
  if (!iid || invoiceEditOpening.value) return;
  invoiceEditOpening.value = true;
  try {
    // Let result watchers mark the last input dirty, then finish saving before
    // the invoice editor fetches its snapshot. Unmount saves are not awaited.
    await nextTick();
    clearTimeout(autoSaveTimer);
    while (autoSaveInFlight) await new Promise(resolve => setTimeout(resolve, 80));
    while (autoSaveDirty) {
      clearTimeout(autoSaveTimer);
      if (!(await runAutoSave())) throw new Error('تعذر حفظ النتائج. حاول مرة أخرى قبل إضافة التحاليل.');
    }
    clearTimeout(autoSaveTimer);
    await router.push({ name: "invoices-edit", params: { id: iid }, query: { return: "update-result" } });
  } catch (error) {
    toast.error(error.message || 'تعذر فتح تعديل الفاتورة');
  } finally {
    invoiceEditOpening.value = false;
  }
};

const patientSearch = ref("");
const patientSearchResults = ref([]);
const patientSearchOpen = ref(false);
const patientSearchLoading = ref(false);
let patientSearchTimer = null;

const fetchPatients = async (q) => {
  patientSearchLoading.value = true;
  try {
    const { data } = await $http.post("/patients/search-name", { name: q || " " });
    patientSearchResults.value = Array.isArray(data) ? data : [];
    patientSearchOpen.value = true;
  } catch (e) {
    patientSearchResults.value = [];
  } finally {
    patientSearchLoading.value = false;
  }
};

const onPatientSearchInput = () => {
  clearTimeout(patientSearchTimer);
  const q = patientSearch.value?.trim();
  patientSearchTimer = setTimeout(() => fetchPatients(q), 300);
};

const onPatientSearchFocus = () => {
  if (patientSearchResults.value.length) {
    patientSearchOpen.value = true;
  } else {
    fetchPatients("");
  }
};

const selectPatientFromSearch = async (p) => {
  if (!p?.id) return;
  patientSearchOpen.value = false;
  const confirm = await showAlertWithConfirm(
    t("switch_patient") || "Switch patient?",
    `${t("AlertWithConfirm") || ""} ${p.name || ""}`.trim(),
    t("ok"),
    t("cancel")
  );
  if (!confirm?.value) return;
  patientSearch.value = "";
  try {
    await invoicesStore.patient_medical_records(p.id);
    const list = invoicesStore.invoices || [];
    const latest = list[0];
    if (!latest?.id) {
      toast.warning(t("no_records_found") || "No reports found");
      return;
    }
    if (String(latest.id) === String(route.params.id)) {
      window.location.reload();
      return;
    }
    window.location.href = `${import.meta.env.BASE_URL}medical_reports/update-result/${latest.id}`;
  } catch (e) {
    toast.error(t("error_occurred") || "Error");
  }
};

const openAddPatient = () => {
  router.push({ path: "/patients", query: { create: 1 } });
};

const openTestEdit = (item) => {
  const tid = item?.test_id_fk || item?.id;
  if (!tid) return;
  const invoiceId = updateResultRecord.value?.id || route.params.id;
  router.push({ path: "/tests", query: { edit: tid, return: "update-result", return_id: invoiceId } });
};

const addInvoiceForPatient = () => {
  const p = updateResultRecord.value?.patient;
  if (!p?.id) return;
  // Seed patientsStore.responseData so /invoices/create sees the existing patient as picked
  patientsStore.responseData = {
    id: p.id,
    name: p.name,
    code: p.code,
    phone: p.phone,
    email: p.email,
    address: p.address,
    gender: p.gender,
    gender_type_id_fk: p.gender_type_id_fk,
    title: p.title,
    title_id_fk: p.title_id_fk,
    age: p.age,
    age_unit_id_fk: p.age_unit_id_fk,
    dob: p.dob,
    national_id_no: p.national_id_no,
    passport_no: p.passport_no,
    image: p.image,
  };
  router.push({ path: "/invoices/create", query: { patient_id: p.id, return: "update-result", return_id: updateResultRecord.value?.id || route.params.id } });
};

// Local state
const existingAttachments = ref([]);
const attachments = ref([{ name: "", file: null, ...attachmentPrintLayout() }]);
const showAttributes = ref([]);
const selectedTemplate = ref(null);
const activeTestTab = ref("all");
const activePackageTab = ref(0);
const activeTestGroupTab = ref(0);
const activeCultureTab = ref(0);
const activeSection = ref('tests');

// Methods
const getFilteredRanges = (referenceRanges) => {
  const patientDetails = updateResultRecord.value?.patient;
  if (!patientDetails || !referenceRanges) return [];

  const convertToDays = (age, unit) => {
    switch (unit) {
      case "Days":
        return age;
      case "Months":
        return age * 30;
      case "Years":
        return age * 365;
      default:
        return age;
    }
  };

  const patientAgeInDays = convertToDays(patientDetails.age, patientDetails.age_unit);

  return referenceRanges.filter((range) => {
    const rangeGender = range.gender?.toLowerCase();
    const isGenderMatch = !rangeGender || rangeGender === "both" || rangeGender === patientDetails.gender?.toLowerCase();
    if (range.age_from == null && range.age_to == null) return isGenderMatch;
    const rangeAgeFromInDays = convertToDays(range.age_from ?? 0, range.age_unit);
    const rangeAgeToInDays = convertToDays(range.age_to ?? 999, range.age_unit);
    const isAgeMatch = patientAgeInDays >= rangeAgeFromInDays && patientAgeInDays <= rangeAgeToInDays;
    return isGenderMatch && isAgeMatch;
  });
};

// Ranges to SHOW next to a result input: patient-matched (age/gender) first,
// all ranges only when nothing matches. Mirrors autoDetectStatus's fallback —
// without this, tests with many ranges (e.g. per-age "Critical high" rows)
// dump every range into the row and blow up the layout.
const displayRanges = (t) => {
  const filtered = getFilteredRanges(t?.test_reference_ranges);
  return filtered?.length ? filtered : (t?.test_reference_ranges || []);
};

// Auto-detect result status based on result value vs reference ranges
// Status IDs: 1=high, 2=normal, 3=abnormal, 4=low, 5=ask doctor
// Formula values are derived reactively on load, edits, and approval changes.
// This does not mark an ordinary analysis as approved or save on page opening.
const formulaValue = (parent, f) => reportFormulaValue(parent, f);
const formulaHint = (parent, f) => formulaResultHint(parent, f);

const confirmAndNext = async (item, index) => {
  if (item) item.is_done = true;
  await nextTick();
  const visible = filteredAllTabTests.value.map(row => row.index);
  const position = visible.indexOf(index);
  const next = visible[(position + 1) % visible.length];
  if (next === undefined) return;
  const sel = `[data-test-row="${next}"]`;
  const el = document.querySelector(sel);
  if (el) {
    el.focus();
    if (typeof el.select === "function") el.select();
  }
};

// Visible (row-rendered) tests inside a group — excludes custom HTML-template
// tests and formula targets, matching the v-for in the group rows table.
const groupVisibleTests = (group) =>
  (group?.tests || []).filter((t) => !(t.sub_tests?.length > 0 && t.content?.html) && !isFormulaTarget(group, t));

// Same split for packages: custom (is_special_test) tests render their own HTML
// template, everything else renders as a normal result row.
// Colour configured per option in /tests (sub_test.option_colors). Applies to the
// selected option; a multi-select whose picks disagree gets no colour, so we never
// imply a single colour for mixed values.
const subOptionColor = (sub, rawValue) => {
  const map = sub?.option_colors;
  if (!map || !rawValue) return null;
  const picks = String(rawValue).split(", ").filter(Boolean);
  const colors = [...new Set(picks.map((v) => map[v]).filter(Boolean))];
  return colors.length === 1 ? colors[0] : null;
};

const isCustomTemplateTest = (t) => t?.sub_tests?.length > 0 && !!t?.content?.html;

// Formula sections are derived from the current package. Evaluation uses all
// package inputs and definitions, including dependencies in an attached group.
const pkgGroupSections = computed(() => (updateResultRecord.value?.packages || []).map((pkg) => {
    const byGroup = new Map();
    (pkg.tests || []).forEach((t) => {
      const g = t.test_group_name;
      if (!g) return;
      if (isFormulaTarget(pkg, t)) return; // computed by the package itself
      const key = t.test_group_id_fk ?? `name:${g}`;
      if (!byGroup.has(key)) byGroup.set(key, { key, group_name: g });
    });
    return [...byGroup.values()]
      .map((entry) => {
        const meta =
          (pkg.test_groups || []).find((g) => (g.test_group_id_fk ?? `name:${g.group_name || g.name}`) === entry.key) ||
          (pkg.test_groups || []).find((g) => (g.group_name || g.name) === entry.group_name);
        return {
          group_name: entry.group_name,
          formula: Array.isArray(meta?.formula) ? meta.formula : [],
          // Whole package, so a formula operand that is also a package member
          // (deduped out of the tagged set) still resolves.
          tests: pkg.tests || [],
          calculation_formulas: formulaDefinitions(pkg),
        };
      })
      .filter((sec) => sec.formula.length);
  })
);

// A test computed by its own group's formula is not entered by hand — same rule
// standalone groups already follow via groupVisibleTests.
const isPkgGroupFormulaTarget = (pkg, t, pIndex) =>
  (pkgGroupSections.value[pIndex] || []).some((sec) => isFormulaTarget(sec, t));

const packageVisibleTests = (pkg) =>
  (pkg?.tests || []).filter((t) => !isCustomTemplateTest(t) && !isFormulaTarget(pkg, t));
const packageTemplateTests = (pkg) => (pkg?.tests || []).filter((t) => isCustomTemplateTest(t));

// Enter on a group row: mark done + focus the NEXT test's result control.
// DOM-relative: walk from the current row container to the next row (wraps to
// first), then focus that row's result input/select — never the status select.
// Enter inside a PACKAGE row: mark done + focus the next row's result control.
// DOM-relative like the test-group version, so it is unaffected by how the rows
// are filtered (group captions, formula targets, custom tests) and wraps around.
const confirmAndNextPackage = async (test, ev) => {
  if (test) test.is_done = true;
  await nextTick();
  const row = ev?.target?.closest("[data-pkg-test-row]");
  if (!row) return;
  let next = row.nextElementSibling;
  while (next && !next.hasAttribute("data-pkg-test-row")) next = next.nextElementSibling;
  if (!next) {
    const rows = row.parentElement?.querySelectorAll("[data-pkg-test-row]");
    next = rows && rows.length ? rows[0] : null;
  }
  const ctrl = next?.querySelector("[data-pkg-row]");
  if (ctrl) {
    ctrl.focus();
    if (typeof ctrl.select === "function") ctrl.select();
  }
};

const confirmAndNextGroup = async (test, ev) => {
  if (test) test.is_done = true;
  await nextTick();
  const row = ev?.target?.closest("[data-tg-test-row]");
  if (!row) return;
  let next = row.nextElementSibling;
  while (next && !next.hasAttribute("data-tg-test-row")) next = next.nextElementSibling;
  if (!next) {
    const rows = row.parentElement?.querySelectorAll("[data-tg-test-row]");
    next = rows && rows.length ? rows[0] : null;
  }
  const ctrl = next?.querySelector("[data-tg-row]");
  if (ctrl) {
    ctrl.focus();
    if (typeof ctrl.select === "function") ctrl.select();
  }
};

const autoDetectStatus = (item) => {
  if (!item) return;
  const raw = item.result;
  if (raw == null || String(raw).trim() === "") return;
  const val = parseFloat(String(raw).trim());
  if (isNaN(val)) return;

  let ranges = getFilteredRanges(item.test_reference_ranges);
  // Fallback to all ranges if no patient-specific match
  if (!ranges?.length) ranges = item.test_reference_ranges || [];
  if (!ranges.length) return;

  // Find the first range with numeric from/to (handle string numbers too)
  const range = ranges.find(r => {
    const f = r?.from, tt = r?.to;
    return f != null && tt != null && f !== "" && tt !== "" && !isNaN(parseFloat(f)) && !isNaN(parseFloat(tt));
  });
  if (!range) return;

  const from = parseFloat(range.from);
  const to = parseFloat(range.to);

  if (val < from) {
    item.result_status_id_fk = 4; // low
  } else if (val > to) {
    item.result_status_id_fk = 1; // high
  } else {
    item.result_status_id_fk = 2; // normal
  }
};

const addAttachment = () => {
  attachments.value.push({ name: "", file: null, ...attachmentPrintLayout() });
};

const removeAttachment = (index) => {
  attachments.value.splice(index, 1);
};

const removeExistingAttachment = (index) => {
  existingAttachments.value.splice(index, 1);
};

const toggleAttributes = (index) => {
  showAttributes.value[index] = !showAttributes.value[index];
};

const onFileChange = async (event, index) => {
  const file = event.target.files?.[0];
  const row = attachments.value[index];
  if (file) {
    if (file.size > 10 * 1024 * 1024) {
      toast.error('حجم الملف يجب أن لا يتجاوز 10 ميغابايت.');
      event.target.value = '';
      return;
    }
    try {
      await validateReportAttachment(file);
    } catch (error) {
      if (event.target.files?.[0] === file) {
        toast.error(error.message);
        event.target.value = '';
      }
      return;
    }
    // A different file may have been selected or the row removed during validation.
    if (!attachments.value.includes(row) || event.target.files?.[0] !== file) return;
    row.file = file;
    row.upload_id = crypto.randomUUID();
  }
};

const getFileExtension = (filename) => {
  if (!filename) return "FILE";
  const ext = String(filename).split(".").pop()?.toLowerCase();
  return ext && ext.length <= 5 ? ext : "FILE";
};

const getFileColor = (filename) => {
  const ext = getFileExtension(filename);
  const map = {
    pdf: { bg: "bg-red-100", text: "text-red-600" },
    doc: { bg: "bg-blue-100", text: "text-blue-600" },
    docx: { bg: "bg-blue-100", text: "text-blue-600" },
    xls: { bg: "bg-emerald-100", text: "text-emerald-600" },
    xlsx: { bg: "bg-emerald-100", text: "text-emerald-600" },
    csv: { bg: "bg-emerald-100", text: "text-emerald-600" },
    png: { bg: "bg-purple-100", text: "text-purple-600" },
    jpg: { bg: "bg-purple-100", text: "text-purple-600" },
    jpeg: { bg: "bg-purple-100", text: "text-purple-600" },
    gif: { bg: "bg-purple-100", text: "text-purple-600" },
    svg: { bg: "bg-pink-100", text: "text-pink-600" },
    zip: { bg: "bg-amber-100", text: "text-amber-600" },
    rar: { bg: "bg-amber-100", text: "text-amber-600" },
    txt: { bg: "bg-slate-100", text: "text-slate-600" },
  };
  return map[ext] || { bg: "bg-slate-100", text: "text-slate-500" };
};

const formatFileSize = (bytes) => {
  if (!bytes) return "";
  if (bytes < 1024) return bytes + " B";
  if (bytes < 1048576) return (bytes / 1024).toFixed(1) + " KB";
  return (bytes / 1048576).toFixed(1) + " MB";
};

// Renders a custom (is_special_test) template inside a CONTAINER — either a
// test group or a package. `kind` selects which updateResultRecord array the
// entered sub_test values are written back to, so packages reuse this verbatim.
// Rendered custom-template markup, cached per container+test and NOT rebuilt
// while the page is open. v-html replaces the whole block whenever this string
// changes, which destroys the very input the tech is typing into — autosave
// flips a reactive flag on every keystroke, so every keystroke forced a
// re-render and the string embedded the just-typed value. The fields inside are
// bound imperatively and write straight back to the model, so frozen markup
// stays correct; a reload rebuilds it from stored values.
const templateHtmlCache = new Map();
// The section wrappers use v-if, so leaving a section and coming back rebuilds
// these nodes. Drop the cache then, so the markup is regenerated from the model
// and shows everything entered since the first render. Tab switches use v-show
// and keep their DOM, so they must NOT invalidate — the imperative state
// (multi-select display text, bound listeners) lives in those nodes.
watch(activeSection, () => templateHtmlCache.clear());

const getGroupTemplateHtml = (testData, gIdx, tIdx, kind = "test_groups") => {
  if (!testData?.content?.html) return "";
  const cacheKey = `${kind}:${gIdx}:${tIdx}:${showsUnit(testData)}:${showsReferenceRange(testData)}`;
  let cached = templateHtmlCache.get(cacheKey);
  if (cached === undefined) {
  let html = testData.content.html;
  if (Array.isArray(testData.sub_tests)) {
    testData.sub_tests.forEach((sub, index) => {
      if (!sub || sub.name == null) return;
      const escapedName = String(sub.name).replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
      const regex = new RegExp(`\\{\\{sub_test\\.${escapedName}\\.value\\}\\}`, "g");
      let rawValue = sub.value;
      if (!rawValue || rawValue === "null" || rawValue === "---") rawValue = "";
      let replacement;

      // Normalize options + coerce type (jsonb may return "4" string / opts as JSON string)
      let opts = sub.sup_test_reference_options;
      if (typeof opts === "string") {
        try { opts = JSON.parse(opts); } catch { opts = []; }
      }
      const subType = Number(sub.type);

      if (subType === 4 && Array.isArray(opts) && opts.length > 0) {
        // Keep only values that still exist as options (drop stale/removed ones like "Normal")
        const selectedValues = rawValue ? rawValue.split(", ").filter((v) => opts.includes(v)) : [];
        const displayText = selectedValues.length > 0 ? selectedValues.join(", ") : "اختر...";
        const displayColor = subOptionColor(sub, selectedValues.join(", ")) || (selectedValues.length > 0 ? "#1e293b" : "#94a3b8");
        replacement = `<div class="ms-wrap-group" data-kind="${kind}" data-gidx="${gIdx}" data-tidx="${tIdx}" data-sidx="${index}" style="display:inline-block;position:relative;min-width:140px;vertical-align:middle;">
            <div class="ms-trigger" style="display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border:1px solid #d1d5db;border-radius:8px;cursor:pointer;background:#fff;font-size:13px;color:${displayColor};min-height:34px;">
              <span class="ms-display">${displayText}</span>
              <svg style="flex-shrink:0;width:12px;height:12px;opacity:.4" viewBox="0 0 14 14" fill="currentColor"><path d="M7 10.4c-.1 0-.2 0-.3-.06a.8.8 0 01-.26-.17L1.14 4.85a.54.54 0 01.1-.53.55.55 0 01.49-.15c.19.01.37.09.5.24L7 8.47l4.75-4.72a.55.55 0 01.78.02.55.55 0 01.02.78L7.58 10.13a.8.8 0 01-.58.27z"/></svg>
            </div>
            <div class="ms-menu" style="display:none;position:absolute;top:100%;left:0;min-width:100%;z-index:50;background:#fff;border:1px solid #d1d5db;border-radius:8px;margin-top:4px;box-shadow:0 4px 12px rgba(0,0,0,.12);max-height:200px;overflow-y:auto;">
              ${opts.map(option => {
                const isChecked = selectedValues.includes(option);
                return `<label class="ms-option" style="display:flex;align-items:center;gap:8px;padding:7px 12px;cursor:pointer;font-size:13px;border-bottom:1px solid #f1f5f9;${isChecked ? 'background:#f0fdfa;' : ''}">
                  <input type="checkbox" value="${option}" ${isChecked ? "checked" : ""} style="width:15px;height:15px;accent-color:#0d9488;flex-shrink:0;" />${option}</label>`;
              }).join("")}
            </div>
          </div>`;
      } else {
        const txtColor = subOptionColor(sub, rawValue);
        replacement = `<input type="text" class="editable-field-group px-3 py-2 border border-gray-300 rounded-lg text-sm" ${txtColor ? `style="color:${txtColor};font-weight:700;"` : ""} value="${rawValue}" data-kind="${kind}" data-gidx="${gIdx}" data-tidx="${tIdx}" data-sidx="${index}" style="width:auto;min-width:80px;display:inline-block;" />`;
      }
      html = html.replace(regex, replacement);
    });
  }
    cached = sanitizeHtml(html, {
      ALLOWED_TAGS: ["p","br","span","div","strong","b","i","em","u","h1","h2","h3","h4","h5","h6","ul","ol","li","table","tr","td","th","thead","tbody","tfoot","colgroup","col","img","input","label","blockquote","pre","code","mark","sub","sup","hr","svg","path"],
      ALLOWED_ATTR: ["class","style","src","alt","href","target","width","height","colspan","rowspan","border","cellpadding","cellspacing","data-colwidth","data-cell-type","align","valign","dir","type","value","data-kind","data-gidx","data-tidx","data-sidx","data-bound","placeholder","checked","viewBox","fill","d","stroke","stroke-width"],
      ALLOW_DATA_ATTR: true
    });
    cached = visibleTemplateFields(cached, testData);
    templateHtmlCache.set(cacheKey, cached);
  }

  // Binder always runs: the section wrapper uses v-if, so switching sections
  // recreates these nodes even though the markup string is unchanged. The
  // data-bound guard keeps it from double-binding.
  nextTick(() => {
    // Text inputs
    document.querySelectorAll(".editable-field-group").forEach((input) => {
      if (input.dataset.bound) return;
      input.dataset.bound = "1";
      const eventType = input.tagName === "SELECT" ? "change" : "input";
      input.addEventListener(eventType, (e) => {
        const gi = parseInt(e.target.dataset.gidx);
        const ti = parseInt(e.target.dataset.tidx);
        const si = parseInt(e.target.dataset.sidx);
        const container = updateResultRecord.value[e.target.dataset.kind || "test_groups"]?.[gi];
        if (container?.tests?.[ti]?.sub_tests?.[si]) {
          container.tests[ti].sub_tests[si].value = e.target.value;
        }
      });
    });
    // Multi-select dropdowns
    document.querySelectorAll(".ms-wrap-group").forEach((wrap) => {
      if (wrap.dataset.bound) return;
      wrap.dataset.bound = "1";
      const trigger = wrap.querySelector(".ms-trigger");
      const menu = wrap.querySelector(".ms-menu");
      const display = wrap.querySelector(".ms-display");
      trigger.addEventListener("click", (e) => {
        e.stopPropagation();
        document.querySelectorAll(".ms-menu").forEach((m) => { if (m !== menu) m.style.display = "none"; });
        menu.style.display = menu.style.display === "none" ? "block" : "none";
      });
      menu.addEventListener("click", (e) => e.stopPropagation());
      menu.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
        cb.addEventListener("change", () => {
          const gi = parseInt(wrap.dataset.gidx);
          const ti = parseInt(wrap.dataset.tidx);
          const si = parseInt(wrap.dataset.sidx);
          const container = updateResultRecord.value[wrap.dataset.kind || "test_groups"]?.[gi];
          if (!container?.tests?.[ti]?.sub_tests?.[si]) return;
          const checked = Array.from(menu.querySelectorAll('input[type="checkbox"]:checked')).map((c) => c.value);
          container.tests[ti].sub_tests[si].value = checked.join(", ");
          display.textContent = checked.length > 0 ? checked.join(", ") : "اختر...";
          display.style.color = subOptionColor(container.tests[ti].sub_tests[si], checked.join(", ")) || (checked.length > 0 ? "#1e293b" : "#94a3b8");
        });
      });
    });
    document.addEventListener("click", () => document.querySelectorAll(".ms-menu").forEach((m) => { m.style.display = "none"; }));
  });
  return cached;
};

const loadTemplate = async () => {
  try {
    const testIdx = activeTestTab.value;
    const testData = updateResultRecord.value.tests[testIdx];
    const rawHtml = testData?.content?.html || "";
    if (!rawHtml.replace(/<[^>]+>/g, "").trim()) {
      selectedTemplate.value = null;
      return;
    }

    let templateHtml = rawHtml;

    if (Array.isArray(testData.sub_tests)) {
      testData.sub_tests.forEach((sub, index) => {
        // Skip malformed sub-tests with no name (would crash the whole template)
        if (!sub || sub.name == null) return;
        // Escape dots and spaces in field names for regex
        const escapedName = String(sub.name).replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
        const regex = new RegExp(`\\{\\{sub_test\\.${escapedName}\\.value\\}\\}`, "g");
        let replacement = "";

        // Normalize options: may arrive as array OR JSON string from DB
        let opts = sub.sup_test_reference_options;
        if (typeof opts === "string") {
          try { opts = JSON.parse(opts); } catch { opts = []; }
        }
        // Coerce type — backend/jsonb may return "4" string
        const subType = Number(sub.type);

        if (subType === 4 && Array.isArray(opts) && opts.length > 0) {
          let rawValue = sub.value;
          if (!rawValue || rawValue === "null" || rawValue === "---") rawValue = "";
          // Keep only values that still exist as options (drop stale/removed ones like "Normal")
          const selectedValues = rawValue ? rawValue.split(", ").filter((v) => opts.includes(v)) : [];
          const displayText = selectedValues.length > 0 ? selectedValues.join(", ") : "اختر...";
          const displayColor = subOptionColor(sub, selectedValues.join(", ")) || (selectedValues.length > 0 ? "#1e293b" : "#94a3b8");
          replacement = `<div class="ms-wrap" data-key="sub_tests[${index}].value" data-test-idx="${testIdx}" style="display:inline-block;position:relative;min-width:140px;vertical-align:middle;">
              <div class="ms-trigger" style="display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border:1px solid #d1d5db;border-radius:8px;cursor:pointer;background:#fff;font-size:13px;color:${displayColor};min-height:34px;">
                <span class="ms-display">${displayText}</span>
                <svg style="flex-shrink:0;width:12px;height:12px;opacity:.4" viewBox="0 0 14 14" fill="currentColor"><path d="M7 10.4c-.1 0-.2 0-.3-.06a.8.8 0 01-.26-.17L1.14 4.85a.54.54 0 01.1-.53.55.55 0 01.49-.15c.19.01.37.09.5.24L7 8.47l4.75-4.72a.55.55 0 01.78.02.55.55 0 01.02.78L7.58 10.13a.8.8 0 01-.58.27z"/></svg>
              </div>
              <div class="ms-menu" style="display:none;position:absolute;top:100%;left:0;min-width:100%;z-index:50;background:#fff;border:1px solid #d1d5db;border-radius:8px;margin-top:4px;box-shadow:0 4px 12px rgba(0,0,0,.12);max-height:200px;overflow-y:auto;">
                ${opts.map(option => {
                  const isChecked = selectedValues.includes(option);
                  return `<label class="ms-option" style="display:flex;align-items:center;gap:8px;padding:7px 12px;cursor:pointer;font-size:13px;border-bottom:1px solid #f1f5f9;${isChecked ? 'background:#f0fdfa;' : ''}">
                    <input type="checkbox" value="${option}" ${isChecked ? "checked" : ""} style="width:15px;height:15px;accent-color:#0d9488;flex-shrink:0;" />${option}</label>`;
                }).join("")}
              </div>
            </div>`;
        } else {
          const sColor = subOptionColor(sub, sub.value);
          replacement = `<input type="text" class="editable-field px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500" ${sColor ? `style="color:${sColor};font-weight:700;"` : ""} value="${sub.value || ""}" data-key="sub_tests[${index}].value" data-test-idx="${testIdx}" style="width: auto; min-width: 80px; display: inline-block;" />`;
        }

        templateHtml = templateHtml.replace(regex, replacement);
      });
    }

    // Sanitize while allowing form elements
    const sanitizedHtml = sanitizeHtml(templateHtml, {
      ALLOWED_TAGS: [
        "p", "br", "span", "div", "strong", "b", "i", "em", "u",
        "h1", "h2", "h3", "h4", "h5", "h6",
        "ul", "ol", "li", "table", "tr", "td", "th", "thead", "tbody", "tfoot", "colgroup", "col", "caption",
        "img", "input", "select", "option", "label", "blockquote", "pre", "code", "mark", "sub", "sup", "hr", "svg", "path"
      ],
      ALLOWED_ATTR: [
        "class", "style", "src", "alt", "href", "target",
        "width", "height", "colspan", "rowspan", "border", "cellpadding", "cellspacing",
        "data-colwidth", "data-cell-type", "align", "valign", "dir",
        "type", "value", "data-key", "data-test-idx", "selected", "placeholder", "multiple", "checked",
        "viewBox", "fill", "d", "stroke", "stroke-width"
      ],
      ALLOW_DATA_ATTR: true
    });
    selectedTemplate.value = `<div id="custom-table-container">${visibleTemplateFields(sanitizedHtml, testData)}</div>`;

    nextTick(() => {
      // Text/number/select fields — guard against re-binding on repeated loadTemplate() calls
      document.querySelectorAll(".editable-field").forEach((input) => {
        if (input.dataset.bound) return;
        input.dataset.bound = "1";
        const eventType = input.tagName === "SELECT" ? "change" : "input";
        input.addEventListener(eventType, (e) => {
          const key = e.target.dataset.key;
          const idx = parseInt(e.target.dataset.testIdx || "0");
          const value = e.target.value;
          const match = key.match(/sub_tests\[(\d+)\]\.(.+)/);

          if (match) {
            const subIdx = parseInt(match[1]);
            const field = match[2];
            const mainTest = updateResultRecord.value.tests[idx];
            if (mainTest && mainTest.sub_tests[subIdx]) {
              mainTest.sub_tests[subIdx][field] = value;
            }
          }
        });
      });

      // Multi-select dropdowns with checkboxes — guard so toggle doesn't bind twice
      document.querySelectorAll(".ms-wrap").forEach((wrap) => {
        if (wrap.dataset.bound) return;
        wrap.dataset.bound = "1";
        const trigger = wrap.querySelector(".ms-trigger");
        const menu = wrap.querySelector(".ms-menu");
        const display = wrap.querySelector(".ms-display");

        trigger.addEventListener("click", (e) => {
          e.stopPropagation();
          // Close other open menus
          document.querySelectorAll(".ms-menu").forEach((m) => { if (m !== menu) m.style.display = "none"; });
          // Use computed style — inline style may be empty after Vue v-html re-render
          const isHidden = menu.style.display === "none" || getComputedStyle(menu).display === "none";
          menu.style.display = isHidden ? "block" : "none";
        });

        menu.addEventListener("click", (e) => e.stopPropagation());

        menu.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
          cb.addEventListener("change", () => {
            const key = wrap.dataset.key;
            const idx = parseInt(wrap.dataset.testIdx || "0");
            const match = key.match(/sub_tests\[(\d+)\]\.(.+)/);
            if (!match) return;

            const subIdx = parseInt(match[1]);
            const field = match[2];
            const mainTest = updateResultRecord.value.tests[idx];
            if (!mainTest || !mainTest.sub_tests[subIdx]) return;

            const checked = Array.from(menu.querySelectorAll('input[type="checkbox"]:checked')).map((c) => c.value);
            mainTest.sub_tests[subIdx][field] = checked.join(", ");

            // Update display text
            display.textContent = checked.length > 0 ? checked.join(", ") : "اختر...";
            display.style.color = subOptionColor(mainTest.sub_tests[subIdx], checked.join(", ")) || (checked.length > 0 ? "#1e293b" : "#94a3b8");
          });
        });
      });

      // Close all dropdowns on outside click
      const closeMenus = () => document.querySelectorAll(".ms-menu").forEach((m) => { m.style.display = "none"; });
      document.removeEventListener("click", closeMenus);
      document.addEventListener("click", closeMenus);
    });
  } catch (error) {
    console.error("Error loading template:", error);
  }
};

const update = async () => {
  if (deviceDraft.value.length) return manual.show();
  try {
    clearTimeout(autoSaveTimer);
    while (autoSaveInFlight) await new Promise(resolve => setTimeout(resolve, 80));
    do {
      clearTimeout(autoSaveTimer);
      if (!(await runAutoSave())) throw new Error('تعذر حفظ النتائج والمرفقات. حاول مرة أخرى.');
    } while (autoSaveDirty); // include edits made while the save was in flight
    clearTimeout(autoSaveTimer);
    testsComment.value = [];
    cultursComment.value = [];
    toast.success(t("alertSuccess"));
    router.push("/medical_reports");
  } catch (error) {
    const msg = error?.response?.data?.error || error?.response?.data?.message || error.message || t("alertError");
    toast.error(msg);
  }
};

// Walk every sub_test in the loaded invoice and copy `default_value` into
// `value` when the lab tech hasn't entered a result yet. The default is
// configured per-option in /tests under "افتراضي" checkboxes for type-4
// (selection) sub-tests. Only fills empty values — never overwrites the
// tech's own input.
const applySubTestDefaults = (record) => {
  const fillForTest = (t) => {
    if (!t || !Array.isArray(t.sub_tests)) return;
    for (const sub of t.sub_tests) {
      const empty = sub.value == null || sub.value === "" || sub.value === "null" || sub.value === "---";
      if (empty && sub.default_value) {
        sub.value = sub.default_value;
      }
    }
  };
  (record?.tests || []).forEach(fillForTest);
  (record?.packages || []).forEach((p) => (p.tests || []).forEach(fillForTest));
  (record?.test_groups || []).forEach((g) => (g.tests || []).forEach(fillForTest));
};

const goBack = () => {
  if (deviceDraft.value.length && !window.confirm("مغادرة الصفحة وإلغاء الاختيارات غير المحفوظة؟")) return;
  router.push("/medical_reports");
};

// Lifecycle
const handleDocClick = () => {
  if (patientSearchOpen.value) {
    patientSearchOpen.value = false;
  }
};
onUnmounted(() => document.removeEventListener("click", handleDocClick));

onMounted(async () => {
  document.addEventListener("click", handleDocClick);
  const invoiceId = route.params.id;

  await Promise.all([
    templatesStore.GetTemplates(),
    resultStatusStore.GetresultStatus()
  ]);

  // Always fetch full invoice data from API (list data is lightweight and lacks tests/cultures/packages)
  if (invoiceId) {
    try {
      const data = await invoicesStore.GetinvoicesById(invoiceId);
      if (data) {
        updateResultRecord.value = data;
        updateResultRecord.value.package_comment = data.package_comments || "";
        updateResultRecord.value.tests_comment = Array.isArray(data.tests_comment) ? data.tests_comment.join(", ") : (data.tests_comment || "");
        updateResultRecord.value.cultures_comment = Array.isArray(data.cultures_comment) ? data.cultures_comment.join(", ") : (data.cultures_comment || "");
        // Pre-fill sub_test values with their default_value when no value
        // has been entered yet — set in the test definition under
        // /tests as "افتراضي" checkboxes per option.
        applySubTestDefaults(updateResultRecord.value);
      }
    } catch {
      router.push("/medical_reports");
      return;
    }
  }

  // Still no data — redirect back
  if (!updateResultRecord.value?.id) {
    router.push("/medical_reports");
    return;
  }

  // Load existing attachments from invoice data
  if (updateResultRecord.value.attachments?.length > 0) {
    existingAttachments.value = updateResultRecord.value.attachments.map((a) => ({ ...a, ...attachmentPrintLayout(a) }));
  }

  // Auto-select first available section
  if (updateResultRecord.value.tests?.length > 0) {
    activeSection.value = 'tests';
  } else if (updateResultRecord.value.packages?.length > 0) {
    activeSection.value = 'packages';
  } else if (updateResultRecord.value.test_groups?.length > 0) {
    activeSection.value = 'test_groups';
  } else if (updateResultRecord.value.cultures?.length > 0) {
    activeSection.value = 'cultures';
  } else {
    activeSection.value = 'extras';
  }

  // Open on all-tab when it has rows; else first test tab.
  activeTestTab.value = allTabTests.value.length ? "all" : 0;

  isLoading.value = false;
  if (invoiceId) loadPreviousResults(invoiceId);

  nextTick(() => {
    if (updateResultRecord.value.tests?.length > 0) {
      loadTemplate();
    }
    // Enable auto-save only after load + defaults are applied, so the initial
    // hydration doesn't trigger a save.
    autoSaveReady.value = true;
    manual.start();
  });
});

// Auto-save: deep-watch the editable result fields. Debounced in scheduleAutoSave.
watch(
  () => [
    updateResultRecord.value?.tests,
    updateResultRecord.value?.cultures,
    updateResultRecord.value?.packages,
    updateResultRecord.value?.test_groups,
    updateResultRecord.value?.tests_comment,
    updateResultRecord.value?.cultures_comment,
    updateResultRecord.value?.package_comment,
    updateResultRecord.value?.notes,
  ],
  () => scheduleAutoSave(),
  { deep: true }
);

// Auto-save attachments (adds + removals). Only fires on a real file pick or
// a removal — typing the name field also schedules (cheap, debounced).
watch(
  [attachments, existingAttachments],
  () => { if (!reconcilingAttachments) scheduleAutoSave(); },
  { deep: true }
);

onUnmounted(() => {
  // Flush any pending unsaved change before leaving so nothing is lost.
  clearTimeout(autoSaveTimer);
  if (autoSaveReady.value && autoSaveDirty && !autoSaveInFlight) {
    syncAttachmentsToRecord();
    invoicesStore.autoSaveResult().catch(() => {});
  }
});

watch(activeTestTab, () => {
  loadTemplate();
});

// When all-tab is empty (only custom HTML-template tests), don't leave 'all' selected.
watch(allTabTests, (list) => {
  if (!list.length && activeTestTab.value === "all") activeTestTab.value = 0;
});

// =============== Print / Download / WhatsApp actions (mirrors medical_reports/index.vue) ===============

const openReportActions = async () => {
  if (deviceDraft.value.length) return manual.show();
  const id = updateResultRecord.value?.id || route.params.id;
  if (!id || reportActionBusy.value) return;
  reportActionBusy.value = true;
  try {
    clearTimeout(autoSaveTimer);
    for (let i = 0; autoSaveInFlight && i < 100; i++) await new Promise(resolve => setTimeout(resolve, 100));
    if (autoSaveInFlight) throw new Error('Save still in progress');
    clearTimeout(autoSaveTimer);
    if (autoSaveDirty) await runAutoSave();
    if (autoSaveState.value === 'error') { toast.error('احفظ النتائج قبل تجهيز التقرير.'); return; }
    await labSettingsStore.GetSettings();
    await invoicesStore.GetinvoicesById(id);
    printSelectVisible.value = true;
  } catch {
    toast.error('تعذر تحميل التقرير. حاول مرة ثانية.');
  } finally {
    reportActionBusy.value = false;
  }
};

const downloadAsPdf = async (withBg, output = "download") => {
  if (downloadInProgress.value) return;
  downloadInProgress.value = true;
  try {
    if (!printResultRef.value?.prepareReport) throw new Error('التقرير غير جاهز. حاول مجدداً.');
    const result = await printResultRef.value.prepareReport({ withBackground: withBg });
    if (output === 'download') downloadMedicalReportFile(result);
    return result;
  } catch (error) {
    console.error("[download]", error);
    toast.error(error?.message || t("download_failed") || "Download failed");
  } finally {
    downloadInProgress.value = false;
  }
};

const executeFastPrint = useFastReportPrint();

const handlePrintSelection = async (selection) => {
  if (reportActionBusy.value || !printRecord.value) return;
  reportActionBusy.value = true;
  const previewTab = selection.action === 'preview' ? window.open('about:blank', '_blank') : null;
  const whatsappTab = ['whatsapp', 'whatsapp-download'].includes(selection.action) ? window.open('about:blank', '_blank') : null;
  const printTab = ["print", "print-download"].includes(selection.action) ? window.open("about:blank", "_blank") : null;
  const original = {
    tests: [...(printRecord.value.tests || [])], cultures: [...(printRecord.value.cultures || [])],
    packages: [...(printRecord.value.packages || [])], test_groups: [...(printRecord.value.test_groups || [])],
    suppress_report_qr: printRecord.value.suppress_report_qr, attachments: printRecord.value.attachments,
  };
  try {
    Object.assign(printRecord.value, selectReportItems(printRecord.value, selection));
    await nextTick();
    if (selection.action !== 'print-fast') await new Promise(resolve => setTimeout(resolve, 200));
    const withBg = selection.withBackground && Boolean(reportBackground.value);
    if (["print", "print-download"].includes(selection.action) && !printTab) throw new Error('اسمح بالنوافذ المنبثقة للطباعة.');
    const result = selection.action === 'print-fast'
      ? await printResultRef.value.prepareReport({ withBackground: withBg, pagesOnly: true })
      : await downloadAsPdf(withBg, "blob");
    if (!result) { printTab?.close(); previewTab?.close(); whatsappTab?.close(); return; }

    if (selection.action === 'print-fast') {
      const { statusError } = await executeFastPrint({ output: result, record: printRecord.value, store: invoicesStore });
      if (statusError) toast.error(reportActionStatusError);
    } else if (selection.action === 'preview') {
      const url = URL.createObjectURL(result.blob);
      if (previewTab) previewTab.location.href = url; else window.open(url, '_blank');
      setTimeout(() => URL.revokeObjectURL(url), 120000);
    } else {
      const { statusError } = await executeReportAction({ action: selection.action, output: result,
        record: printRecord.value, settings: labSettingsStore.settings, printTab, whatsappTab, store: invoicesStore });
      if (statusError) toast.error(reportActionStatusError);
      else if (['whatsapp', 'whatsapp-download'].includes(selection.action)) {
        toast.success('نُزّل PDF وفُتحت محادثة المريض مع رابط البوابة. أرفق الملف ثم أرسل الرسالة.');
      }
    }

    if (selection.action !== 'preview') printSelectVisible.value = false;
  } catch (error) {
    printTab?.close();
    previewTab?.close(); whatsappTab?.close();
    console.error('Report action failed:', error);
    toast.error(error?.response?.data?.message || error?.message || 'تعذر تجهيز التقرير. حاول مرة ثانية.');
  } finally {
    Object.assign(printRecord.value, original);
    reportActionBusy.value = false;
  }
};
</script>

<style scoped>
/* Sticky top bar */
.sticky {
  position: sticky;
}

/* === UI-UX Pro Max: Accessible & Ethical (WCAG AAA) === */

/* Touch targets: 44x44 min on interactive elements (mobile + a11y) */
button:not(.sr-only),
[role="button"],
input[type="text"],
input[type="number"],
input[type="email"],
input[type="tel"],
select,
textarea {
  min-height: 44px;
}

/* Override: chip/comment-pill buttons stay compact */
button.text-xs {
  min-height: 0;
}

/* Stronger focus rings — 4px + offset for keyboard nav (Pro Max spec) */
button:focus-visible,
[role="button"]:focus-visible,
a:focus-visible {
  outline: none;
  box-shadow: 0 0 0 4px rgba(13, 148, 136, 0.25);
  border-radius: 0.5rem;
}

input:focus-visible,
select:focus-visible,
textarea:focus-visible {
  outline: none;
}

/* Cursor on all interactive elements */
button:not(:disabled),
[role="button"]:not([aria-disabled="true"]),
label[for],
.cursor-pointer {
  cursor: pointer;
}

button:disabled,
[aria-disabled="true"] {
  cursor: not-allowed;
}

/* Respect prefers-reduced-motion (Pro Max critical rule) */
@media (prefers-reduced-motion: reduce) {
  *,
  *::before,
  *::after {
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important;
    scroll-behavior: auto !important;
  }
  .animate-ping,
  .animate-spin,
  .animate-pulse {
    animation: none !important;
  }
}

/* Body text 16px floor on mobile (Pro Max readable-font-size rule) */
@media (max-width: 640px) {
  input,
  select,
  textarea {
    font-size: 16px; /* prevents iOS zoom + readable */
  }
}

/* Smooth tab transitions in spec window 150-300ms */
button[type="button"] {
  transition-duration: 200ms;
}
</style>
