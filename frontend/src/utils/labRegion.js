export const countries = [
  { name: 'العراق', dial: '964', length: 10, currency: 'IQD', label: 'دينار عراقي' },
  { name: 'اليمن', dial: '967', length: 9, currency: 'YER', label: 'ريال يمني' },
  { name: 'السعودية', dial: '966', length: 9, currency: 'SAR', label: 'ريال سعودي' },
  { name: 'الإمارات', dial: '971', length: 9, currency: 'AED', label: 'درهم إماراتي' },
  { name: 'مصر', dial: '20', length: 10, currency: 'EGP', label: 'جنيه مصري' },
  { name: 'الأردن', dial: '962', length: 9, currency: 'JOD', label: 'دينار أردني' },
  { name: 'الكويت', dial: '965', length: 8, currency: 'KWD', label: 'دينار كويتي' },
  { name: 'قطر', dial: '974', length: 8, currency: 'QAR', label: 'ريال قطري' },
  { name: 'البحرين', dial: '973', length: 8, currency: 'BHD', label: 'دينار بحريني' },
  { name: 'عمان', dial: '968', length: 8, currency: 'OMR', label: 'ريال عماني' },
  { name: 'سوريا', dial: '963', length: 9, currency: 'SYP', label: 'ليرة سورية' },
  { name: 'تركيا', dial: '90', length: 10, currency: 'TRY', label: 'ليرة تركية' },
  { name: 'فلسطين', dial: '970', length: 9, currency: 'ILS', label: 'شيكل' },
  { name: 'السودان', dial: '249', length: 9, currency: 'SDG', label: 'جنيه سوداني' },
  { name: 'ليبيا', dial: '218', length: 9, currency: 'LYD', label: 'دينار ليبي' },
  { name: 'المغرب', dial: '212', length: 9, currency: 'MAD', label: 'درهم مغربي' },
  { name: 'تونس', dial: '216', length: 8, currency: 'TND', label: 'دينار تونسي' },
  { name: 'الجزائر', dial: '213', length: 9, currency: 'DZD', label: 'دينار جزائري' },
];

export const currencies = [
  ...countries,
  { currency: 'USD', label: 'دولار أمريكي' },
  { currency: 'EUR', label: 'يورو' },
];

export function phoneLength(dial) {
  return countries.find(c => c.dial === String(dial))?.length ?? 10;
}
