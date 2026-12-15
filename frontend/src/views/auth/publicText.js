import { t } from '@/utils/helper'
import { lang } from '../welcome/locale'

// The shared app helper only supports Arabic and English.
const ku = {
  email: 'ئیمەیل',
  password: 'وشەی نهێنی',
  confirm_password: 'دووپاتکردنەوەی وشەی نهێنی',
  forget_password: 'وشەی نهێنیت لەبیر کردووە؟',
  loading: 'چاوەڕێ بە...',
  lab_name: 'ناوی تاقیگە',
  phone: 'ژمارەی تەلەفۆن',
  address: 'ناونیشان',
  accept_terms_text: 'ڕازیم بە',
  terms_of_service: 'مەرجەکانی خزمەتگوزاری',
  and: 'و',
  privacy_policy: 'سیاسەتی تایبەتمەندی',
  create_account: 'دروستکردنی هەژمار',
  creating_account: 'هەژمار دروست دەکرێت...',
  weak: 'لاواز', medium: 'مامناوەند', strong: 'بەهێز',
  passwords_not_match: 'وشە نهێنییەکان وەک یەک نین.',
  accept_terms_required: 'پێویستە ڕازی بیت بە مەرجەکان.',
  registration_error: 'هەژمار دروست نەبوو. دووبارە هەوڵ بدەرەوە.',
  login_error: 'چوونەژوورەوە سەرکەوتوو نەبوو. زانیارییەکانت بپشکنە.',
  please_enter_email: 'تکایە ئیمەیلەکەت بنووسە.',
  forget_password_error: 'ئیمەیلەکە نەنێردرا.',
}

export const publicText = (key) => lang === 'ku' ? ku[key] ?? t(key) : t(key)
