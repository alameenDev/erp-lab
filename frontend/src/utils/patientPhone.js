import { countries, phoneLength } from './labRegion.js';

export function localPatientPhone(raw, dial = '964') {
  const length = phoneLength(dial);
  const value = String(raw ?? '')
    .replace(/[٠-٩]/g, digit => String(digit.charCodeAt(0) - 0x0660))
    .replace(/[۰-۹]/g, digit => String(digit.charCodeAt(0) - 0x06f0))
    .replace(/[\s()\-\u200e\u200f\u061c]/g, '');
  let local = value;
  if (local.startsWith('+' + dial)) local = local.slice(dial.length + 1);
  else if (local.startsWith('00' + dial)) local = local.slice(dial.length + 2);
  else if (local.startsWith(dial) && local.length > length) local = local.slice(dial.length);
  const hasCountryCode = local !== value;
  local = local.replace(/^0(?=[1-9])/, '');
  if (hasCountryCode && !(local.length === length && /^[0-9]+$/.test(local))) return value;
  return local || value;
}

export function validPatientPhone(raw, dial = '964') {
  const local = localPatientPhone(raw, dial);
  return local === '' || (local.length === phoneLength(dial) && /^[0-9]+$/.test(local));
}

export function formatPatientPhone(raw, dial = '964') {
  const local = localPatientPhone(raw, dial);
  if (/^\+/.test(local)) return local;
  return local ? '+' + dial + local : '';
}

// A saved international number takes precedence over a changed lab default.
export function whatsappPhone(raw, dial = '964') {
  const local = localPatientPhone(raw, dial);
  if (!local) return '';
  if (validPatientPhone(local, dial)) return dial + local;
  const explicit = local.replace(/^(?:\+|00)/, '');
  if (!/^[1-9]\d{7,14}$/.test(explicit)) return '';
  const country = countries.find(c => explicit.startsWith(c.dial));
  if (country) return explicit.length === country.dial.length + country.length ? explicit : '';
  return explicit !== local ? explicit : '';
}
