// Search/filter reads must not cover the page while the user is typing.
// Explicit overrides are also available for callers with their own feedback.
export function shouldHideLoader(request = {}) {
  if (request.loader === 'blocking') return false;
  if (request.loader === 'silent') return true;
  const url = request.url || '';
  const method = (request.method || 'get').toLowerCase();
  if (method === 'get' || method === 'head') {
    const query = new URL(url, 'https://app.invalid').searchParams;
    const params = request.params;
    if (query.size || (params instanceof URLSearchParams ? params.size : params && Object.keys(params).length)) return true;
  }
  const silentPatterns = [
    "/user/access",
    "/ai-options",
    "/ai-chat", // The portal conversation owns its loading/retry UI.
    "/owner-portal/",
    "/accounting-reports",
    "/search",
    "/invoices/search-name",
    "/invoices/search-code",
    "/invoices/search-phone",
    "/referrals/search",
    "/patients/search-name",
    "update-result?silent",
    "/device/heartbeat",
    "/device-results",
    "/devices",
    "/tests?",
    "/result-status",
    "/genders",
    "/age-units",
    "/nationalities",
    "/titles",
    "/answer-types",
    "/duration-units",
    "/result-types",
    "/collectors",
    "/permissions",
    "/roles",
    "/log/",
  ];
  return silentPatterns.some(p => url.includes(p));
}
