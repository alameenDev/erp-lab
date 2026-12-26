import { $http } from '@/plugins/axios';
import { messageTemplate } from '@/utils/labDocuments';
import { assertPdfBlob, downloadMedicalReportFile, reportUrlWithForm } from '@/utils/medicalReportOutput';

export const reportSentStatusError = 'فُتح الواتساب، لكن تعذر حفظ حالة الإرسال. أعد المحاولة لتحديث المؤشر.';

// The sent flag records the WhatsApp handoff, not a delivery/read receipt.
// Keep the conversation open if saving its status fails after the handoff.
export async function sendMedicalReportWhatsApp({ record, settings, output, tab, markSent, afterDownload }) {
  if (import.meta.env.VITE_DEMO_MODE) { tab?.close(); window.dispatchEvent(new CustomEvent('demo-notice', { detail: 'محاكاة واتساب: لم تُرسل رسالة. افتح بوابة المريض من دليل التدريب.' })); return { statusError: null }; }
  const checkTab = () => {
    if (!tab || tab.closed) throw new Error('اسمح بالنوافذ المنبثقة ثم أعد المحاولة.');
  };
  checkTab();
  await assertPdfBlob(output?.blob);
  const share = await prepareMedicalReportWhatsApp(record, settings, record?.lab?.name,
    { withBackground: output.withBackground });
  checkTab();
  downloadMedicalReportFile(output);
  if (afterDownload) await afterDownload();
  checkTab();
  if (globalThis.window?.digitalLabDesktop) {
    await window.digitalLabDesktop.openExternal(share.whatsappUrl);
    tab.close();
  } else {
    tab.opener = null;
    tab.location.href = share.whatsappUrl;
  }
  try {
    await markSent(record.id, output.withBackground);
    return { statusError: null };
  } catch (statusError) {
    return { statusError };
  }
}

export async function prepareMedicalReportWhatsApp(record, settings, fallbackLabName, options = {}) {
  if (import.meta.env.VITE_DEMO_MODE) throw new Error("محاكاة واتساب: الإرسال الخارجي معطل في الديمو.");
  const patientId = record?.patient?.id || record?.patient_id_fk;
  if (!patientId) throw new Error('لا يوجد مريض مرتبط بالتقرير.');
  let phone = String(record?.patient?.phone || '').replace(/\D/g, '');
  if (phone.startsWith('00')) phone = phone.slice(2);
  if (phone.startsWith('0')) phone = '964' + phone.slice(1);
  if (!phone.startsWith('964')) phone = '964' + phone;
  if (phone.length < 12 || phone.length > 15) throw new Error('رقم هاتف المريض المسجل غير صالح.');

  if (globalThis.window?.digitalLabDesktop) {
    const labName = settings?.lab_display_name || fallbackLabName || 'المختبر';
    const message = `أهلاً ${record?.patient?.name || 'المريض'}،\nنتائجك من ${labName}. سنرفق لك ملف PDF من التقرير في هذه المحادثة. نتمنى لك الصحة والعافية.`;
    return {phone, message, whatsappUrl: `https://wa.me/${phone}?text=${encodeURIComponent(message)}`};
  }
  const { data } = await $http.post('/portal/generate', { patient_id: patientId });
  if (!data?.url || !new URL(data.url).pathname.startsWith('/portal/')) throw new Error('تعذر إنشاء رابط بوابة المريض.');
  if (options.withBackground !== undefined) {
    const portal = new URL(reportUrlWithForm(data.url, options.withBackground));
    portal.searchParams.set('report', record.id);
    data.url = portal.href;
  }
  const values = {
    lab_name: settings?.lab_display_name || fallbackLabName || 'المختبر',
    patient_name: record?.patient?.name || 'المريض',
    invoice_number: record?.id || '',
    link: data.url,
    loyalty_points: data.loyalty_points,
    loyalty_tier: data.loyalty_tier,
  };
  const fallback = `عزيزي/عزيزتي ${values.patient_name}،\nنرفق لك النتائج المتاحة من تقريرك الطبي لدى ${values.lab_name}.\nيمكنك الاطلاع على النتائج الجاهزة ومتابعة الفحوصات قيد الإجراء عبر بوابة المريض:\n${data.url}\nسنرفق لك نسخة PDF من التقرير في هذه المحادثة.\nنتمنى لك دوام الصحة والعافية.`;
  let message = messageTemplate(settings?.whatsapp_result_message, values, fallback);
  if (!message.includes(data.url)) message += '\n' + data.url;
  return { phone, message, whatsappUrl: `https://wa.me/${phone}?text=${encodeURIComponent(message)}` };
}

export async function sharePatientPortal(record, settings, fallbackLabName, kind = "result") {
  if (globalThis.window?.digitalLabDesktop) throw new Error('بوابة المريض الخارجية تحتاج استضافة مستقلة. في نسخة سطح المكتب احفظ التقرير PDF وأرسله إلى المريض.');
  if (import.meta.env.VITE_DEMO_MODE) throw new Error("محاكاة واتساب: الإرسال الخارجي معطل في الديمو.");
  const patientId = record?.patient?.id || record?.patient_id_fk;
  if (!patientId) throw new Error('لا يوجد مريض مرتبط بهذه الفاتورة.');
  let phone = String(record?.patient?.phone || '').replace(/[\s()+-]/g, '');
  if (!phone) throw new Error('أضف رقم هاتف المريض أولاً.');
  if (phone.startsWith('00')) phone = phone.slice(2);
  if (phone.startsWith('0')) phone = '964' + phone.slice(1);
  if (!phone.startsWith('964')) phone = '964' + phone;
  const tab = window.open('', '_blank');
  try {
    const { data } = await $http.post('/portal/generate', { patient_id: patientId });
    if (!data?.url || !new URL(data.url).pathname.startsWith('/portal/')) throw new Error('تعذر إنشاء رابط بوابة المريض.');
    const values = { lab_name: settings?.lab_display_name || fallbackLabName || 'المختبر', patient_name: record?.patient?.name || 'المريض', invoice_number: record.id, link: data.url, loyalty_points: data.loyalty_points, loyalty_tier: data.loyalty_tier };
    const template = kind === "invoice" ? settings?.whatsapp_invoice_message : settings?.whatsapp_result_message;
    const welcome = `أهلاً ${values.patient_name}، نرحب بك في ${values.lab_name}.\nتم تسجيل فاتورتك رقم ${record.id}.\nمن بوابتك الخاصة تقدر تتابع نقاطك وفواتيرك والتحاليل قيد الإجراء والنتائج عند جاهزيتها:\n${data.url}\nنتمنى لك دوام الصحة والعافية.`;
    let message = messageTemplate(template, values, kind === "invoice" ? welcome : `أهلاً ${values.patient_name}\nبوابتك لدى ${values.lab_name} لعرض النتائج والنقاط والمكافآت:\n${data.url}`);
    if (!message.includes(data.url)) message += '\n' + data.url;
    const url = `https://wa.me/${phone}?text=${encodeURIComponent(message)}`;
    if (tab) tab.location.href = url;
    else if (!window.open(url, '_blank')) throw new Error('اسمح بالنوافذ المنبثقة ثم أعد الإرسال.');
  } catch (error) {
    tab?.close();
    throw new Error(error.response?.data?.message || error.message || 'تعذر إنشاء رابط البوابة؛ لم يتم إرسال رابط بديل.');
  }
}
