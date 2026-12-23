/* global ajaxurl, snipTidyControls, wp */
(() => {
	const { __ } = wp.i18n;
	const element = (tag, parent, text, name) => {
		const node = document.createElement(tag);
		if (text !== undefined) node.textContent = text;
		if (name) node.className = name;
		parent.append(node);
		return node;
	};

	// Bound both the LCS table and rendered output for large, valid drafts.
	function diff(left, right) {
		const a = left === '' ? [] : left.split(/\r?\n/);
		const b = right === '' ? [] : right.split(/\r?\n/);
		let first = 0, endA = a.length, endB = b.length;
		while (first < endA && first < endB && a[first] === b[first]) first++;
		while (first < endA && first < endB && a[endA - 1] === b[endB - 1]) {
			endA--;
			endB--;
		}
		const stride = endB - first + 1;
		const size = (endA - first + 1) * stride;
		const index = (i, j) => (i - first) * stride + j - first;
		const counts = size <= 1000000 ? new Uint32Array(size) : null;
		if (counts) {
			for (let i = endA - 1; i >= first; i--) {
				for (let j = endB - 1; j >= first; j--) {
					counts[index(i, j)] = a[i] === b[j]
						? 1 + counts[index(i + 1, j + 1)]
						: Math.max(counts[index(i + 1, j)], counts[index(i, j + 1)]);
				}
			}
		}
		const lines = [];
		let i = first, j = first;
		while (i < endA || j < endB) {
			if (counts && i < endA && j < endB && a[i] === b[j]) {
				i++;
				j++;
			} else if (j === endB || (i < endA && (!counts || counts[index(i + 1, j)] >= counts[index(i, j + 1)]))) {
				lines.push('- ' + (i + 1) + '   ' + a[i++]);
			} else {
				lines.push('+ ' + (j + 1) + '   ' + b[j++]);
			}
		}
		return { lines, coarse: !counts };
	}

	function versionPicker(panel, draft) {
		const choices = [...document.querySelectorAll('#sniptidy-history [data-rev]')];
		const selectors = element('div',panel,undefined,'st-preview-tools st-version-picker');
		const left = element('select',selectors); left.setAttribute('aria-label','Compare from');
		const right = element('select',selectors); right.setAttribute('aria-label','Compare to');
		if (window.snipTidyReview?.live) left.add(new Option('Live','live'));
		right.add(new Option('Editor','editor'));
		for (const b of choices) for (const s of [left,right]) s.add(new Option('v'+b.dataset.number+(Number(b.dataset.number)===Number(window.snipTidyReview?.live?.revision_no)?' · Live':''),b.dataset.rev));
		if (!window.snipTidyReview?.live && choices.length > 1) left.selectedIndex = 1;
		const result = element('div',panel);
		let generation = 0;
		async function read(value) {
			if (value === 'live') return window.snipTidyReview.live;
			if (value === 'editor') return draft;
			const body = new URLSearchParams({action:'sniptidy_lookup',nonce:snipTidyControls.nonce,id:draft.id,rev:value});
			const data = await (await fetch(ajaxurl,{method:'POST',body})).json();
			if (!data.success) throw Error();
			return data.data;
		}
		async function render() {
			const current = ++generation;
			result.textContent = 'Loading…';
			if (!left.value) { result.textContent = 'Save a draft first.'; return; }
			try {
				const [a,b] = await Promise.all([read(left.value),read(right.value)]);
				if (generation !== current) return;
				result.replaceChildren();
				compare(result,{...b.placement,...b},a,left.selectedOptions[0].text,right.selectedOptions[0].text);
			} catch { if (generation === current) result.textContent = 'Unable to load revisions.'; }
		}
		left.onchange = right.onchange = render;
		render();
	}
	function compare(panel, draft, live, fromLabel, toLabel) {
		const table = element('table', panel);
		const header = element('tr', element('thead', table));
		element('th', header, __('Setting', 'sniptidy'));
		element('th', header, fromLabel);
		element('th', header, toLabel);
		const body = element('tbody', table);
		const settings = [
			['title', __('Title', 'sniptidy')],
			['language', __('Language', 'sniptidy')],
			['position', __('Insert At', 'sniptidy')],
			['target', __('Show On', 'sniptidy')],
			['page_id', __('Page or Post ID', 'sniptidy')],
			['paragraph', __('Paragraph Number', 'sniptidy')],
			['audience', __('Audience', 'sniptidy')],
			['content_type', __('Content Type', 'sniptidy')],
			['exclude_ids', __('Excluded IDs', 'sniptidy')],
			['start_at', __('Start At', 'sniptidy')],
			['end_at', __('End At', 'sniptidy')],
			['device', __('Screen Width', 'sniptidy')]
		];
		const value = (data, key) => {
			if (key === 'paragraph' && data.position !== 'after_paragraph') return '—';
			if (key === 'page_id' && data.target !== 'single') return '—';
			const field = document.getElementById('sniptidy-form').elements[key];
			if (key === 'device') return Array.from(field).find(o => o.value === data[key])?.parentElement.textContent.trim() || '—';
			const option = Array.from(field?.options || []).find(o => o.value === data[key]);
			return option?.textContent || String(data[key] ?? '').trim() || '—';
		};
		for (const [key, label] of settings) {
			const before = value({ ...live.placement, title:live.title ?? live.placement?.title, language: live.language }, key);
			const after = value(draft, key);
			const row = element('tr', body);
			element('th', row, label).scope = 'row';
			element('td', row, before);
			element('td', row, after);
			if (before !== after) row.className = 'st-modified';
		}
		const { lines, coarse } = diff(live.source, draft.source);
		if (!lines.length) {
			element('p', panel, __('Code is unchanged.', 'sniptidy'));
			return;
		}
		element('p', panel, __('− Removed lines     + Added lines', 'sniptidy'));
		if (coarse) element('p', panel, __('Large change shown as a single replacement.', 'sniptidy'));
		const output = element('pre', panel);
		output.dir = 'ltr';
		output.tabIndex = 0;
		// Group runs to keep large diffs inexpensive.
		const groups = [];
		for (const line of lines) {
			if (!groups.length || groups[groups.length - 1][0][0] !== line[0]) groups.push([]);
			groups[groups.length - 1].push(line);
		}
		for (const group of groups) {
			element('span', output, group.join('\n'), group[0][0] === '+' ? 'st-added' : 'st-removed');
		}
	}

	async function preview(panel, draft, signal) {
		const status = element('p', panel, __('Checking draft…', 'sniptidy'));
		status.setAttribute('role', 'status');
		const fallback = __('Preview unavailable. No changes were published.', 'sniptidy');
		try {
			const body = new URLSearchParams({ ...draft, action: 'sniptidy_preview', nonce: snipTidyControls.nonce });
			const response = await fetch(ajaxurl, { method: 'POST', body, signal, cache: 'no-store' });
			const result = await response.json();
			if (signal.aborted) return;
			if (!response.ok || !result.success || typeof result.data?.html !== 'string') {
				status.textContent = typeof result.data === 'string' ? result.data : fallback;
				return;
			}
			const looksLikeCSS = ['text','html'].includes(draft.language) && /^[^{}<>]+\{[^{}]*:[^{}]*\}/.test(draft.source.trim());
			status.textContent = looksLikeCSS
				? __('This looks like CSS. Select CSS in the editor to apply these styles.', 'sniptidy')
				: draft.language === 'php'
					? __('Private sample only. Page and audience rules are not simulated. Nothing was published.', 'sniptidy')
					: __('Private sample · External images and fonts are blocked. Your site is unchanged.', 'sniptidy');
			if (draft.position==='after_paragraph' && Number(draft.paragraph)>2) status.textContent='The sample has two paragraphs. Your selected paragraph is outside this preview.';
			status.className = looksLikeCSS || (draft.position==='after_paragraph' && Number(draft.paragraph)>2) ? 'st-preview-hint' : 'st-preview-caption';
			const tools = element('div', panel, undefined, 'st-preview-tools');
			const modes = element('div', tools, undefined, 'st-device-modes');
			modes.setAttribute('role', 'group');
			modes.setAttribute('aria-label', __('Preview Width', 'sniptidy'));
			const info = element('span', tools, '', 'st-preview-size');
			const toggle = element('button', tools, __('Show Original', 'sniptidy'), 'button');
			toggle.type = 'button';
			toggle.classList.add('st-view-toggle');
			toggle.hidden = !result.data.original;
			const wrap = element('div', panel, undefined, 'st-frame-wrap');
			const frame = document.createElement('iframe');
			frame.title = __('Isolated draft preview', 'sniptidy');
			frame.setAttribute('sandbox', draft.language === 'js' ? 'allow-scripts' : '');
			frame.referrerPolicy = 'no-referrer';
			let width = draft.device === 'mobile' ? 390 : draft.device === 'desktop' ? 1200 : 0;
			let original = false;
			const fit = () => {
				const available = wrap.clientWidth;
				if (!available || !wrap.clientHeight) return;
				const size = width || available;
				const scale = Math.min(1, available / size);
				frame.style.width = size + 'px';
				frame.style.height = Math.floor(wrap.clientHeight / scale) + 'px';
				frame.style.left = Math.max(0, (available - size) / 2) + 'px';
				frame.style.transform = 'scale(' + scale + ')';
				info.textContent = draft.language.toUpperCase() + ' · ' + size + 'px · ' + Math.round(scale * 100) + '%';
			};
			const render = () => {
				fit();
				frame.srcdoc = original ? result.data.original : result.data.html;
			};
			for (const [label, size] of [[__('Fit', 'sniptidy'),0],[__('Desktop', 'sniptidy'),1200],[__('Tablet', 'sniptidy'),768],[__('Mobile', 'sniptidy'),390]]) {
				const choice = element('button', modes, label);
				choice.type = 'button';
				choice.setAttribute('aria-pressed', String(size === width));
				choice.onclick = () => {
					width = size;
					for (const child of modes.children) child.setAttribute('aria-pressed', String(child === choice));
					render();
				};
			}
			toggle.onclick = () => {
				original = !original;
				toggle.textContent = original ? __('Show Draft', 'sniptidy') : __('Show Original', 'sniptidy');
				render();
			};
			wrap.append(frame);
			render();
			const observer = new ResizeObserver(fit);
			observer.observe(wrap);
			signal.addEventListener('abort', () => observer.disconnect(), { once: true });
		} catch {
			if (!signal.aborted) status.textContent = fallback;
		}
	}

	document.addEventListener('click', event => {
		const button = event.target.closest('#st-preview, #st-compare');
		const api = window.snipTidyDraft;
		if (!button || !api) return;
		event.preventDefault();
		if (api.isBusy() || document.querySelector('dialog.st-review')) return;
		const isPreview = button.id === 'st-preview';
		const draft = isPreview ? api.read() : null;
		const dialog = element('dialog', document.body, undefined, 'st-review');
		const header = element('header', dialog);
		const title = element('h2', header, isPreview ? __('Private Preview', 'sniptidy') : __('Compare Versions', 'sniptidy'));
		title.id = 'st-review-title';
		dialog.setAttribute('aria-labelledby', title.id);
		const close = element('button', header, __('Close', 'sniptidy'), 'button');
		close.type = 'button';
		const icon = document.createElement('span');
		icon.setAttribute('aria-hidden', 'true');
		icon.textContent = '×';
		close.prepend(icon);
		close.onclick = () => dialog.close();
		const panel = element('div', dialog, undefined, 'st-review-body');
		const controller = new AbortController();
		dialog.onclose = () => {
			controller.abort();
			dialog.remove();
			if (isPreview) document.dispatchEvent(new Event('sniptidy:preview-closed'));
			button.focus({ preventScroll: true });
		};
		dialog.showModal();
		if (isPreview) preview(panel, draft, controller.signal);
		else versionPicker(panel, api.read());
	});
})();
