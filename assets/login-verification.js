(() => {
  const widget = document.querySelector('#login-turnstile');
  if (!widget) return;
  const submit = document.querySelector('[data-verification-submit]');
  const status = document.querySelector('#verification-status');
  const retry = document.querySelector('#verification-retry');
  let widgetId;
  const pending = message => {
    submit.disabled = true;
    status.textContent = message;
    retry.hidden = false;
  };
  window.hadirTurnstileLoaded = () => {
    widgetId = window.turnstile.render(widget, {
      sitekey: widget.dataset.sitekey, cData: widget.dataset.context,
      action: 'login', theme: 'light', size: widget.clientWidth < 300 ? 'compact' : 'flexible', language: 'id',
      callback: () => {
        submit.disabled = false;
        status.textContent = 'Verifikasi selesai. Silakan masuk ke akun Anda.';
        retry.hidden = true;
      },
      'error-callback': () => { pending('Verifikasi gagal dimuat. Periksa koneksi internet, lalu coba lagi.'); return true; },
      'expired-callback': () => pending('Verifikasi kedaluwarsa. Silakan verifikasi lagi.'),
      'timeout-callback': () => pending('Waktu verifikasi habis. Silakan coba lagi.'),
      'unsupported-callback': () => pending('Browser belum mendukung verifikasi. Gunakan browser terbaru.')
    });
  };
  retry.addEventListener('click', () => {
    if (widgetId !== undefined && window.turnstile) {
      pending('Sedang mengulang verifikasi…');
      retry.hidden = true;
      window.turnstile.reset(widgetId);
    } else window.location.reload();
  });
  const script = document.createElement('script');
  script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?onload=hadirTurnstileLoaded&render=explicit';
  script.async = true;
  script.onerror = () => pending('Layanan verifikasi tidak dapat dihubungi. Periksa koneksi internet, lalu coba lagi.');
  document.head.append(script);
  window.setTimeout(() => {
    if (widgetId === undefined) pending('Verifikasi belum dimuat. Periksa koneksi atau pemblokir konten browser.');
  }, 15000);
  window.addEventListener('pageshow', event => {
    if (event.persisted && widgetId !== undefined && window.turnstile) {
      pending('Sedang mengulang verifikasi…');
      window.turnstile.reset(widgetId);
    }
  });
})();
