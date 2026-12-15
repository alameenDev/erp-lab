// Existing published plans, shared by the price cards and trial request.
import { tr } from './locale'

export const plans = [
  {
    name: tr("الأساسية", "Basic", "بنەڕەتی"),
    users: tr("مستخدم واحد", "1 user", "1 بەکارهێنەر"),
    month: '10,000', year: '100,000',
    features: [
      tr("إدارة المرضى", "Patient management", "بەڕێوەبردنی نەخۆشەکان"),
      tr("معالجة الفحوصات", "Test processing", "پرۆسێسکردنی تاقیکردنەوەکان"),
      tr("تقارير أساسية", "Basic reports", "ڕاپۆرتی بنەڕەتی"),
      tr("دعم بالبريد الإلكتروني", "Email support", "پشتیوانی بە ئیمەیل"),
    ],
  },
  {
    name: tr("القياسية", "Standard", "ستاندارد"),
    users: tr("مستخدمان", "2 users", "2 بەکارهێنەر"),
    month: '15,000', year: '150,000',
    features: [
      tr("كل مميزات الأساسية", "Everything in Basic", "هەموو تایبەتمەندییەکانی بنەڕەتی"),
      tr("فوترة ذكية", "Smart invoicing", "پسوولەی زیرەک"),
      tr("إرسال عبر واتساب", "WhatsApp delivery", "گەیاندن بە واتسئەپ"),
      tr("دعم ذو أولوية", "Priority support", "پشتیوانی ئەولەویەتدار"),
    ],
  },
  {
    name: tr("الاحترافية", "Professional", "پیشەیی"),
    users: tr("5 مستخدمين", "5 users", "5 بەکارهێنەر"),
    month: '35,000', year: '350,000',
    features: [
      tr("كل مميزات القياسية", "Everything in Standard", "هەموو تایبەتمەندییەکانی ستاندارد"),
      tr("لوحة التحليلات", "Analytics dashboard", "داشبۆردی شیکاری"),
      tr("قوالب مخصصة", "Custom templates", "داڕشتنی کەسیکراو"),
      tr("وصول API", "API access", "دەستگەیشتن بە API"),
    ],
  },
  {
    name: tr("غير محدودة", "Unlimited", "بێسنوور"),
    users: tr("مستخدمون غير محدودين", "Unlimited users", "بەکارهێنەری بێسنوور"),
    month: '75,000', year: '750,000',
    features: [
      tr("كل مميزات الاحترافية", "Everything in Professional", "هەموو تایبەتمەندییەکانی پیشەیی"),
      tr("فروع غير محدودة", "Unlimited branches", "لقی بێسنوور"),
      tr("مدير حساب مخصص", "Dedicated manager", "بەڕێوەبەری هەژماری تایبەت"),
      tr("دعم هاتفي 24/7", "24/7 phone support", "پشتیوانی تەلەفۆنی 24/7"),
    ],
  },
  {
    name: tr("المؤسسات", "Enterprise", "دامەزراوە"),
    users: tr("مخصص", "Custom", "کەسیکراو"),
    note: tr("+ 75,000 د.ع لكل فرع إضافي", "+ 75,000 IQD per additional branch", "+ 75,000 د.ع بۆ هەر لقێکی زیادە"),
    features: [
      tr("كل مميزات غير محدودة", "Everything in Unlimited", "هەموو تایبەتمەندییەکانی بێسنوور"),
      tr("تكاملات مخصصة", "Custom integrations", "تەواوکردنی کەسیکراو"),
      tr("ضمان SLA", "SLA guarantee", "گەرەنتی SLA"),
      tr("تدريب في الموقع", "On-site training", "ڕاهێنان لە شوێن"),
    ],
  },
]
