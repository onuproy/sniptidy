/* global snipTidy, wp, ajaxurl */
function startSnippetEditor() {
	const form = document.getElementById('sniptidy-form');
	if (!form) return;
	const fields = form.elements;
	const lockSource = () => {
		const locked = document.getElementById('st-lifecycle').dataset.locked === '1';
		fields.source.readOnly=locked;
		editor?.setOption('readOnly',locked);
	};
	document.addEventListener('sniptidy:status',lockSource);
	queueMicrotask(lockSource);
	const messages = form.querySelector('.st-actions [role=status]');
	const versions = document.getElementById('sniptidy-history');
	// SnipTidy beta.1 (M-4): on narrow screens keep the version list folded so Placement is easy to reach.
	if (window.matchMedia?.('(max-width: 960px)').matches) versions?.closest('details')?.removeAttribute('open');
	// SnipTidy beta.1 (L-10): show Cmd instead of Ctrl in shortcut hints on macOS.
	if (/Mac|iPhone|iPad/.test(navigator.userAgentData?.platform || navigator.platform || '')) {
		form.querySelectorAll('.st-tools small, #st-undo, #st-redo').forEach(node => {
			if (node.title) node.title = node.title.replace(/Ctrl\+/g, '⌘');
			if (node.matches('small')) node.textContent = node.textContent.replace(/Ctrl ?\+ ?/g, '⌘');
		});
	}
	const editor = snipTidy.editor && window.wp?.codeEditor && wp.codeEditor.initialize(fields.source, {
		codemirror: { mode: snipTidy.types[fields.language.value], lint: false, gutters: ['CodeMirror-linenumbers','st-issues'] }
	}).codemirror;
	if (editor) editor.on('beforeChange', (cm, change) => {
		if (fields.language.value !== 'css' || change.origin !== '+input' || change.text.join('') !== '}' || cm.somethingSelected()) return;
		const {line,ch} = change.from;
		const next = cm.getLine(line).slice(ch).match(/^[ \t]*}/);
		if (next) {
			change.cancel();
			queueMicrotask(() => cm.setCursor({line,ch:ch + next[0].length}));
		} else if (/^\s*$/.test(cm.getLine(line)) && /^\s*}/.test(cm.getLine(line + 1) || '')) {
			const end = cm.getLine(line + 1).indexOf('}') + 1;
			change.update({line,ch:0},{line:line+1,ch:end},[cm.getLine(line+1).slice(0,end)]);
		}
	});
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
		php: 'echo print',
		css: 'color background background-color border-color border-radius font-family font-size font-weight font-style padding margin line-height text-align text-decoration',
		js: 'document querySelector getElementById textContent style color backgroundColor fontWeight fontSize textAlign classList add remove toggle console log',
		html: 'h1 h2 h3 h4 h5 h6 p br strong em b i span code small',
		xml: 'xml version encoding xmlns root item title link description language channel'
	};
	const colors = 'red green blue navy black white gray grey teal orange purple yellow pink coral tomato rebeccapurple currentColor #000000 #ffffff #075e54'.split(' ');
	const pixels = (max, common) => [...new Set([...common, ...Array.from({length:max}, (_, i) => i + 1)])].map(n => n + 'px');
	const spacing = ['0', ...pixels(99, [4,8,12,16,20,24,32])];
	const cssValues = {
		color: colors, background: colors, 'background-color': colors, 'border-color': colors,
		'font-family': ['Arial','Helvetica','"Open Sans"','Roboto','Inter','"Noto Sans Bengali"','"Times New Roman"','Georgia','Verdana','Tahoma','"Courier New"','system-ui','sans-serif','serif','monospace','cursive','fantasy'],
		'font-size': pixels(200, [16,14,12,18,20,24,28,32,36,40,48,56,64,72]),
		'font-weight': 'normal bold 100 200 300 400 500 600 700 800 900'.split(' '),
		'font-style': ['normal','italic'],
		'text-align': ['left','right','center','start','end','justify'],
		'text-decoration': ['none','underline','line-through'],
		'line-height': 'normal 1 1.1 1.2 1.25 1.4 1.5 1.6 1.75 2 2.5 3'.split(' '),
		'border-radius': [...spacing, '100px','999px'], margin: spacing, padding: spacing
	};
	function cssChoices(before, manual = false) {
		const start = before.lastIndexOf('{');
		if (start < 0 || before.lastIndexOf('}') > start) return null;
		const decl = before.slice(Math.max(start, before.lastIndexOf(';')) + 1);
		const colon = decl.indexOf(':');
		const key = decl.slice(0, colon).trim().toLowerCase();
		let values = Object.keys(cssValues);
		let prefix = decl.trimStart();
		// An empty declaration is a newline opportunity, not an implicit property choice.
		if (!prefix && !manual) return null;
		if (colon >= 0) {
			if (!Object.hasOwn(cssValues, key)) return null;
			values = cssValues[key];
			prefix = decl.slice(colon + 1).trimStart();
			if (key === 'font-family') prefix = prefix.slice(prefix.lastIndexOf(',') + 1).trimStart();
			if (/!\s*[a-z]*$/i.test(prefix)) {
				prefix = prefix.slice(prefix.lastIndexOf('!'));
				values = ['!important'];
			}
		}
		const clean = s => s.replace(/^["']/, '').toLowerCase();
		const list = values.filter(s => clean(s).startsWith(clean(prefix)) && s !== prefix);
		if (/^["']/.test(prefix)) return {prefix, list:list.map(s => prefix[0] + s.replace(/"/g, '') + prefix[0])};
		return {prefix, list};
	}
	function cssHints(cm, manual = false) {
		const to = cm.getCursor();
		const match = cssChoices(cm.getRange({line:0,ch:0}, to), manual === true);
		if (!match?.list.length) return null;
		const from = cm.posFromIndex(cm.indexFromPos(to) - match.prefix.length);
		const next = cm.getLine(to.line)[to.ch];
		const paired = /^["']/.test(match.prefix) && next === match.prefix[0];
		return {list:match.list, from, to:paired ? {...to, ch:to.ch+1} : to};
	}
	if (editor?.showHint) {
		const defaults = editor.getOption('hintOptions');
		const syncHints = () => editor.setOption('hintOptions', fields.language.value === 'css'
			? {...defaults, hint:cssHints, completeSingle:false} : defaults);
		syncHints();
		editor.on('optionChange', (_, option) => { if (option === 'mode') syncHints(); });
	}
	for (const prop of (document.querySelector('[data-css-extra]')?.dataset.cssExtra || '').split(' ').filter(Boolean)) cssValues[prop] = [];
	Object.assign(cssValues, {display:['flex','grid','inline-flex','inline','block','none'],position:['relative','absolute','fixed','sticky','static'],opacity:['0','0.5','1'],gap:spacing});
	const offer = document.createElement('div');
	offer.className = 'st-completions';
	(editor ? editor.getWrapperElement() : area).after(offer);
	function suggest(manual) {
		offer.replaceChildren();
		const vocabulary = words[fields.language.value];
		if (busy || !vocabulary || editor?.state?.completionActive) return;
		const css = fields.language.value === 'css';
		if (css && editor?.showHint) {
			const hint = manual ? cm => cssHints(cm, true) : cssHints;
			if (hint(editor)) editor.showHint({completeSingle:false, hint});
			return;
		}
		const end = editor ? editor.getCursor() : area.selectionStart;
		const before = editor ? editor.getRange({line:0,ch:0}, end) : area.value.slice(0, end);
		const match = css ? cssChoices(before, manual) : null;
		if (css && !match) return;
		const prefix = match ? match.prefix : before.match(/[\w-]+$/)?.[0] || '';
		if (!css && !manual && prefix.length < 2) return;
		const list = match ? match.list : vocabulary.split(' ').filter(w => w.startsWith(prefix) && w !== prefix);
		if (!list.length) return;
		const from = editor ? { line: end.line, ch: end.ch - prefix.length } : end - prefix.length;
		if (editor?.showHint && (manual || fields.language.value === 'css')) {
			editor.showHint({ completeSingle: false, hint: () => ({ list, from, to: end }) });
			return;
		}
		offer.dataset.at = editor ? end.line + ':' + end.ch : String(end);
		for (const word of list.slice(0, 20)) {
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
			if (fields.language.value === 'css' && /[;{}]\s*$/.test(change.text.join('\n'))) {
				cm.closeHint?.();
				return;
			}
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
		if (event.isComposing || editor?.state?.completionActive) return;
		if (event.key === 'Escape') offer.replaceChildren();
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
	const requested = new Set();
	async function inspect(language, code, signal) {
		const url = snipTidy.parsers?.[language];
		if (url && fields.language.value===language && !requested.has(url)) {
			requested.add(url);
			const script = document.createElement('script');
			script.src = url;
			script.onload = () => { if (fields.language.value === language) schedule(); };
			document.head.append(script);
		}
		if (language === 'html' && code.includes('<?')) return [{ line: code.split('<?')[0].split('\n').length, column: 1, message: snipTidy.phpMismatch }];
		if (language === 'php' || language === 'xml' || language === 'css' || language === 'js' || language === 'html') {
			const body = new URLSearchParams({ action: 'sniptidy_check', nonce: fields.nonce.value, language, source: code });
			const response = await fetch(ajaxurl, { method: 'POST', body, signal });
			const result = await response.json();
			if (!result.success || !Array.isArray(result.data.issues)) throw new Error(typeof result.data === 'string' ? result.data : '');
			if (language === 'html' && result.data.issues.length && window.HTMLHint) {
				const hints = window.HTMLHint.verify(code, { 'tag-pair': true });
				if (hints.length) return hints.map(m => ({line:m.line, column:m.col, message:m.message}));
			}
			if (language !== 'js' || (!window.esprima?.parseScript && !window.JSHINT)) return result.data.issues;
			if (result.data.issues.length) return result.data.issues;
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
	function publicationState(invalid, checking = false) {
		const panel = document.getElementById('st-lifecycle');
		for (const button of panel.querySelectorAll('[data-st-change="activate"]')) {
			button.disabled = dirty || invalid;
			button.title = dirty ? 'Save your changes first.' : checking ? 'Checking source…' : invalid ? 'Resolve the reported errors first.' : 'Publish saved draft';
		}
		panel.querySelector('.st-lint-hint')?.remove();
		if (invalid && panel.querySelector('[data-st-change="activate"]')) {
			const hint = document.createElement('small');
			hint.className = 'st-switch-reason st-lint-hint';
			if(checking) hint.classList.add('st-checking');
			hint.textContent = checking ? 'Checking source…' : 'Resolve the issues under Source before publishing.';
			panel.append(hint);
		}
	}
	function schedule() {
		const current = ++generation;
		clearTimeout(timer);
		controller?.abort();
		editor?.clearGutter('st-issues');
		marks.forEach(mark => mark.clear());
		marks = [];
		diagnostics.replaceChildren();
		const language = fields.language.value;
		if (language === 'text' || !source().trim()) { publicationState(false); return; }
		publicationState(true, true);
		diagnostics.textContent = snipTidy.checking;
		timer = setTimeout(async () => {
			controller = new AbortController();
			const code = source();
			const mixed = document.getElementById('st-mixed-media');
			if (mixed) mixed.hidden = !(location.protocol==='https:' && language==='html' && /(?:src|poster)\s*=\s*["']http:\/\//i.test(code));
			try {
				const reports = new TextEncoder().encode(code).length > 262144 ? [{line:1,column:1,message:'Source exceeds 256 KiB.'}] : await inspect(language, code, controller.signal);
				// SnipTidy beta.1 (M-3): show the "missing value" hint for any empty CSS value, not only at the end of the file.
				if (language === 'css') {
					for (const report of reports) {
						if (/unexpected token 'null'/i.test(report.message) || (/^\s*[\w-]+\s*:\s*(;|}|$)/m.test(code) && /unexpected token/i.test(report.message))) report.message = snipTidy.missingValue;
					}
				}
				// SnipTidy beta.1 (M-3): plain wording for HTMLHint tag-pair messages.
				if (language === 'html') {
					for (const report of reports) {
						const open = /missing: \[ <\/([\w-]+)> \]/i.exec(report.message);
						const stray = /tag must be paired, no start tag: \[ <\/([\w-]+)> \]/i.exec(report.message);
						if (open) report.message = 'The <' + open[1] + '> tag is not closed. Add </' + open[1] + '>.';
						else if (stray) report.message = '</' + stray[1] + '> has no opening <' + stray[1] + '> tag.';
					}
				}
				const issues = Array.from(new Map(reports.map(issue =>
					[[issue.line, issue.column, issue.message].join('|'), issue]
				)).values());
				if (current !== generation) return;
				publicationState(issues.length > 0);
				diagnostics.textContent = issues.length ? '' : (language === 'php' ? snipTidy.phpChecked + (code.trimStart().startsWith('<?') ? '' : ' No opening tag needed.') : snipTidy.clear);
				const lines = code.split('\n');
				for (const issue of issues.slice(0, 200)) {
					const line = Math.max(0, Math.min(lines.length - 1, (Number(issue.line) || 1) - 1));
					const indent = fields.language.value === 'css' ? lines[line].match(/^[ \t]*/)[0].length : 0;
					const ch = Math.max(indent, Math.min(lines[line].length, (Number(issue.column) || 1) - 1));
					const link = document.createElement('button');
					link.type = 'button';
					link.className = 'button-link';
					link.textContent = '× ' + (line + 1) + ':' + (ch + 1) + ' — ' + issue.message.replace(/^(CSS|HTML|JavaScript) line \d+:\s*/i, '');
					if (editor) {
						const flag = document.createElement('span');
						flag.textContent='!'; flag.className='st-line-error'; flag.title=link.textContent;
						editor.setGutterMarker(line,'st-issues',flag);
					}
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
			} catch (err) {
				if (current === generation) { diagnostics.textContent = err.message?.startsWith('Session expired') ? err.message : snipTidy.unavailable; publicationState(true); }
			}
		}, 900);
	}
	buttons();
	schedule();
	if (editor) editor.on('cursorActivity', () => {
		const pos = editor.getCursor();
		if (offer.dataset.at !== pos.line + ':' + pos.ch) offer.replaceChildren();
	});
	let baseline;
	// SnipTidy beta.1 (L-6): hidden fields that do not apply (page_id without Single, paragraph without After Paragraph) do not mark the form dirty.
	const snapshot = () => JSON.stringify([source(), ...['id','language','title','target','device','position','page_id',...Object.keys(extraRules)].map(key=>
		(key === 'page_id' && fields.target.value !== 'single') || (key === 'paragraph' && fields.position.value !== 'after_paragraph') ? '' : fields[key].value)]);
	const changed = () => {
		document.querySelector('.st-php-check')?.remove();
		if (!busy && baseline && snapshot() === baseline) {
			dirty = false;
			const panel = document.getElementById('st-lifecycle');
			panel.querySelectorAll('[data-st-change]').forEach(el=>el.disabled=false);
			panel.querySelector('.st-save-hint')?.remove();
			if (panel.querySelector('.st-original-reason')) panel.querySelector('.st-original-reason').hidden = false;
			messages.textContent = '';
			document.dispatchEvent(new Event('sniptidy:reverted'));
			schedule(); buttons(); return;
		}
		const panel = document.getElementById('st-lifecycle');
		if (panel && !panel.querySelector('.st-save-hint')) {
			const controls = panel.querySelectorAll('[data-st-change]');
			for (const control of controls) { control.disabled = true; control.title = 'Save your changes first.'; }
			if (controls.length) {
				const hint = document.createElement('small');
				hint.className = 'st-switch-reason st-save-hint';
				hint.setAttribute('role', 'status');
				hint.textContent = snipTidy.saveControls;
				const previous = panel.querySelector('.st-switch-reason');
				if (previous) {
					previous.classList.add('st-original-reason');
					previous.hidden = true;
					panel.append(hint);
				} else panel.append(hint);
			}
		}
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
	const extraRules = { paragraph: '1', audience: 'all', content_type: 'all', exclude_ids: '', start_at: '', end_at: '' };
	const rememberedPositions = new Map();
	function placement(values) {
		if(values) rememberedPositions.clear();
		fields.language.dataset.language = fields.language.value;
		const css = fields.language.value === 'css';
		const select = fields.position;
		if (values) {
			select.value = values.position || (css ? 'head' : 'footer');
			fields.target.value = values.target || 'all';
			fields.device.value = values.device || 'all';
			fields.page_id.value = values.page_id || '';
			for (const [key, fallback] of Object.entries(extraRules)) fields[key].value = values[key] || fallback;
		}
		const switching = !values && select.dataset.lang && select.dataset.lang !== fields.language.value;
		if (switching) rememberedPositions.set(select.dataset.lang,{position:select.value,paragraph:fields.paragraph.value});
		select.dataset.lang = fields.language.value;
		if (switching && fields.language.value === 'xml') messages.textContent = 'XML is draft-only. Placement and conditions retained.';
		if (switching && fields.language.value !== 'xml') {
			const old = select.selectedOptions[0];
			const compatible = css ? ['head','footer'] : fields.language.value === 'js' ? ['body','footer'] : Array.from(select.options,o=>o.value).filter(v=>v!=='head');
			const previous = rememberedPositions.get(fields.language.value);
			if (previous && compatible.includes(previous.position)) {
				const before = old?.dataset.original || old?.text;
				select.value = previous.position;
				fields.paragraph.value = previous.paragraph;
				messages.textContent = 'Insert At: ' + before + ' → ' + (select.selectedOptions[0].dataset.original || select.selectedOptions[0].text) + (previous.position==='after_paragraph' ? ' · Paragraph ' + previous.paragraph : '') + '. Other rules kept.';
			} else if (!compatible.includes(select.value)) {
				const from = old?.dataset.original || old?.text || select.value;
				select.value = css ? 'head' : 'footer';
				// SnipTidy beta.1 (L-5): say why the position moved.
				messages.textContent = 'Insert At changed from ' + from + ' to ' + (css?'Site Head (<head>)':'Footer') + ' because ' + fields.language.value.toUpperCase() + ' cannot be placed there. Other rules kept.';
			} else messages.textContent = 'Language changed. Placement and conditions kept.';
		}
		const js = fields.language.value === 'js';
		document.getElementById('st-preview-label').textContent = snipTidy.previewLabel;
		document.getElementById('st-paragraph-note').hidden = select.value !== 'after_paragraph';
		const content = ['text', 'html', 'php'].includes(fields.language.value);
		for (const option of select.options) {
			// SnipTidy beta.2 (D19): keep hooks that block themes never run disabled, whatever the language.
			option.disabled = option.dataset.stThemeOff === '1' || (option.value === 'head' ? !css : option.value !== 'footer' && !content && !(js && option.value === 'body'));
		}
		for (const option of select.options) {
			if (!option.dataset.original) option.dataset.original = option.text;
			option.text = option.dataset.original + (option.disabled && option.dataset.stThemeOff !== '1' ? ' · unavailable for ' + fields.language.value.toUpperCase() : '');
		}
		form.querySelectorAll('[data-help-lang]').forEach(el => el.hidden = el.dataset.helpLang !== fields.language.value);
		const supported = ['css','html','text','js','php'].includes(fields.language.value);
		document.getElementById('st-offline-help').hidden = supported;
		document.getElementById('st-publication-help').hidden = !supported;
		const previewButton=document.getElementById('st-preview');
		previewButton.style.visibility = supported ? '' : 'hidden';
		
		const embed = form.querySelector('[data-embed]');
		embed.parentElement.hidden = select.value !== 'shortcode';
		embed.placeholder = Number(fields.id.value) ? '' : 'Save a draft to get your shortcode';
		embed.value = Number(fields.id.value) ? '[sniptidy id="' + fields.id.value + '"]' : '';
		fields.paragraph.parentElement.hidden = select.value !== 'after_paragraph';
		fields.paragraph.required = !fields.paragraph.parentElement.hidden;
		// Preserve the paragraph while another placement is selected.
		if (values) form.querySelector('.st-conditions').open = ['audience','content_type','start_at','end_at','exclude_ids'].some(k => fields[k].value !== extraRules[k]);
		const single = fields.target.value === 'single';
		fields.page_id.parentElement.hidden = !single;
		fields.page_id.required = single;
		// Keep the previous selection. Placement::parse ignores it outside single targeting.
		form.querySelector('.st-placement').hidden = !supported;
	}
	placement();
	baseline = snapshot();
	form.addEventListener('change', event => {
		if (event.target === fields.language || event.target === fields.target || event.target === fields.position) placement();
	});
	function liveMarker() {
		for (const b of versions.querySelectorAll('[data-rev]')) {
			b.parentElement.querySelectorAll('.st-live-marker,.st-current-marker').forEach(m=>m.remove());
			if (b === versions.querySelector('[data-rev]')) {
				const current=document.createElement('strong'); current.className='st-current-marker'; current.textContent='Current draft'; b.before(current);
			}
			if (Number(b.dataset.number) === Number(window.snipTidyReview?.live?.revision_no)) {
				const tag = document.createElement('strong');
				tag.className = 'st-live-marker'; tag.textContent = 'Live'; b.before(tag);
			}
		}
	}
	liveMarker();
	document.addEventListener('sniptidy:saved', liveMarker);
	document.addEventListener('sniptidy:status', () => { liveMarker(); schedule(); });
	document.addEventListener('sniptidy:preview-closed', () => schedule());
	let ruleTimer, ruleGeneration = 0;
	const checkRules = async () => {
		const generation = ++ruleGeneration;
		const body = new URLSearchParams({action:'sniptidy_lookup',inspect_rules:'1',nonce:fields.nonce.value});
		for (const key of ['language','position','target','device','page_id',...Object.keys(extraRules)]) body.set(key,fields[key].value);
		const result = await (await fetch(ajaxurl,{method:'POST',body})).json();
		if (!result.success || generation !== ruleGeneration) return null;
		const {count,warnings} = result.data;
		const note = document.getElementById('st-paragraph-note');
		if (fields.paragraph.getAttribute('aria-invalid') !== 'true') note.textContent = count === null ? 'Output requires enough paragraphs in the main content.' : 'Top-level paragraphs: ' + count + (Number(fields.paragraph.value)>count ? '. This position is beyond the saved content.' : '');
		const panel = document.getElementById('st-lifecycle');
		if (panel) {
			panel.querySelectorAll('.st-rule-warning').forEach(n=>n.remove());
			for(const warning of warnings) {
				const el=document.createElement('p');
				el.className='st-rule-warning st-unpublished';
				el.setAttribute('role','status');
				el.textContent=warning;
				const summary = panel.querySelector('.st-revision-summary');
				if(summary) summary.before(el); else panel.append(el);
			}
		}
		return warnings;
	};
	window.snipTidyRuleCheck = async () => { clearTimeout(ruleTimer); return checkRules(); };
	function queueRules() {
		clearTimeout(ruleTimer); ++ruleGeneration;
		if (fields.language.value !== 'xml') ruleTimer = setTimeout(()=>checkRules().catch(()=>{}),350);
	}
	form.addEventListener('input',e=>{if(e.target.closest('.st-placement')) queueRules();});
	const summary = document.createElement('p');
	summary.className = 'st-rule-summary';
	form.querySelector('.st-editor-head').append(summary);
	function describe(event) {
		if (event?.type !== "sniptidy:changed") queueRules();
		const label = field => field.selectedOptions[0]?.textContent;
		summary.replaceChildren();
		const add = (name, icon, value) => {
			if (!value) return;
			const chip = document.createElement('span');
			chip.title = name;
			const glyph = document.createElement('span');
			glyph.className = 'dashicons dashicons-' + icon;
			glyph.setAttribute('aria-hidden','true');
			const caption = document.createElement('span');
			caption.className = 'screen-reader-text';
			caption.textContent = name + ': ';
			chip.append(glyph, caption, document.createTextNode(value));
			summary.append(chip);
		};
		if (fields.language.value === 'xml') return add('Status','edit','Draft only');
		add('Insert At','location-alt',label(fields.position));
		add('Show On','admin-site',label(fields.target) + (fields.target.value === 'single' && fields.page_id.value ? ' #' + fields.page_id.value : ''));
		add('Audience','groups',label(fields.audience));
		add('Content Type','media-document',label(fields.content_type));
		const device = fields.device.value;
		add('Screen Width',device === 'mobile' ? 'smartphone' : 'desktop',device === 'all' ? 'All Screens' : device === 'mobile' ? 'Mobile Only' : 'Desktop Only');
		if (fields.exclude_ids.value) add('Excluded IDs','dismiss','Excluding ' + fields.exclude_ids.value);
		if (fields.start_at.value) add('Start At','calendar-alt','From ' + fields.start_at.value.replace('T',' '));
		if (fields.end_at.value) add('End At','clock','Until ' + fields.end_at.value.replace('T',' '));
	}
	form.addEventListener('change',describe);
	for (const event of ['sniptidy:saved','sniptidy:changed']) document.addEventListener(event,describe);
	describe();
	const embed = form.querySelector('[data-embed]');
	const copy = document.createElement('button');
	copy.type = 'button'; copy.className = 'button st-copy-shortcode'; copy.textContent = 'Copy Shortcode';
	copy.onclick = async () => {
		if (!embed.value) { messages.textContent = 'Save Draft first.'; return; }
		try { await navigator.clipboard.writeText(embed.value); messages.textContent = 'Shortcode copied.'; }
		catch { embed.select(); messages.textContent = 'Copy the selected shortcode.'; }
	};
	const embedHint = document.createElement('small');
	embedHint.textContent = 'Show On and all other conditions still apply wherever this shortcode is used.';
	copy.style.width = '100%';
	embed.parentElement.append(copy,embedHint);
	function picker(input,multiple) {
		const box = document.createElement('div');
		input.parentElement.after(box);
		const search = document.createElement('input');
		search.type = 'search'; search.placeholder = multiple ? 'Exclude by title or ID' : 'Find a page or post by title or ID';
		search.setAttribute('aria-label',search.placeholder);
		const choices = document.createElement('div'), selection = document.createElement('div');
		input.hidden = true;
		input.picker = search;
		box.append(selection,search,choices);
		let generation = 0, timer;
		const names = new Map();
		async function lookup(q,id,ids='') {
			const body = new URLSearchParams({action:'sniptidy_lookup',nonce:fields.nonce.value,q,id,ids});
			const r = await (await fetch(ajaxurl,{method:'POST',body})).json();
			if (!r.success) { if (typeof r.data === 'string') messages.textContent = r.data; throw Error(); }
			for (const item of r.data) names.set(String(item.id),item.title);
			return r.data;
		}
		const ids = () => input.value.split(',').map(i=>i.trim()).filter(Boolean);
		function select(values) {
			input.value = values.join(',');
			input.removeAttribute('aria-invalid');
			search.removeAttribute('aria-invalid');
			input.dispatchEvent(new Event('input',{bubbles:true}));
			input.dispatchEvent(new Event('change',{bubbles:true}));
		}
		function draw() {
			box.hidden = input.parentElement.hidden;
			selection.replaceChildren();
			for (const id of ids()) {
				const chip = document.createElement('button');
				chip.type = 'button'; chip.className = 'button';
				chip.textContent = (names.get(id) || '#'+id) + ' ×';
				chip.onclick = () => select(ids().filter(x=>x!==id));
				selection.append(chip);
			}
		}
		async function refresh() {
			draw();
			const id = input.value;
			const missing = ids().filter(n=>!names.has(n));
			if (missing.length) {
				try {
					for (let offset=0;offset<missing.length;offset+=100) {
						const batch=missing.slice(offset,offset+100);
						await lookup('',0,batch.join(','));
						for (const n of batch) if (!names.has(n)) names.set(n,'Unknown or inaccessible #'+n);
					}
					if (id===input.value) draw();
				} catch { input.hidden=false; }
			}
		}
		search.onkeydown = e => { if (e.key==='Enter') e.preventDefault(); };
		search.oninput = () => {
			const current = ++generation;
			clearTimeout(timer); choices.replaceChildren();
			if (!search.value.trim()) return;
			timer = setTimeout(async () => {
				try {
					const results = await lookup(search.value,0);
					if (current !== generation) return;
					if (!results.length) choices.textContent = 'No matching pages or posts.';
					for (const item of results) {
						const option = document.createElement('button');
						option.type='button'; option.className='button'; option.textContent = item.title+' #'+item.id;
						option.onclick=()=>{names.set(String(item.id),item.title);select([...new Set([...(multiple?ids():[]),String(item.id)])]);search.value=''; choices.replaceChildren();};
						choices.append(option);
					}
				} catch { input.hidden=false; choices.textContent = 'Search unavailable. Enter the ID directly.'; }
			},250);
		};
		form.addEventListener('change',refresh);
		document.addEventListener('sniptidy:saved',refresh);
		document.addEventListener('sniptidy:changed',draw);
		refresh();
	}
	picker(fields.page_id,false);
	picker(fields.exclude_ids,true);
	function restoreChoice(headingText) {
		return new Promise(resolve => {
			const dialog = document.createElement('dialog');
			dialog.className = 'st-dialog';
			dialog.setAttribute('aria-label',headingText);
			dialog.classList.add('st-restore');
			const heading = document.createElement('h2'); heading.textContent=headingText; dialog.append(heading);
			const message = document.createElement('p');
			message.textContent = (dirty ? 'Unsaved changes will be replaced. ' : '') + 'Code only keeps your saved title, language, placement and audience. Code + settings also restores the old title, language, placement, screen width, schedule, audience, content type and excluded IDs. Publishing later may change who sees it.';
			dialog.append(message);
			for (const [value,label] of [['cancel','Cancel'],['code','Restore code only'],['all','Restore code + settings']]) {
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'button';
				if(value==='all') button.classList.add('button-primary');
				button.textContent = headingText.startsWith('Copy') ? label.replace('Restore','Copy') : label;
				button.onclick = () => dialog.close(value);
				dialog.append(button);
			}
			dialog.onclose = () => { dialog.remove(); resolve(dialog.returnValue); };
			// SnipTidy beta.1 (L-3): mount inside .st-app so the SnipTidy button colours apply (not WordPress blue).
			(document.querySelector('.st-app') || document.body).append(dialog);
			dialog.showModal();
		});
	}
	const request = async (revision, trigger = null) => {
		offer.replaceChildren();
		if (document.getElementById('st-lifecycle').dataset.locked==='1' || form.inert || form.querySelector('section').inert || busy) return;
		if (!revision && fields.language.value !== 'xml' && fields.position.value==='after_paragraph' && !/^[1-9]\d{0,2}$/.test(fields.paragraph.value)) {
			fields.paragraph.setAttribute('aria-invalid','true');
			document.getElementById('st-paragraph-note').textContent='Enter a paragraph number from 1 to 999.';
			fields.paragraph.focus();
			return;
		}
		fields.paragraph.removeAttribute('aria-invalid');
		document.getElementById('st-paragraph-note').textContent='Output requires at least this many paragraphs in the main content.';
		const data = new URLSearchParams(new FormData(form));
		data.set('position', fields.position.value);
		data.set('action', revision ? 'sniptidy_restore' : 'sniptidy_save');
		data.set('source', editor ? editor.getValue() : fields.source.value);
		// SnipTidy beta.1 (L-3): the dialog title follows the button that opened it.
		const copyLive = Boolean(revision && trigger && trigger.hasAttribute('data-copy-live'));
		const checkedPhp = Boolean(revision && trigger && trigger.closest('.st-php-check'));
		if (revision) {
			const number=versions.querySelector('[data-rev="'+revision+'"]')?.dataset.number || '';
			const choice = await restoreChoice((copyLive ? 'Copy Live' : checkedPhp ? 'Restore Checked PHP' : 'Restore') + (number?' v'+number:'') + ' as Draft');
			if (!choice || choice === 'cancel') return;
			data.set('revision_id', revision);
			data.set('code_only', choice === 'code' ? '1' : '0');
		}
		busy = true;
		form.setAttribute('aria-busy','true');
		messages.textContent = snipTidy.pending;
		const enabled = form.querySelectorAll('button:enabled,input:enabled,select:enabled,textarea:enabled');
		enabled.forEach(el => el.disabled = true);
		const scroll = editor?.getScrollInfo?.();
		if (editor) editor.setOption('readOnly', true);
		try {
			form.querySelectorAll('[aria-invalid=true]').forEach(el => el.removeAttribute('aria-invalid'));
			const send = () => fetch(ajaxurl, { method: 'POST', body: data });
			let response = await send();
			const latest = Number(response.headers.get('X-SnipTidy-Version'));
			if (!revision && response.status === 409 && latest > 0 && await window.snipTidyConfirm('A newer draft exists. Save your edits and settings as the next revision? The other revision stays in history. Live output will not change.')) {
				data.set('version', String(latest));
				response = await send();
			}
			const result = await response.json();
			if (!result.success) {
				const field = fields.namedItem(response.headers.get('X-SnipTidy-Field') || '');
				if (field?.closest) {
					const section = field.closest('details');
					if (section) section.open = true;
					const target = field === area && editor ? editor.getWrapperElement() : field.picker || field;
					target.setAttribute('aria-invalid','true');
					target.scrollIntoView({block:'nearest'});
				}
				messages.textContent = typeof result.data === 'string' ? result.data : snipTidy.error;
				return;
			}
			const item = result.data;
			window.snipTidyReview.live = item.live;
			const previousId = Number(fields.id.value);
			fields.id.value = item.id;
			placement();
			
			fields.version.value = item.lock_version;
			fields.title.value = item.title;
			if (revision) {
				fields.language.value = item.language;
				placement(item.placement);
				fields.source.value = item.source;
				remember();
				if (editor) {
					editor.setOption('mode', snipTidy.types[item.language]);
					editor.setValue(item.source);
				}
				schedule();
			}
			const url = new URL(window.location.href);
			url.searchParams.delete('new');
			url.searchParams.set('id', item.id);
			history.replaceState(null, '', url);
			const recent = document.getElementById('sniptidy-recent');
			recent.innerHTML = item.recent;
			recent.scrollTop = 0;
			if (!versions.querySelector('[data-rev="' + item.draft_id + '"]')) {
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'button';
				button.dataset.rev = item.draft_id;
				button.dataset.number = item.revision_no;
				button.textContent = 'Restore'; button.title='Restore this version as a draft';
				const row = document.createElement('div'); row.className='st-history-row';
				const meta = document.createElement('span');
				meta.textContent = 'v' + item.revision_no + ' · ' + item.authorName + ' · ' + item.localTime;
				const detail=document.createElement('small'); detail.textContent=item.change_label || '';
				meta.append(detail);
				row.append(meta,button); versions.prepend(row);
				for (const old of versions.querySelectorAll('[data-rev]')) {
					if (Number(old.dataset.number) <= item.revision_no - Number(versions.dataset.limit || 20) && Number(old.dataset.rev) !== Number(item.active_id)) old.parentElement.remove();
				}
			}
			dirty = false;
			document.getElementById('st-lifecycle').innerHTML = item.controls;
			publicationState(true, true);
			schedule();
			document.dispatchEvent(new CustomEvent('sniptidy:saved', { detail: { previousId } }));
			baseline = snapshot();
			messages.textContent = revision ? (copyLive ? 'Live version copied to draft.' : 'Revision restored as a draft. Live output unchanged.') : snipTidy.saved + (data.get('title') !== item.title && !revision ? ' Title formatting was removed.' : '');
			if (revision) {
				messages.scrollIntoView({block:'nearest'});
				setTimeout(()=>{if(messages.textContent.startsWith('Revision restored')) messages.textContent='';},5000);
			}
		} catch {
			messages.textContent = snipTidy.error;
		} finally {
			enabled.forEach(el => el.disabled = false);
			if (editor) editor.setOption('readOnly', false);
			if (scroll && !revision) editor.scrollTo(scroll.left,scroll.top);
			busy = false;
			form.removeAttribute('aria-busy');
			buttons();
		}
	};
	window.snipTidyDraft = {
		read: () => ({
			id: Number(fields.id.value), version: Number(fields.version.value),
			...Object.fromEntries(Object.keys(extraRules).map(k => [k, fields[k].value])),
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
	form.addEventListener('click', event => {
		const recovery = event.target.closest('button[data-recover-revision]');
		if (recovery) request(recovery.dataset.recoverRevision, recovery);
	});
	versions.onclick = event => {
		const revision = event.target.closest('button[data-rev]');
		if (revision) request(revision.dataset.rev);
	};
	form.addEventListener('keydown', event => {
		if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
			event.preventDefault();
			if (!busy) form.requestSubmit();
		}
	}, true);
 }
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', startSnippetEditor, {once:true});
else startSnippetEditor();
