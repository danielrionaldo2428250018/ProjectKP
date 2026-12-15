(() => {
  const sidebar = document.querySelector('#sidebar');
  const toggle = document.querySelector('.menu-toggle');
  const backdrop = document.querySelector('#backdrop');
  const setMenu = open => {
    sidebar?.classList.toggle('open', open);
    if (backdrop) backdrop.hidden = !open;
    toggle?.setAttribute('aria-expanded', String(open));
    toggle?.setAttribute('aria-label', open ? 'Tutup navigasi' : 'Buka navigasi');
    document.body.classList.toggle('menu-open', open);
    if (open) sidebar?.querySelector('a')?.focus();
    else toggle?.focus();
  };
  toggle?.addEventListener('click', () => setMenu(!sidebar.classList.contains('open')));
  backdrop?.addEventListener('click', () => setMenu(false));
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && sidebar?.classList.contains('open')) setMenu(false);
    if (event.key === 'Tab' && sidebar?.classList.contains('open')) {
      const focusable = sidebar.querySelectorAll('a,button');
      const first = focusable[0], last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
  });
  window.matchMedia('(min-width: 961px)').addEventListener('change', event => { if(event.matches) setMenu(false); });
  document.querySelectorAll('[data-confirm]').forEach(form => form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
  }));
  document.querySelectorAll('[data-password]').forEach(input => input.addEventListener('change', () => {
    const field = document.getElementById(input.dataset.password);
    if (field) field.type = input.checked ? 'text' : 'password';
  }));
  document.querySelectorAll('[data-copy]').forEach(button => button.addEventListener('click', async () => {
    const field = document.getElementById(button.dataset.copy);
    try { await navigator.clipboard.writeText(field.value); button.textContent = 'Tersalin'; }
    catch { field.select(); button.textContent = 'Salin teks yang dipilih'; }
  }));
})();
