(() => {
 const dialog = document.getElementById('st-stop-dialog');
 document.querySelector('[data-st-stop]')?.addEventListener('click', () => dialog.showModal());
 dialog?.querySelector('[data-st-cancel]').addEventListener('click', () => dialog.close());
 // SnipTidy beta.1 (M-1): keep the confirmation readable for 8 seconds.
 setTimeout(() => document.querySelector('.st-feedback.notice-success')?.remove(), 8000);
})();
