/* global ajaxurl, snipTidyControls */
(() => {
	const labels = snipTidyControls;
	let pending = false;
	document.addEventListener('click', async event => {
		const button = event.target.closest('[data-st-change]');
		if (!button || pending) return;
		const draft = window.snipTidyDraft;
		if (draft && (draft.isBusy() || draft.isDirty())) {
			draft.notice(labels.saveFirst);
			return;
		}
		const operation = button.dataset.stChange;
		if (!window.confirm(button.textContent + ' — ' + labels.confirm)) return;
		pending = true;
		button.disabled = true;
		try {
			const body = new URLSearchParams({
				action: 'sniptidy_change', nonce: labels.nonce, operation,
				id: button.dataset.id, version: button.dataset.version
			});
			const response = await fetch(ajaxurl, { method: 'POST', body });
			const result = await response.json();
			if (!result.success) throw new Error(typeof result.data === 'string' ? result.data : labels.error);
			window.location.reload();
		} catch (error) {
			window.alert(error.message || labels.error);
		} finally {
			pending = false;
			button.disabled = false;
		}
	});
})();
