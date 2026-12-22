/* global ajaxurl, snipRecovery */
function startSnippetRecovery() {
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
		if (Number(data.id) === 0) {
			if (!history.state?.snipNew) history.replaceState({...history.state, snipNew:crypto.getRandomValues(new Uint32Array(4)).join('-')}, '', location.href);
			const key = 'sniptidy:' + location.pathname + ':' + panel.dataset.user + ':' + history.state.snipNew;
			if (op === 'write') sessionStorage.setItem(key, JSON.stringify({...data, id:0, version:0}));
			if (op === 'discard') sessionStorage.removeItem(key);
			const copy = JSON.parse(sessionStorage.getItem(key) || 'null');
			token = copy ? key : '';
			return {copy,version:0};
		}
		const body = new URLSearchParams({ ...data, op, nonce, token, action: 'sniptidy_autosave' });
		const response = await fetch(ajaxurl, { method: 'POST', body });
		const result = await response.json();
		if (!result.success) {
			if (response.status === 409) { clearTimeout(timer); blocked = true; status.textContent = 'Recovery paused. This snippet changed in another tab.'; return {copy:null}; }
			throw new Error();
		}
		token = result.data.token;
		return result.data;
	}
	async function load(id) {
		controls.hidden = true;
		pending = null;
		token = '';
		blocked = false;
		status.textContent = '';
		const { copy, version, saved } = await send('read', { id });
		if (!copy) return;
		const stale = Number(version) !== copy.version || Number(api.read().version) !== copy.version;
		pending = { copy, stale };
		status.textContent = (stale ? snipRecovery.stale : snipRecovery.available) + (saved ? ' · '+new Date(saved.replace(' ','T')+'Z').toLocaleString() : '');
		controls.hidden = false;
	}
	function schedule() {
		clearTimeout(timer);
		timer = setTimeout(() => enqueue(async () => {
			if (!edited || pending || blocked) return;
			if (api.isBusy()) return schedule();
			const data = api.read();
			await send('write', data);
			if (blocked) return;
			if (!api.isDirty()) return;
			status.textContent = snipRecovery.saved+' · '+new Date().toLocaleTimeString();
		}), 3500);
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
	document.addEventListener('sniptidy:reverted', () => {
		edited = false;
		clearTimeout(timer);
		enqueue(async () => {
			if (token && !pending) await send('discard', {id:api.read().id});
			if (!pending) status.textContent = '';
		});
	});
	document.addEventListener('sniptidy:saved', event => {
		clearTimeout(timer);
		edited = false;
		const id = Number(event.detail.previousId);
		enqueue(async () => {
			if (token && !pending) {
				if (id) await send('discard', { id });
				else if (token.startsWith('sniptidy:')) sessionStorage.removeItem(token);
			}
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
 }
if (window.snipTidyDraft) startSnippetRecovery();
else document.addEventListener('sniptidy:ready',startSnippetRecovery,{once:true});
