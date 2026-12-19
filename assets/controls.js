/* global ajaxurl, snipTidyControls */
(() => {
	const labels = snipTidyControls;
	const app = document.querySelector('.st-app');
	if (!app) return;
	let pending = false;
	const message = document.createElement('div');
	message.className = 'st-feedback';
	message.setAttribute('role', 'status');
	app.prepend(message);
	let timer;
	function notice(text, error = false) {
		clearTimeout(timer);
		message.textContent = text;
		message.classList.toggle('is-error', error);
		timer = setTimeout(() => { message.textContent = ''; }, error ? 10000 : 3500);
	}
	document.addEventListener('sniptidy:saved', () => { message.textContent = ''; });
	window.snipTidyConfirm = text => new Promise(resolve => {
		const dialog = document.createElement('dialog');
		dialog.className = 'st-dialog';
		dialog.setAttribute('aria-label', text);
		const prompt = document.createElement('p');
		prompt.textContent = text;
		dialog.append(prompt);
		for (const key of ['cancel', 'confirm']) {
			const button = document.createElement('button');
			button.className = key === 'cancel' ? 'button' : 'button button-primary';
			button.textContent = labels[key];
			button.onclick = () => dialog.close(key);
			dialog.append(button);
		}
		dialog.onclose = () => {
			dialog.remove();
			resolve(dialog.returnValue === 'confirm');
		};
		app.append(dialog);
		dialog.showModal();
	});
	async function library(url) {
		const endpoint = new URL(ajaxurl, location.origin);
		const params = new URL(url).searchParams;
		for (const key of ['s','language','status','paged']) {
			if (params.has(key)) endpoint.searchParams.set(key, params.get(key));
		}
		const body = new URLSearchParams({action:'sniptidy_library', nonce:labels.nonce});
		const response = await fetch(endpoint, {method:'POST', body});
		const result = await response.json();
		if (!response.ok || !result.success) throw new Error(labels.error);
		app.querySelector('.st-library').innerHTML = result.data;
		history.replaceState(null, '', url);
	}
	async function filter(url) {
		if (pending) return;
		pending = true;
		try { await library(url); } catch { notice(labels.error, true); }
		finally { pending = false; }
	}
	app.addEventListener('submit', event => {
		if (!event.target.matches('.st-filters')) return;
		event.preventDefault();
		const url = new URL(event.target.action);
		url.search = new URLSearchParams(new FormData(event.target));
		filter(url);
	});
	function syncEditor() {
		const status = app.querySelector('#st-lifecycle strong')?.dataset.status;
		for (const el of app.querySelectorAll('#sniptidy-form > section, #sniptidy-history, .st-placement')) {
			el.inert = ['archived', 'trash'].includes(status);
		}
	}
	syncEditor();
	app.addEventListener('click', async event => {
		const link = event.target.closest('.st-tabs a,.st-filters a,.st-pagination a');
		if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
			event.preventDefault();
			filter(link.href);
			return;
		}
		const button = event.target.closest('[data-st-change]');
		if (!button || pending) return;
		const draft = window.snipTidyDraft;
		if (draft && (draft.isBusy() || draft.isDirty())) return notice(labels.saveFirst, true);
		const operation = button.dataset.stChange;
		if (['archive','trash'].includes(operation) && !await window.snipTidyConfirm(labels[operation])) return;
		pending = true;
		button.disabled = true;
		const form = app.querySelector('#sniptidy-form');
		if (form) form.inert = true;
		try {
			const body = new URLSearchParams({
				action: 'sniptidy_change', nonce: labels.nonce, operation,
				id: button.dataset.id, version: button.dataset.version
			});
			const response = await fetch(ajaxurl, { method: 'POST', body });
			const result = await response.json();
			if (!result.success) throw new Error(typeof result.data === 'string' ? result.data : labels.error);
			if (form) {
				window.snipTidyReview.live = result.data.live;
				form.elements.version.value = result.data.lock_version;
				form.querySelector('.st-actions [role=status]').textContent = '';
				document.getElementById('st-lifecycle').innerHTML = result.data.controls;
				if (typeof result.data.recent === 'string') document.getElementById('sniptidy-recent').innerHTML = result.data.recent;
				syncEditor();
				document.dispatchEvent(new CustomEvent('sniptidy:status', {detail:result.data}));
			} else await library(location.href);
			notice(labels.done);
		} catch (error) {
			notice(error.message || labels.error, true);
		} finally {
			if (form) form.inert = false;
			pending = false;
			button.disabled = false;
			app.querySelector('[data-id="' + button.dataset.id + '"][role=switch]')?.focus({preventScroll:true});
		}
	});
})();
