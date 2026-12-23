/* SnipTidy DOM actions runner. Loaded by src/DomActions.php and printed inline with the compiled action list. */
(function (actions, media) {
	const warn = (selector) => {
		if (typeof document.createElement !== "function" || typeof window === 'undefined' || !window.parent || window.parent === window) return;
		const note = document.createElement('p');
		note.setAttribute('role','status');
		note.textContent = 'No eligible sample element for ' + selector + '. Check the selector, element type and nested content.';
		document.body.append(note);
	};
	const run = (batch = actions) => {
		if (media && !window.matchMedia(media).matches) return;
		for (const [selector, property, value] of batch) {
			if (property === 'delay') { setTimeout(() => run([value[1]]), value[0]); continue; }
			if (property === 'log') {
				console.log(value);
				continue;
			}
			const node = document.querySelector(selector);
			if (!node || !node.matches('h1,h2,h3,h4,h5,h6,p,span,strong,em,small,li,div,section,article')
				|| node.closest('#wpadminbar,form,[contenteditable]')) { warn(selector); continue; }
			if (property === 'click') node.addEventListener('click', () => run([value]));
			if (property === 'textContent' && node.childElementCount) { warn(selector); console.warn('SnipTidy skipped nested content', selector); }
			if (property === 'textContent' && !node.childElementCount) node.textContent = value;
			if (property === 'add') node.classList.add(value);
			if (property === 'remove') node.classList.remove(value);
			if (property === 'toggle') node.classList.toggle(value);
			if (property === 'style.fontSize') node.style.fontSize = value;
			if (property === 'style.fontWeight') node.style.fontWeight = value;
			if (property === 'style.textAlign') node.style.textAlign = value;
			if (property === 'style.color') node.style.color = value;
			if (property === 'style.backgroundColor') node.style.backgroundColor = value;
		}
	};
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => run(), {once:true});
	else run();
})
