// One pending read per owner/channel; never shared between stores or forms.
const pending = new WeakMap();
export function cancelLatestRequest(owner, key) {
  const channels = pending.get(owner);
  channels?.get(key)?.abort();
  channels?.delete(key);
}
export function beginLatestRequest(owner, key) {
  cancelLatestRequest(owner, key);
  if (!pending.has(owner)) pending.set(owner, new Map());
  const channels = pending.get(owner);
  const controller = new AbortController();
  channels.set(key, controller);
  const current = () => channels.get(key) === controller && !controller.signal.aborted;
  return {
    signal: controller.signal,
    current,
    // Debounce without leaving cancelled callers waiting forever.
    delay(ms) {
      return new Promise(resolve => {
        if (!current()) return resolve(false);
        const done = () => { clearTimeout(timer); controller.signal.removeEventListener('abort', done); resolve(current()); };
        const timer = setTimeout(done, ms);
        controller.signal.addEventListener('abort', done, { once: true });
      });
    },
    finish() { if (current()) channels.delete(key); },
  };
}
