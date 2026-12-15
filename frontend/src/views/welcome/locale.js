// The application reloads on language change (same convention as the auth views).
const saved = localStorage.getItem('locale')
export const lang = ['ar', 'ku', 'en'].includes(saved) ? saved : 'ar'
export const tr = (ar, en, ku) => ({ ar, en, ku })[lang]
export const brand = tr('المختبر الرقمي', 'Digital Lab', 'لابی دیجیتاڵ')
export const sales = '+9647838334835'
export const signIn = tr('تسجيل الدخول', 'Sign in', 'چوونەژوورەوە')
export const register = tr('تسجيل مختبر جديد', 'Register a laboratory', 'تۆمارکردنی تاقیگەی نوێ')
export const trial = tr('اطلب النسخة التجريبية', 'Request a trial', 'داوای وەشانی تاقیکردنەوە بکە')
export const tour = tr('تعرّف على نظام المختبر الرقمي', 'Explore Digital Lab', 'لابی دیجیتاڵ بناسە')
export const patientAccess = tr(
  'افتح الرابط الخاص الذي أرسله لك المختبر أو امسح رمز QR المخصص لبوابتك. إذا لم يصلك الرابط، اطلبه من مختبرك.',
  'Open the private link from your lab or scan your portal QR code. Ask your lab if you need a new link.',
  'بەستەری تایبەتی تاقیگەکەت بکەرەوە یان کۆدی QR بسکێنە. ئەگەر بەستەرەکەت نییە لە تاقیگەکەت داوای بکە.'
)
export const portals = [
  // Owner login is a router alias. Distinct queries let users switch in either direction.
  { id: 'lab', icon: 'building', title: tr('المختبر والفريق', 'Lab & staff', 'تاقیگە و تیم'), to: '/login?portal=lab' },
  { id: 'owner', icon: 'chart-line', title: tr('صاحب المختبر', 'Lab owner', 'خاوەنی تاقیگە'), to: '/owner-portal/login?portal=owner' },
  { id: 'employee', icon: 'qrcode', title: tr('بصمة الموظف', 'Attendance', 'ئامادەبوون'), to: '/employee-portal/login' },
  { id: 'doctor', icon: 'heart', title: tr('الطبيب', 'Doctor', 'پزیشک'), to: '/login?portal=doctor' },
  { id: 'referral', icon: 'share-alt', title: tr('مختبر الإحالة', 'Referring lab', 'تاقیگەی نێرەر'), to: '/login?portal=referral' },
  { id: 'patient', icon: 'user', title: tr('المريض', 'Patient', 'نەخۆش') },
]
