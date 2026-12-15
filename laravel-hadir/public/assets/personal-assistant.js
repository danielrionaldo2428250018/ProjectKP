const chatForm = document.querySelector('#personal-assistant-form');
chatForm?.addEventListener('submit', () => {
  document.querySelector('#chat-send').disabled = true;
  document.querySelector('#chat-loading').hidden = false;
  chatForm.setAttribute('aria-busy', 'true');
});
window.addEventListener('pageshow', () => {
  if (!chatForm) return;
  document.querySelector('#chat-send').disabled = false;
  document.querySelector('#chat-loading').hidden = true;
  chatForm.removeAttribute('aria-busy');
});
