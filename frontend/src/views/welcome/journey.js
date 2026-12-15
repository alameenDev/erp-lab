import { tr } from './locale'

// One catalogue powers discovery, search, and the tour. All examples are illustrative.
export const journey = [
  {
    id: 'setup', icon: 'sliders-h',
    title: tr('تهيئة المختبر', 'Set up the lab', 'ڕێکخستنی تاقیگە'),
    story: tr('ابدأ بهوية مختبرك. اضبط ما يظهر على الفاتورة والتقرير قبل استقبال أول مريض.',
      'Start with your identity. Set up the invoice and report before your first visit.',
      'بە ناسنامەی تاقیگەکەت دەست پێ بکە. پێش یەکەم سەردان پسوڵە و ڕاپۆرت ڕێک بخە.'),
    features: [
      tr('اسم المختبر وشعاره وتفاصيل الاتصال', 'Name, logo and contact details', 'ناو، لۆگۆ و زانیاریی پەیوەندی'),
      tr('فورمة التقرير والهوامش والترويسة', 'Letterhead, margins and report header', 'فۆڕم و پەراوێز و سەری ڕاپۆرت'),
      tr('تخصيص طابعة لكل نوع مستند على الجهاز', 'Per-device printer choices by document', 'دیاریکردنی چاپکەر بۆ هەر جۆرە بەڵگەیەک'),
      tr('حسابات المستخدمين والأدوار وصلاحيات كل إجراء', 'Staff accounts, roles and action permissions', 'هەژمار و ڕۆڵ و دەسەڵاتی کارمەندان'),
    ],
  },
  {
    id: 'tests', icon: 'list-check',
    title: tr('دليل التحاليل', 'Test catalogue', 'لیستی پشکنینەکان'),
    story: tr('جهّز تحاليلك مرة واحدة. اربط كل تحليل بعينته، واجمع الفحوصات المتكررة في باقة يختارها الاستقبال.',
      'Define each test and its specimen, then bundle frequent requests for reception.',
      'نموونەی هەر پشکنینێک دیاری بکە و پشکنینە دووبارەکان لە پاکێجێکدا کۆ بکەرەوە.'),
    features: [
      tr('تحاليل عادية ومخصصة وتصنيفات وأسئلة للمريض', 'Standard and custom tests, categories and questions', 'پشکنینی ئاسایی و تایبەت، پۆل و پرسیار'),
      tr('وحدات القياس والمدى المرجعي والتعليقات الجاهزة', 'Units, reference ranges and preset comments', 'یەکە، مەودای ئاسایی و تێبینیی ئامادە'),
      tr('ترتيب الكروبات والباقات وتحديد ظهورها للمريض', 'Ordered groups and patient-visible packages', 'ڕیزکردنی گرووپ و پیشاندانی پاکێج بۆ نەخۆش'),
      tr('المزارع والمضادات الحيوية واختبار الحساسية', 'Cultures, antibiotics and susceptibility', 'چاندن، دژەبەکتریا و هەستیاری'),
    ],
  },
  {
    id: 'patients', icon: 'users',
    title: tr('استقبال المريض', 'Patient check-in', 'پێشوازیی نەخۆش'),
    story: tr('وصل المراجع إلى الاستقبال. ابحث باسمه وتأكد من العمر والجنس والهاتف قبل فتح زيارة جديدة.',
      'A patient arrives. Check age, sex and phone against the existing file before starting a visit.',
      'بە ناو بگەڕێ و پێش سەردانی نوێ تەمەن، ڕەگەز و ژمارەی مۆبایل بپشکنە.'),
    features: [
      tr('بحث عن ملف سابق أو تسجيل مريض جديد', 'Find an existing file or create a patient', 'دۆزینەوەی فایل یان تۆمارکردنی نەخۆش'),
      tr('إدخال العمر أو تاريخ الميلاد وحساب الآخر', 'Convert age to date of birth and back', 'گۆڕینی تەمەن بۆ بەرواری لەدایکبوون و پێچەوانە'),
      tr('صورة وهوية وعنوان ومعلومات إضافية اختيارية', 'Optional photo, ID and contact information', 'وێنە، ناسنامە و ناونیشانی ئیختیاری'),
      tr('سجل الزيارات ونتائج المريض السابقة', 'Visit and result history', 'مێژووی سەردان و ئەنجامەکان'),
    ],
  },
  {
    id: 'invoice', icon: 'receipt',
    title: tr('الفواتير والمدفوعات', 'Billing & payments', 'پسوڵە و پارەدان'),
    story: tr('اختَر التحاليل وسجّل الدفعة الأولى. تعرف فوراً ما تبقى على المريض وما سيدخل في حسابات اليوم.',
      'Add tests and record a partial payment. See what is due and what goes into today’s accounts.',
      'پشکنینەکان زیاد بکە و پارەی دراو تۆمار بکە. پارەی ماوە و حسابی ئەمڕۆ ببینە.'),
    features: [
      tr('أسعار وعقود وخصومات ورموز ترويجية', 'Price lists, contracts, discounts and promo codes', 'نرخ، گرێبەست، داشکاندن و کۆد'),
      tr('طرق دفع متعددة وتسديد جزئي ومتابعة الديون', 'Payment methods, instalments and debt tracking', 'شێوازەکانی پارەدان و بەدواداچوونی قەرز'),
      tr('ربط الطبيب أو المختبر المحيل بالزيارة', 'Link a referring doctor or laboratory', 'بەستنەوەی پزیشک یان تاقیگەی نێرەر'),
      tr('سجل عمل يومي بمبلغ مستقل وترقيم وطباعة', 'Numbered printable daily log with its own amount', 'تۆماری ڕۆژانە بە بڕی سەربەخۆ، ژمارە و چاپ'),
    ],
  },
  {
    id: 'samples', icon: 'barcode',
    title: tr('العينات والباركود', 'Specimens & labels', 'نموونە و بارکۆد'),
    story: tr('في الطلب أكثر من تحليل. شاهد التحاليل الخاصة بكل نوع عينة وحدد عدد ملصقات الباركود قبل الطباعة.',
      'See which tests belong to each specimen and choose the number of labels to print.',
      'پشکنینی هەر نموونەیەک ببینە و ژمارەی بارکۆدەکان بۆ چاپ دیاری بکە.'),
    features: [
      tr('تجميع التحاليل حسب نوع العينة', 'Group tests by specimen type', 'گرووپکردن بە جۆری نموونە'),
      tr('عدد نسخ مستقل لكل عينة ورقم السجل على الملصق', 'Label copies per sample and optional log number', 'ژمارەی چاپ و ژمارەی تۆمار لەسەر لیبڵ'),
      tr('إحالات مختبر لمختبر ومتابعة طلبات العينات', 'Lab-to-lab referrals and sample requests', 'ناردنی نموونە بۆ تاقیگە و شوێنکەوتنی داواکاری'),
      tr('حسابات مندوبي العينات وصلاحيات إنشاء الفواتير', 'Collector accounts with invoice permissions', 'هەژماری کۆکەرەوەی نموونە و دەسەڵاتی پسوڵە'),
    ],
  },
  {
    id: 'devices', icon: 'microchip',
    title: tr('ربط الأجهزة', 'Analyzer connection', 'بەستنی ئامێرەکان'),
    story: tr('وصلت قراءة من الجهاز. طابق الباركود مع الطلب وراجع أي نتيجة معلّقة قبل إرفاقها بملف المريض.',
      'An analyzer sends a reading. Match its barcode to the order and review pending results before linking them.',
      'ئەنجامەکە لە ئامێرەوە هات. بارکۆد بپشکنە و پێش بەستنەوە بە فایل ئەنجامە هەڵواسراوەکان ببینە.'),
    features: [
      tr('إعداد الأجهزة المتوافقة وربط رموز الفحوصات', 'Configure compatible devices and map test codes', 'ڕێکخستنی ئامێری گونجاو و کۆدی پشکنین'),
      tr('صندوق النتائج الواصلة من التقارير الطبية', 'Incoming results inbox inside medical reports', 'ئەنجامە هاتووەکان لە ڕاپۆرتە پزیشکییەکان'),
      tr('بيانات العينة والباركود والرسالة الأصلية', 'Specimen details, barcode and original message', 'زانیاریی نموونە، بارکۆد و پەیامی سەرەکی'),
      tr('مراجعة المعلّق ونتائج CBC المعاد إرسالها', 'Review pending and retransmitted CBC results', 'پشکنینی ئەنجامی هەڵواسراو و CBC دووبارە'),
    ],
  },
  {
    id: 'results', icon: 'file-check',
    title: tr('مراجعة النتائج', 'Review results', 'پێداچوونەوەی ئەنجام'),
    story: tr('افتح نتائج المريض في مكان واحد. قارن قراءة اليوم بالزيارة السابقة وأضف ملاحظات المختبر قبل الإخراج.',
      'Compare today’s readings with the previous visit and add your lab notes before release.',
      'ئەنجامی ئەمڕۆ بە سەردانی پێشوو بەراورد بکە و تێبینی بنووسە.'),
    features: [
      tr('إدخال يدوي أو مراجعة القيم الواردة من الجهاز', 'Manual entry or device result review', 'تۆمارکردن بە دەست یان پشکنینی ئەنجامی ئامێر'),
      tr('متابعة المكتمل والناقص والبحث بعدة تحاليل', 'Completion status and multi-test filters', 'باری تەواوبوون و پاڵاوتن بە چەند پشکنین'),
      tr('مقارنة النتائج السابقة ومؤشرات الارتفاع والانخفاض', 'Previous results and high/low flags', 'ئەنجامی پێشوو و نیشانەی بەرزی و نزمی'),
      tr('تعليقات مخصصة ومرفقات صور وملفات PDF', 'Custom comments, images and PDF attachments', 'تێبینیی تایبەت، وێنە و پاشکۆی PDF'),
    ],
  },
  {
    id: 'reports', icon: 'print',
    title: tr('التقارير والطباعة', 'Reports & printing', 'ڕاپۆرت و چاپ'),
    story: tr('جهّز التقرير على فورمة مختبرك. اختر الطباعة أو ملف PDF، وأضف التقرير البصري عند تفعيل الميزة.',
      'Prepare a branded report for print or PDF, with an optional visual report when enabled.',
      'ڕاپۆرت لەسەر فۆڕمی تاقیگەکەت بۆ چاپ یان PDF ئامادە بکە. ڕاپۆرتی بینراویش بەردەستە ئەگەر چالاک بێت.'),
    features: [
      tr('ترتيب التحاليل ضمن التصنيف والكروب', 'Tests ordered by category and group', 'ڕیزکردنی پشکنین بە پۆل و گرووپ'),
      tr('إظهار النتائج السابقة والتعليقات والمرفقات حسب الاختيار', 'Optional history, comments and attachments', 'پیشاندانی مێژوو، تێبینی و پاشکۆ بە دڵی خۆت'),
      tr('طباعة الجداول بالأبيض والأسود مع فورمة ملونة', 'Monochrome tables on a colour letterhead', 'خشتەی ڕەش و سپی لەسەر فۆڕمی ڕەنگاوڕەنگ'),
      tr('تقرير بصري بالذكاء الاصطناعي وملخص رسومي لـ CBC', 'AI visual reports and a graphical CBC summary', 'ڕاپۆرتی زیرەکی دەستکرد و کورتەی وێنەیی CBC'),
    ],
  },
  {
    id: 'portal', icon: 'mobile',
    title: tr('بوابة المريض', 'Patient portal', 'پۆرتاڵی نەخۆش'),
    story: tr('شارك رابط البوابة مع المريض عبر واتساب. من هاتفه يفتح نتائجه المتاحة ويراجع زياراته السابقة.',
      'Share the portal link via WhatsApp. Patients view available results and past visits from their phones.',
      'بەستەری پۆرتاڵ لە واتساپ بنێرە تا نەخۆش ئەنجام و سەردانەکانی ببینێت.'),
    features: [
      tr('عرض التقارير ومتابعة حالة الفحوصات', 'Reports and test status', 'ڕاپۆرت و دۆخی پشکنینەکان'),
      tr('إشعارات النتائج عند الاشتراك بها', 'Opt-in result notifications', 'ئاگادارکردنەوەی ئەنجام بە ئارەزوو'),
      tr('باقات مختارة ونقاط الولاء والمكافآت', 'Selected packages, loyalty points and rewards', 'پاکێجە هەڵبژێردراوەکان و خاڵ و پاداشت'),
      tr('محادثة ابن سينا لشرح النتائج عند تفعيلها', 'Optional Ibn Sina chat for result explanations', 'گفتوگۆی ئیبن سینا بۆ ڕوونکردنەوەی ئەنجام'),
    ],
  },
  {
    id: 'partners', icon: 'share-alt',
    title: tr('الأطباء والإحالات', 'Doctors & referrals', 'پزیشک و ناردن'),
    story: tr('تابع الإحالة من الطرفين. الطبيب يرى مرضاه المحالين، والمختبر الشريك يراجع عيناته وحسابه.',
      'Doctors see their referred patients, while partner laboratories track samples and balances.',
      'پزیشک نەخۆشە نێردراوەکانی و تاقیگەی هاوبەش نموونە و حسابەکەی دەبینێت.'),
    features: [
      tr('دليل الأطباء والحجوزات', 'Doctor directory and bookings', 'لیستی پزیشکان و حجز'),
      tr('بوابة الطبيب ومرضى العيادة والزيارات', 'Doctor portal, clinic patients and visits', 'پۆرتاڵی پزیشک و سەردانی نەخۆشانی کلینیک'),
      tr('بوابة مختبر الإحالة لإرسال العينات والاطلاع على التقارير', 'Partner portal for sample requests and reports', 'پۆرتاڵی هاوبەش بۆ ناردنی نموونە و ڕاپۆرت'),
      tr('قوائم أسعار وعمولات وكشف مالي لكل جهة', 'Partner price lists, commissions and statements', 'نرخ و کۆمسیۆن و حسابی هەر لایەن'),
    ],
  },
  {
    id: 'team', icon: 'clock',
    title: tr('الدوام والموظفون', 'Team & attendance', 'تیم و دەوام'),
    story: tr('انتهى الشفت. يثبت الموظف انصرافه من هاتفه ويستطيع المسؤول مراجعة وقت الحضور والاستقطاعات.',
      'At shift end, staff clock out on their phones. Managers review attendance and deductions.',
      'کارمەند لە کۆتایی دەوام لە مۆبایل چوونەدەرەوە تۆمار دەکات. بەڕێوەبەر کات و لێبڕین دەبینێت.'),
    features: [
      tr('بوابة الموظف وحسابات مخصصة للبصمة', 'Employee portal and attendance-only logins', 'پۆرتاڵی کارمەند و هەژماری تایبەت بە ئامادەبوون'),
      tr('تسجيل الحضور والانصراف عبر QR والتحقق من الموقع', 'QR clock-in and clock-out with location verification', 'تۆماری هاتن و ڕۆیشتن بە QR و پشکنینی شوێن'),
      tr('جدول شفتات حسب أيام الأسبوع وتنبيهات الدوام', 'Weekday shift schedules and reminders', 'خشتەی دەوامی هەفتانە و بیرخستنەوە'),
      tr('الرواتب وخصم التأخير والانصراف المبكر', 'Pay, lateness and early departure deductions', 'مووچە و لێبڕینی دواکەوتن و زوو ڕۆیشتن'),
    ],
  },
  {
    id: 'stock', icon: 'box',
    title: tr('المخزون والحسابات', 'Stock & finances', 'کۆگا و دارایی'),
    story: tr('راجع المواد المستهلكة خلال اليوم، ثم طابق حركة الفواتير مع المدفوع والمتبقي في التقرير المالي.',
      'Check supplies used today, then reconcile invoices with payments and outstanding balances.',
      'ماددە بەکارهاتووەکان ببینە و پسوڵەکان لەگەڵ پارەی دراو و ماوە بەراورد بکە.'),
    features: [
      tr('استلام المواد والكيتات وتواريخ الصلاحية', 'Stock receipts, kits and expiry dates', 'وەرگرتنی ماددە، کیت و بەرواری بەسەرچوون'),
      tr('ربط استهلاك المواد بالتحاليل وحركة المخزن', 'Test-linked consumption and inventory movements', 'بەستنی بەکارهێنان بە پشکنین و جوڵەی کۆگا'),
      tr('تقارير مالية حسب الفترة والمدفوعات والأرصدة', 'Financial reports by period, payments and balances', 'ڕاپۆرتی دارایی بە ماوە و پارەدان و باڵانس'),
      tr('تقديرات التكاليف والعمولات والأرباح', 'Estimated costs, commissions and profit', 'خەمڵاندنی تێچوو، کۆمسیۆن و قازانج'),
    ],
  },
  {
    id: 'owner', icon: 'chart-line',
    title: tr('بوابة المالك', 'Owner portal', 'پۆرتاڵی خاوەن'),
    story: tr('اختم يومك بنظرة من هاتفك. انتقل من إجمالي الزيارات إلى الفواتير المعدّلة وتفاصيل العمل في كل مختبر.',
      'End the day on your phone. Move from the visit total to invoice changes and details for each lab.',
      'لە مۆبایلەکەت کۆی سەردان و گۆڕانکاریی پسوڵە و وردەکاریی هەر تاقیگەیەک ببینە.'),
    features: [
      tr('عدة مختبرات وحسابات الفريق وتواريخ الاشتراكات', 'Multiple labs, team accounts and subscription dates', 'چەند تاقیگە و هەژمار و بەرواری بەشداریکردن'),
      tr('إحصائيات المرضى والتحاليل والإحالات واكتمال النتائج', 'Patient, test, referral and completion statistics', 'ئاماری نەخۆش، پشکنین، ناردن و ئەنجام'),
      tr('سجل حركة الموظفين والفواتير المحذوفة والمعدّلة', 'Staff activity, deleted and edited invoices', 'جوڵەی کارمەند و پسوڵەی گۆڕدراو و سڕاوە'),
      tr('إشعارات التغييرات المالية وملخص نهاية اليوم', 'Payment change alerts and daily summaries', 'ئاگاداریی گۆڕانکاریی دارایی و کورتەی ڕۆژ'),
    ],
  },
]

export function searchable(text) {
  return text.toLowerCase().normalize('NFKD').replace(/[\u0640\u064B-\u065F]/g, '')
    .replace(/ة/g, 'ه').replace(/[یى]/g, 'ي').replace(/ک/g, 'ك').trim()
}
