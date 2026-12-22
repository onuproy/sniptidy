(() => {
 const dialog = document.getElementById('st-stop-dialog');
 document.querySelector('[data-st-stop]')?.addEventListener('click', () => dialog.showModal());
 dialog?.querySelector('[data-st-cancel]').addEventListener('click', () => dialog.close());
 setTimeout(() => document.querySelector('.st-feedback.notice-success')?.remove(), 4500);
})();
