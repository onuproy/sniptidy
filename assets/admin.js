/* global snipTidy, wp, ajaxurl */
(() => {
	const form = document.getElementById('sniptidy-form');
	if (!form) return;
	const fields = form.elements;
	const messages = form.querySelector('[role=status]');
	const versions = document.getElementById('sniptidy-history');
	const editor = snipTidy.editor && wp.codeEditor.initialize(fields.source, {
		codemirror: { mode: snipTidy.types[fields.language.value], lint: false }
	}).codemirror;
	let dirty = false;
	let busy = false;
	const changed = () => {
		dirty = true;
		messages.textContent = snipTidy.dirty;
	};
	form.addEventListener('input', changed);
	window.addEventListener('beforeunload', event => {
		if (!dirty && !busy) return;
		event.preventDefault();
		event.returnValue = true;
	});
	if (editor) {
		editor.on('change', changed);
		fields.language.onchange = () => editor.setOption('mode', snipTidy.types[fields.language.value]);
	}
	const request = async (revision) => {
		if (busy || (revision && dirty && !window.confirm(snipTidy.confirm))) return;
		const data = new URLSearchParams(new FormData(form));
		data.set('action', revision ? 'sniptidy_restore' : 'sniptidy_save');
		data.set('source', editor ? editor.getValue() : fields.source.value);
		if (revision) data.set('revision_id', revision);
		busy = true;
		messages.textContent = snipTidy.pending;
		form.querySelectorAll('button,input,select,textarea').forEach(el => el.disabled = true);
		if (editor) editor.setOption('readOnly', true);
		try {
			const response = await fetch(ajaxurl, { method: 'POST', body: data });
			const result = await response.json();
			if (!result.success) {
				messages.textContent = typeof result.data === 'string' ? result.data : snipTidy.error;
				return;
			}
			const item = result.data;
			fields.id.value = item.id;
			fields.version.value = item.lock_version;
			fields.title.value = item.title;
			if (revision) {
				fields.language.value = item.language;
				fields.source.value = item.source;
				if (editor) {
					editor.setOption('mode', snipTidy.types[item.language]);
					editor.setValue(item.source);
				}
			}
			const url = new URL(window.location.href);
			url.searchParams.set('id', item.id);
			history.replaceState(null, '', url);
			const recent = document.getElementById('sniptidy-recent');
			const link = recent.querySelector('[data-item="' + item.id + '"]') || document.createElement('a');
			link.href = url.href;
			link.dataset.item = item.id;
			link.textContent = item.title;
			const li = link.parentNode || document.createElement('li');
			li.append(link);
			recent.prepend(li);
			if (!versions.querySelector('[data-rev="' + item.draft_id + '"]')) {
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'button';
				button.dataset.rev = item.draft_id;
				button.textContent = 'v' + item.revision_no;
				versions.prepend(button);
			}
			dirty = false;
			messages.textContent = snipTidy.saved;
		} catch {
			messages.textContent = snipTidy.error;
		} finally {
			form.querySelectorAll('button,input,select,textarea').forEach(el => el.disabled = false);
			if (editor) editor.setOption('readOnly', false);
			busy = false;
		}
	};
	form.onsubmit = event => { event.preventDefault(); request(); };
	versions.onclick = event => {
		if (event.target.dataset.rev) request(event.target.dataset.rev);
	};
	form.addEventListener('keydown', event => {
		if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
			event.preventDefault();
			if (!busy) form.requestSubmit();
		}
	}, true);
})();
