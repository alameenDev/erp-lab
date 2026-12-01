// Select the employee identity before app startup; restore the original head on SPA exit.
(() => {
  let restore = null;
  window.employeePortalHead = active => {
    if (!active) { restore?.(); restore = null; return; }
    if (restore) return;
    const undo = [];
    const claim = (selector, tag, attrs) => {
      let el = document.querySelector(selector); const previous = el?.cloneNode(true);
      if (!el) { el = document.createElement(tag); document.head.append(el); }
      Object.entries(attrs).forEach(([k,v]) => el.setAttribute(k,v));
      undo.push(() => previous ? el.replaceWith(previous) : el.remove());
    };
    claim('link[rel="manifest"]','link',{rel:'manifest',href:'/employee-app/manifest.webmanifest'});
    for (const [name,content] of Object.entries({'theme-color':'#123f3b','apple-mobile-web-app-capable':'yes','mobile-web-app-capable':'yes','apple-mobile-web-app-title':'دوامي'})) claim(`meta[name="${name}"]`,'meta',{name,content});
    restore = () => undo.reverse().forEach(fn => fn());
  };
  window.employeePortalHead(/^\/employee-portal(?:\/|$)/.test(location.pathname));
})();
