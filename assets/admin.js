/* global snipTidy, wp, ajaxurl */
(() => {
	const form = document.getElementById('sniptidy-form');
	if (!form) return;
	const fields = form.elements;
	const messages = form.querySelector('.st-actions [role=status]');
	const versions = document.getElementById('sniptidy-history');
	const editor = snipTidy.editor && window.wp?.codeEditor && wp.codeEditor.initialize(fields.source, {
		codemirror: { mode: snipTidy.types[fields.language.value], lint: false }
	}).codemirror;
	let dirty = false;
	let busy = false;
	const area = fields.source;
	const source = () => editor ? editor.getValue() : area.value;
	const diagnostics = document.getElementById('st-diagnostics');
	const undo = document.getElementById('st-undo');
	const redo = document.getElementById('st-redo');
	const capture = () => ({ value: area.value, start: area.selectionStart, end: area.selectionEnd });
	const stack = [capture()];
	let position = 0;
	function remember() {
		if (editor || stack[position].value === area.value) return;
		stack.splice(position + 1);
		stack.push(capture());
		if (stack.length > 100) stack.shift();
		position = stack.length - 1;
	}
	function buttons() {
		const size = editor ? editor.historySize() : { undo: position, redo: stack.length - position - 1 };
		undo.disabled = busy || !size.undo;
		redo.disabled = busy || !size.redo;
	}
	function step(forward) {
		if (busy) return;
		if (editor) {
			editor.focus();
			if (forward) editor.redo();
			else editor.undo();
		} else {
			const target = position + (forward ? 1 : -1);
			if (!stack[target]) return;
			position = target;
			const entry = stack[position];
			area.value = entry.value;
			area.focus();
			area.setSelectionRange(entry.start, entry.end);
			changed();
		}
		buttons();
	}
	undo.onclick = event => { event.preventDefault(); step(false); };
	redo.onclick = event => { event.preventDefault(); step(true); };
	if (!editor) {
		area.addEventListener('beforeinput', () => { stack[position] = capture(); });
		area.addEventListener('input', remember);
	}
	const words = {
		php: 'add_action add_filter apply_filters do_action remove_action remove_filter wp_enqueue_style wp_enqueue_script wp_register_script wp_nonce_field wp_verify_nonce get_option update_option get_post get_the_ID is_admin is_page current_user_can esc_html esc_attr esc_url sanitize_text_field function return foreach',
		css: 'color background background-color border border-radius box-shadow display flex flex-direction font-size font-weight grid-template-columns padding margin line-height position width height text-align text-decoration transition transform opacity',
		js: 'document window querySelector querySelectorAll getElementById addEventListener removeEventListener preventDefault classList console function return async await const let fetch JSON setTimeout clearTimeout',
		html: 'article aside button div class footer form header href input label main nav section span strong style title type',
		xml: 'xml version encoding xmlns root item title link description language channel'
	};
	const offer = document.createElement('div');
	offer.className = 'st-completions';
	(editor ? editor.getWrapperElement() : area).after(offer);
	function suggest(manual) {
		offer.replaceChildren();
		const vocabulary = words[fields.language.value];
		if (busy || !vocabulary) return;
		const end = editor ? editor.getCursor() : area.selectionStart;
		const before = editor ? editor.getLine(end.line).slice(0, end.ch) : area.value.slice(0, end);
		const prefix = before.match(/[\w-]+$/)?.[0] || '';
		if (!manual && prefix.length < 2) return;
		const list = vocabulary.split(' ').filter(w => w.startsWith(prefix) && w !== prefix);
		if (!list.length) return;
		const from = editor ? { line: end.line, ch: end.ch - prefix.length } : end - prefix.length;
		if (manual && editor && editor.showHint) {
			editor.showHint({ completeSingle: false, hint: () => ({ list, from, to: end }) });
			return;
		}
		offer.dataset.at = editor ? end.line + ':' + end.ch : String(end);
		for (const word of list) {
			const choice = document.createElement('button');
			choice.type = 'button';
			choice.className = 'button';
			choice.textContent = word;
			choice.onclick = () => {
				if (busy) return;
				if (editor) {
					editor.replaceRange(word, from, end, 'complete');
					editor.focus();
				} else {
					area.setRangeText(word, from, end, 'end');
					remember();
					area.focus();
					changed();
				}
				offer.replaceChildren();
			};
			offer.append(choice);
		}
	}
	if (editor) {
		let hintTimer;
		let composing = false;
		const wrapper = editor.getWrapperElement();
		wrapper.addEventListener('compositionstart', () => { composing = true; });
		wrapper.addEventListener('compositionend', () => { composing = false; });
		editor.on('change', (cm, change) => {
			clearTimeout(hintTimer);
			if (['undo', 'redo', 'setValue', 'complete'].includes(change.origin)) return;
			hintTimer = setTimeout(() => {
				if (!composing && !busy) suggest(false);
			}, 150);
		});
	} else {
		area.addEventListener('input', event => { if (!event.isComposing) suggest(false); });
	}
	const surface = editor ? editor.getWrapperElement() : area;
	surface.addEventListener('keydown', event => {
		if (event.isComposing) return;
		if (event.key === 'Escape') offer.replaceChildren();
		if (event.key === 'Enter' && offer.firstElementChild && !event.ctrlKey && !event.metaKey) {
			event.preventDefault();
			event.stopPropagation();
			offer.firstElementChild.click();
			return;
		}
		if (!event.ctrlKey && !event.metaKey) return;
		const key = event.key.toLowerCase();
		if (!['z', 'y', ' '].includes(key)) return;
		event.preventDefault();
		event.stopPropagation();
		if (key === ' ') suggest(true);
		else step(key === 'y' || event.shiftKey);
	}, true);

	let marks = [];
	let generation = 0;
	let timer;
	let controller;
	async function inspect(language, code, signal) {
		if (language === 'php' || language === 'xml') {
			const body = new URLSearchParams({ action: 'sniptidy_check', nonce: fields.nonce.value, language, source: code });
			const response = await fetch(ajaxurl, { method: 'POST', body, signal });
			const result = await response.json();
			if (!result.success || !Array.isArray(result.data.issues)) throw new Error();
			return result.data.issues;
		}
		if (language === 'css' && window.CSSLint) {
			return window.CSSLint.verify(code, { errors: 2 }).messages.map(m => ({ line: m.line, column: m.col, message: m.message }));
		}
		if (language === 'js' && window.esprima?.parseScript) {
			try {
				window.esprima.parseScript(code);
				return [];
			} catch (error) {
				return [{ line: error.lineNumber, column: error.column, message: error.description || error.message }];
			}
		}
		if (language === 'js' && window.JSHINT) {
			window.JSHINT(code, { esversion: 11, browser: true, asi: true });
			return window.JSHINT.errors.filter(Boolean).map(m => ({ line: m.line, column: m.character, message: m.reason }));
		}
		if (language === 'html' && window.HTMLHint) {
			return window.HTMLHint.verify(code, { 'tag-pair': true, 'attr-no-duplication': true }).map(m => ({ line: m.line, column: m.col, message: m.message }));
		}
		throw new Error();
	}
	function schedule() {
		const current = ++generation;
		clearTimeout(timer);
		controller?.abort();
		marks.forEach(mark => mark.clear());
		marks = [];
		diagnostics.replaceChildren();
		const language = fields.language.value;
		if (language === 'text' || !source()) return;
		diagnostics.textContent = snipTidy.checking;
		timer = setTimeout(async () => {
			controller = new AbortController();
			const code = source();
			try {
				const reports = await inspect(language, code, controller.signal);
				if (language === 'css' && code.trimEnd().endsWith(':')) {
					for (const report of reports) {
						if (/unexpected token 'null'/i.test(report.message)) report.message = snipTidy.missingValue;
					}
				}
				const issues = Array.from(new Map(reports.map(issue =>
					[[issue.line, issue.column, issue.message].join('|'), issue]
				)).values());
				if (current !== generation) return;
				diagnostics.textContent = issues.length ? '' : snipTidy.clear;
				const lines = code.split('\n');
				for (const issue of issues.slice(0, 50)) {
					const line = Math.max(0, Math.min(lines.length - 1, (Number(issue.line) || 1) - 1));
					const ch = Math.max(0, Math.min(lines[line].length, (Number(issue.column) || 1) - 1));
					const link = document.createElement('button');
					link.type = 'button';
					link.className = 'button-link';
					link.textContent = '× ' + (line + 1) + ':' + (ch + 1) + ' — ' + issue.message;
					if (editor && lines[line].length) {
						const start = Math.min(ch, lines[line].length - 1);
						marks.push(editor.markText({ line, ch: start }, { line, ch: start + 1 }, { css: 'text-decoration: underline wavy #ff9287' }));
					}
					link.onclick = () => {
						if (editor) {
							editor.focus();
							editor.setCursor({ line, ch });
						} else {
							const offset = lines.slice(0, line).join('\n').length + (line ? 1 : 0) + ch;
							area.focus();
							area.setSelectionRange(offset, offset);
						}
					};
					const block = document.createElement('div');
					block.append(link);
					diagnostics.append(block);
				}
			} catch {
				if (current === generation) diagnostics.textContent = snipTidy.unavailable;
			}
		}, 350);
	}
	buttons();
	schedule();
	if (editor) editor.on('cursorActivity', () => {
		const pos = editor.getCursor();
		if (offer.dataset.at !== pos.line + ':' + pos.ch) offer.replaceChildren();
	});
	const changed = () => {
		if (editor) offer.replaceChildren();
		dirty = true;
		document.dispatchEvent(new Event('sniptidy:changed'));
		schedule();
		buttons();
		messages.textContent = snipTidy.dirty;
	};
	form.addEventListener('input', event => { if (event.target.closest(".st-placement") || event.target === area || event.target === fields.title || event.target === fields.language) changed(); });
	window.addEventListener('beforeunload', event => {
		if (!dirty && !busy) return;
		event.preventDefault();
		event.returnValue = true;
	});
	if (editor) {
		editor.on('change', changed);
		fields.language.onchange = () => editor.setOption('mode', snipTidy.types[fields.language.value]);
	}
	function placement(values) {
		const css = fields.language.value === 'css';
		const select = fields.position;
		if (values) {
			select.value = values.position || (css ? 'head' : 'footer');
			fields.target.value = values.target || 'all';
			fields.device.value = values.device || 'all';
			fields.page_id.value = values.page_id || '';
		}
		select.querySelector('[value=head]').hidden = !css;
		select.querySelector('[value=body]').hidden = css;
		if (select.selectedOptions[0]?.hidden) select.value = css ? 'head' : 'footer';
		const supported = ['css','html','text'].includes(fields.language.value);
		if (!supported) fields.target.value = 'all';
		const single = fields.target.value === 'single';
		fields.page_id.parentElement.hidden = !single;
		fields.page_id.required = single;
		if (!single) fields.page_id.value = '';
		form.querySelector('.st-placement').hidden = !supported;
	}
	placement();
	form.addEventListener('change', event => {
		if (event.target === fields.language || event.target === fields.target) placement();
	});
	const request = async (revision) => {
		offer.replaceChildren();
		if (form.inert || form.querySelector('section').inert || busy || (revision && dirty && !await window.snipTidyConfirm(snipTidy.confirm))) return;
		const data = new URLSearchParams(new FormData(form));
		data.set('action', revision ? 'sniptidy_restore' : 'sniptidy_save');
		data.set('source', editor ? editor.getValue() : fields.source.value);
		if (revision) data.set('revision_id', revision);
		busy = true;
		messages.textContent = snipTidy.pending;
		const enabled = form.querySelectorAll('button:enabled,input:enabled,select:enabled,textarea:enabled');
		enabled.forEach(el => el.disabled = true);
		if (editor) editor.setOption('readOnly', true);
		try {
			const response = await fetch(ajaxurl, { method: 'POST', body: data });
			const result = await response.json();
			if (!result.success) {
				messages.textContent = typeof result.data === 'string' ? result.data : snipTidy.error;
				return;
			}
			const item = result.data;
			window.snipTidyReview.live = item.live;
			const previousId = Number(fields.id.value);
			fields.id.value = item.id;
			document.getElementById('st-lifecycle').innerHTML = item.controls;
			fields.version.value = item.lock_version;
			fields.title.value = item.title;
			if (revision) {
				fields.language.value = item.language;
				placement(item.placement);
				fields.source.value = item.source;
				remember();
				schedule();
				if (editor) {
					editor.setOption('mode', snipTidy.types[item.language]);
					editor.setValue(item.source);
				}
			}
			const url = new URL(window.location.href);
			url.searchParams.delete('new');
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
				button.textContent = 'v' + item.revision_no + ' · ' + item.updated_gmt + ' UTC';
				versions.prepend(button);
			}
			dirty = false;
			document.dispatchEvent(new CustomEvent('sniptidy:saved', { detail: { previousId } }));
			messages.textContent = snipTidy.saved;
		} catch {
			messages.textContent = snipTidy.error;
		} finally {
			enabled.forEach(el => el.disabled = false);
			if (editor) editor.setOption('readOnly', false);
			busy = false;
			buttons();
		}
	};
	window.snipTidyDraft = {
		read: () => ({
			id: Number(fields.id.value), version: Number(fields.version.value),
			position: fields.position.value, device: fields.device.value, target: fields.target.value, page_id: fields.page_id.value,
			title: fields.title.value, language: fields.language.value, source: source()
		}),
		apply: (copy, asCopy) => {
			if (asCopy) {
				window.snipTidyReview.live = null;
				fields.id.value = fields.version.value = '0';
				versions.replaceChildren();
				document.getElementById('st-lifecycle').replaceChildren();
				const url = new URL(location.href);
				url.searchParams.delete('id');
				url.searchParams.set('new', '1');
				history.replaceState(null, '', url);
			}
			fields.title.value = copy.title;
			fields.language.value = copy.language;
			placement(copy);
			area.value = copy.source;
			if (editor) {
				editor.setOption('mode', snipTidy.types[copy.language]);
				editor.setValue(copy.source);
			} else remember();
			changed();
		},
		isBusy: () => busy,
		isDirty: () => dirty,
		notice: message => { messages.textContent = message; }
	};
	document.dispatchEvent(new Event('sniptidy:ready'));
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
