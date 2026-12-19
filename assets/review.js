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

	function compare(panel, draft) {
		const live = draft.id && window.snipTidyReview?.live;
		if (!live) {
			element('p', panel, __('No live version to compare. Use Preview to check this draft.', 'sniptidy'));
			return;
		}
		const table = element('table', panel);
		const header = element('tr', element('thead', table));
		element('th', header, __('Setting', 'sniptidy'));
		element('th', header, __('Live', 'sniptidy') + ' v' + live.revision_no);
		element('th', header, __('Editor', 'sniptidy'));
		const body = element('tbody', table);
		const settings = [
			['language', __('Language', 'sniptidy')],
			['position', __('Insert At', 'sniptidy')],
			['target', __('Show On', 'sniptidy')],
			['page_id', __('Page or Post ID', 'sniptidy')],
			['device', __('Screen', 'sniptidy')]
		];
		const value = (data, key) => {
			if (key === 'page_id' && data.target !== 'single') return '—';
			const field = document.getElementById('sniptidy-form').elements[key];
			if (key === 'device') return Array.from(field).find(o => o.value === data[key])?.parentElement.textContent.trim() || '—';
			const option = Array.from(field?.options || []).find(o => o.value === data[key]);
			return option?.textContent || String(data[key] ?? '—');
		};
		for (const [key, label] of settings) {
			const before = value({ ...live.placement, language: live.language }, key);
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
		element('p', panel, __('− Live lines removed     + Editor lines added', 'sniptidy'));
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
			status.textContent = __('Private sample only. Page and theme conditions may differ on your site.', 'sniptidy');
			const label = element('label', panel, __('Preview Width', 'sniptidy'));
			const select = element('select', label);
			select.add(new Option(__('Fit panel', 'sniptidy'), '100%'));
			select.add(new Option(__('Mobile · 390px', 'sniptidy'), '390px'));
			select.add(new Option(__('Desktop · 1200px', 'sniptidy'), '1200px'));
			const wrap = element('div', panel, undefined, 'st-frame-wrap');
			const frame = document.createElement('iframe');
			frame.title = __('Isolated draft preview', 'sniptidy');
			frame.setAttribute('sandbox', '');
			frame.referrerPolicy = 'no-referrer';
			frame.srcdoc = result.data.html;
			select.value = draft.device === 'mobile' ? '390px' : draft.device === 'desktop' ? '1200px' : '100%';
			select.onchange = () => { frame.style.width = select.value; };
			select.onchange();
			wrap.append(frame);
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
		const dialog = element('dialog', document.body, undefined, 'st-review');
		const header = element('header', dialog);
		const title = element('h2', header, isPreview ? __('Private Preview', 'sniptidy') : __('Compare with Live', 'sniptidy'));
		title.id = 'st-review-title';
		dialog.setAttribute('aria-labelledby', title.id);
		const close = element('button', header, __('Close', 'sniptidy'), 'button');
		close.type = 'button';
		close.onclick = () => dialog.close();
		const panel = element('div', dialog, undefined, 'st-review-body');
		const controller = new AbortController();
		dialog.onclose = () => {
			controller.abort();
			dialog.remove();
			button.focus({ preventScroll: true });
		};
		dialog.showModal();
		if (isPreview) preview(panel, api.read(), controller.signal);
		else compare(panel, api.read());
	});
})();
