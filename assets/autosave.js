/* global ajaxurl, snipRecovery */
(() => {
	const panel = document.getElementById('st-recovery');
	if (!panel) return;
	const api = window.snipTidyDraft;
	if (!api) return;
	const status = panel.querySelector('[role=status]');
	const recover = document.getElementById('st-recover');
	const controls = recover.parentElement;
	const discard = document.getElementById('st-discard');
	const nonce = panel.closest('form').elements.nonce.value;
	let timer, pending, token = '', edited = false, blocked = false;
	let queue = Promise.resolve();
	function enqueue(fn) {
		queue = queue.then(fn).catch(() => {
			blocked = true;
			status.textContent = snipRecovery.failed;
		});
	}
	async function send(op, data) {
		const body = new URLSearchParams({ ...data, op, nonce, token, action: 'sniptidy_autosave' });
		const response = await fetch(ajaxurl, { method: 'POST', body });
		const result = await response.json();
		if (!result.success) throw new Error();
		token = result.data.token;
		return result.data;
	}
	async function load(id) {
		controls.hidden = true;
		pending = null;
		token = '';
		blocked = false;
		status.textContent = '';
		const { copy, version } = await send('read', { id });
		if (!copy) return;
		const stale = Number(version) !== copy.version || Number(api.read().version) !== copy.version;
		pending = { copy, stale };
		status.textContent = stale ? snipRecovery.stale : snipRecovery.available;
		controls.hidden = false;
	}
	function schedule() {
		clearTimeout(timer);
		timer = setTimeout(() => enqueue(async () => {
			if (!edited || pending || blocked) return;
			if (api.isBusy()) return schedule();
			const data = api.read();
			await send('write', data);
			status.textContent = snipRecovery.saved;
		}), 2000);
	}
	recover.onclick = async () => {
		if (!pending || api.isBusy() || (edited && !await window.snipTidyConfirm(snipRecovery.confirm))) return;
		const { copy } = pending;
		const stale = pending.stale || Number(api.read().version) !== copy.version;
		pending = null;
		controls.hidden = true;
		status.textContent = '';
		api.apply(copy, stale);
		if (stale) enqueue(() => load(0));
		edited = true;
		schedule();
	};
	discard.onclick = async () => {
		if (!pending || api.isBusy() || !await window.snipTidyConfirm(snipRecovery.discard)) return;
		const id = pending.copy.id;
		controls.hidden = true;
		enqueue(async () => {
			await send('discard', { id });
			pending = null;
			status.textContent = '';
			if (edited) schedule();
		});
	};
	document.addEventListener('sniptidy:changed', () => {
		edited = true;
		schedule();
	});
	document.addEventListener('sniptidy:saved', event => {
		clearTimeout(timer);
		edited = false;
		const id = Number(event.detail.previousId);
		enqueue(async () => {
			if (token && !pending) await send('discard', { id });
			await load(api.read().id);
		});
	});
	document.addEventListener('sniptidy:status', ({detail}) => {
		clearTimeout(timer);
		if (!['trash','archived'].includes(detail.status)) enqueue(() => load(detail.id));
	});
	if (!['trash','archived'].includes(document.querySelector('#st-lifecycle strong')?.dataset.status)) {
		enqueue(() => load(panel.dataset.id));
	}
})();
