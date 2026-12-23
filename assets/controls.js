/* global ajaxurl, snipTidyControls */
(() => {
	const labels = snipTidyControls;
	const app = document.querySelector('.st-app');
	if (!app) return;
	function showLocalTimes(root) {
		const times = root.querySelectorAll('time.st-local-time');
		if (!times.length || typeof Intl === 'undefined') return;
		const format = new Intl.DateTimeFormat(undefined, { year:'numeric', month:'short', day:'numeric', hour:'numeric', minute:'2-digit' });
		for (const time of times) {
			const instant = new Date(time.dateTime);
			if (!Number.isFinite(instant.getTime())) continue;
			time.textContent = format.format(instant);
			time.title = format.resolvedOptions().timeZone + ' · ' + time.dateTime;
		}
	}
	showLocalTimes(app);
	// Keep unrelated notices accessible outside the editor toolbar.
	function groupNotices() {
		// SnipTidy beta.1 (M-1): never collect SnipTidy's own feedback (for example "Snippet output resumed.").
		const notices = document.querySelectorAll?.('#wpbody-content > .notice:not(.notice-error,.st-feedback),.st-app > .notice:not(.inline,.notice-error,.st-feedback),.st-top > .notice:not(.notice-error,.st-feedback)');
		if (!notices?.length) return;
		const group = document.createElement('details');
		const heading = document.createElement('summary');
		heading.textContent='WordPress notices ('+notices.length+')';
		group.className='st-transfer';
		group.append(heading,...notices);
		app.append(group);
	}
	window.addEventListener?.('load',()=>setTimeout(groupNotices,0),{once:true});
	const recovery = app.querySelector('form.st-recovery');
	if (recovery && recovery.elements.stop.value === '0') {
		const poll = async () => {
			if (document.hidden) return;
			try {
				const body = new URLSearchParams({nonce:labels.nonce,action:'sniptidy_lookup',safe_state:'1'});
				const result = await (await fetch(ajaxurl,{method:'POST',body})).json();
				if (result.success && result.data === false) {
					clearInterval(interval);
					recovery.elements.stop.value='1';
					recovery.replaceChildren(document.createTextNode('Output resumed in another tab. Reload to refresh controls.'));
				}
			} catch {}
		};
		const interval = setInterval(poll,45000);
	}
	let pending = false;
	const nav = app.querySelector('.st-shortcuts');
	const panel = app.querySelector('#st-section');
	if (nav && panel) {
		const links = [...nav.querySelectorAll('a')];
		const sidebar = [...document.querySelectorAll('#toplevel_page_sniptidy .wp-submenu a')];
		const drafts = new Map();
		const baseTitle = document.title;
		let active = nav.querySelector('[aria-current]').href;
		let sequence = 0;
		const slug = url => new URL(url).searchParams.get('page');
		async function navigate(url, back) {
			if (pending && !panel.inert) {
				if (back) location.reload();
				return;
			}
			const id = ++sequence;
			const section = slug(url);
			const link = links.find(a => slug(a.href) === section);
			if (!link) { location.reload(); return; }
			pending = panel.inert = true;
			panel.setAttribute('aria-busy','true');
			try {
				const saved = drafts.get(section);
				const html = saved ? null : await sectionHTML(url, section);
				if (id !== sequence) return;
				if (panel.querySelector('input[type=file]')?.files.length || panel.dataset.changed) {
					drafts.set(slug(active), [...panel.childNodes]);
				}
				panel.className = section === 'sniptidy' ? 'st-library' : 'st-section-panel';
				delete panel.dataset.changed;
				if (saved) {
					panel.replaceChildren(...saved);
					panel.dataset.changed = '1';
				} else panel.innerHTML = html;
				showLocalTimes(panel);
				active = url;
				if (!back) history.pushState(null, '', url);
				for (const a of [...links,...sidebar]) {
					const selected = a.href === link.href;
					if (selected) a.setAttribute('aria-current','page');
					else a.removeAttribute('aria-current');
					if (sidebar.includes(a)) {
						a.classList.toggle('current',selected);
						a.closest('li')?.classList.toggle('current',selected);
					}
				}
				document.title = link.textContent.trim() + ' ‹ ' + baseTitle.split(' ‹ ').slice(1).join(' ‹ ');
				link.focus({preventScroll:true});
			} catch (error) {
				if (id !== sequence) return;
				if (back) location.reload();
				else notice(error.message || labels.error,true);
			} finally {
				if (id === sequence) {
					pending = panel.inert = false;
					panel.removeAttribute('aria-busy');
				}
			}
		}
		panel.addEventListener('input', () => {
			if (slug(active) === 'sniptidy-settings') panel.dataset.changed = '1';
		});
		for (const a of [...links,...sidebar]) {
			if (!links.some(link => link.href === a.href)) continue;
			a.addEventListener('click', event => {
				if (event.button || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
				event.preventDefault();
				if (a.href !== location.href || panel.inert) navigate(a.href,false);
			});
		}
		window.addEventListener('popstate', () => navigate(location.href,true));
	}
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
	async function sectionHTML(url, section = 'sniptidy') {
		const endpoint = new URL(ajaxurl, location.origin);
		const params = new URL(url).searchParams;
		for (const key of ['s','language','status','paged','st_folder','st_tag','st_order']) {
			if (params.has(key)) endpoint.searchParams.set(key, params.get(key));
		}
		const body = new URLSearchParams({action:'sniptidy_library', nonce:labels.nonce, section});
		const response = await fetch(endpoint, {method:'POST', body});
		const result = await response.json().catch(()=>{throw new Error('The server did not return a valid response. Reload and try again.');});
		if (!response.ok || !result.success) throw new Error(typeof result.data === 'string' ? result.data : labels.error);
		return result.data;
	}
	async function library(url, preserve = false) {
		const html = await sectionHTML(url);
		const library = app.querySelector('.st-library');
		const ids = preserve ? Array.from(library.querySelectorAll('tr[data-snippet]'), row=>row.dataset.snippet) : [];
		library.innerHTML = html;
		showLocalTimes(library);
		if (ids.length) {
			const rows = Array.from(library.querySelectorAll('tr[data-snippet]'));
			for (const row of rows.sort((a,b)=>ids.indexOf(a.dataset.snippet)-ids.indexOf(b.dataset.snippet))) row.parentElement.append(row);
		}
		history.replaceState(null, '', url);
	}
	async function filter(url) {
		if (pending) return;
		pending = true;
		try { await library(url); } catch (e) { notice(e.message || labels.error, true); }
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
		const locked = ['archived','trash'].includes(status);
		const crumb = app.querySelector('[aria-current=page]:is(span)');
		if (crumb && status) crumb.textContent = locked ? (status==='trash'?'Trash · Read Only':'Archived · Read Only') : status==='active'?'Live · Editing Draft':'Draft Editor';
		const panel = app.querySelector('#st-lifecycle');
		app.querySelector('.st-read-only')?.remove();
		const preview = app.querySelector('#st-preview');
		if (preview) preview.disabled = locked;
		const shortcuts = app.querySelector('.st-tools small');
		if(shortcuts) shortcuts.hidden=locked;
		if (panel) panel.dataset.locked = locked?'1':'0';
		if (panel && locked) {
			const note = document.createElement('p');
			note.className = 'st-info st-read-only';
			note.textContent = (status==='trash'?'In Trash':'Archived') + ' · Read only. Restore to edit. Live output will stay off.';
			app.querySelector('#sniptidy-form').before(note);
		}
		for(const el of app.querySelectorAll('.st-placement, .st-editor-head input,.st-editor-head select,.st-editor-head button:not(#st-compare), #sniptidy-history button, #st-undo, #st-redo')) {
			if (el.matches('button,input,select')) {
				if (locked && !el.disabled) { el.dataset.locked='1'; el.disabled=true; }
				else if (!locked && el.dataset.locked) { delete el.dataset.locked; el.disabled=false; }
				continue;
			}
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
		if (event.target.matches?.('[data-pick]')) {
			const all = app.querySelector('[data-all-rows]');
			const total = app.querySelectorAll('[data-pick]').length;
			const count = app.querySelectorAll('[data-pick]:checked').length;
			if (all) {
				all.checked = total > 0 && count === total;
				all.indeterminate = count > 0 && count < total;
			}
			return;
		}
		if (event.target.matches?.('[data-all-rows]')) {
			event.target.indeterminate = false;
			app.querySelectorAll('[data-pick]').forEach(input=>input.checked=event.target.checked);
			return;
		}
		const embed = event.target.closest('[data-copy-embed]');
		if (embed) {
			const code = '[sniptidy id="' + embed.dataset.copyEmbed + '"]';
			try { await navigator.clipboard.writeText(code); notice('Shortcode copied.'); }
			catch { embed.textContent = code; }
			return;
		}
		const bulk = event.target.closest('[data-bulk]');
		if (bulk?.dataset?.bulk && !pending) {
			pending = true;
			let count = 0;
			try {
				const operation = bulk.dataset.bulk;
				const purge = ['delete','empty'].includes(operation);
				const post = async values => {
					const body = new URLSearchParams({nonce:labels.nonce, action:purge?'sniptidy_purge':'sniptidy_change',...values});
					const reply = await (await fetch(ajaxurl,{method:'POST',body})).json();
					if (!reply.success) throw Error(typeof reply.data==='string'?reply.data:labels.error);
					return reply.data;
				};
				let items = Array.from(app.querySelectorAll('[data-pick]:checked'), input=>{
					const row = input.closest('tr');
					return {title:input.getAttribute('aria-label'),id:row.dataset.snippet,lock_version:input.dataset.version,state:row.dataset.state};
				});
				if (operation==='empty') items=await post({list_trash:1});
				if (operation==='restore') items=items.filter(i=>['archived','trash'].includes(i.state));
				if (operation==='pause') items=items.filter(i=>i.state==='active');
				if (operation==='archive') items=items.filter(i=>i.state!=='archived');
				if (!items.length) return notice('Select eligible snippets first.',true);
				const scope = operation === 'empty' ? 'Delete ALL items in Trash (' + items.length + '), including items outside the current filters. All revisions will be deleted permanently.' : bulk.textContent.trim()+' '+items.length+(items.length===1?' snippet':' snippets')+(purge?' including all revisions. This cannot be undone.':'?');
				if (!await window.snipTidyConfirm(scope + ' ' + items.slice(0,10).map(i=>i.title || '#'+i.id).join(', ') + (items.length>10?' …':''))) return;
				for (const item of items) {
					await post({id:item.id,version:item.lock_version,operation,confirmed:purge?'delete':''}); count++;
				}
				await library(location.href, operation==='pause'); notice(count+(count===1?' snippet updated.':' snippets updated.'));
			} catch (e) { notice(count+' updated. '+e.message,true); if (count) await library(location.href); }
			finally { pending=false; }
			return;
		}
		const button = event.target.closest('[data-st-change]');
		if (!button || pending) return;
		const draft = window.snipTidyDraft;
		if (draft && (draft.isBusy() || draft.isDirty())) return notice(labels.saveFirst, true);
		const operation = button.dataset.stChange;
		const row = button.closest?.('tr[data-snippet]');
		const title = row?.querySelector?.('.st-open-snippet span')?.textContent || app.querySelector('[name=title]')?.value || '';
		if (operation === 'activate') {
			let warning = row?.dataset.warnings || '';
			if (!row && window.snipTidyRuleCheck) {
				try { warning = (await window.snipTidyRuleCheck()).join(' '); }
				catch { return notice('Could not verify placement. Check the settings and try again.',true); }
			}
			if ((row || warning) && !await window.snipTidyConfirm(warning + (row ? ' This will publish draft v' + row.dataset.draft + ' of “' + title + '”.' : '') + ' Continue?')) return;
		}
		// SnipTidy beta.2: turning an Off snippet back on restores its last live version; the newer draft stays a draft.
		if (operation === 'resume' && !await window.snipTidyConfirm('Turn “' + title + '” back on with live version v' + button.dataset.live + '? The newer draft stays unpublished.')) return;
				if (['archive','trash'].includes(operation) && !await window.snipTidyConfirm((operation==='trash'?'Move ':'Archive ') + (title?'“'+title+'”':'this snippet') + (operation==='trash'?' to Trash?':'?'))) return;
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
			const result = await response.json().catch(()=>{throw new Error('The server did not return a valid response. Reload and try again.');});
			if (!result.success) throw new Error(typeof result.data === 'string' ? result.data : labels.error);
			if (form) {
				window.snipTidyReview.live = result.data.live;
				form.elements.version.value = result.data.lock_version;
				form.querySelector('.st-actions [role=status]').textContent = '';
				document.getElementById('st-lifecycle').innerHTML = result.data.controls;
				if (typeof result.data.recent === 'string') document.getElementById('sniptidy-recent').innerHTML = result.data.recent;
				syncEditor();
				document.dispatchEvent(new CustomEvent('sniptidy:status', {detail:result.data}));
			} else await library(location.href, true);
			notice(({activate:result.data.status==='inactive'?'Turned off':('Published v'+result.data.revision_no),pause:'Turned off',trash:'Moved to Trash',archive:'Archived',restore:'Restored for editing'})[operation] || labels.done);
		} catch (error) {
			notice(error.message || labels.error, true);
		} finally {
			if (form) form.inert = false;
			pending = false;
			button.disabled = false;
			const current = app.querySelector('[data-id="' + button.dataset.id + '"]');
			const target = current?.closest('.st-row-actions, #st-lifecycle')?.querySelector('[role=switch]:not([aria-disabled=true])')
				|| current?.closest('tr')?.querySelector('.st-open-snippet')
				|| current || app.querySelector('.st-tabs [aria-current=page]');
			target?.focus({preventScroll:true});
		}
	});
	// SnipTidy beta.2: a one-time message (for example an import error) should not come back on reload.
	for (const note of document.querySelectorAll('[data-st-clear-param]')) {
		const url = new URL(location.href);
		if (url.searchParams.has(note.dataset.stClearParam)) {
			url.searchParams.delete(note.dataset.stClearParam);
			history.replaceState(null, '', url);
		}
	}
})();
