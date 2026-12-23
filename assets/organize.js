document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('.st-organize')) return;
    event.preventDefault();
    const button = form.querySelector('button');
    const status = form.querySelector('[role=status]');
    status.classList.remove('is-error');
    status.textContent = '';
    button.disabled = true;
    try {
        const response = await fetch(form.getAttribute('action'), {method:'POST', body:new FormData(form)});
        if (response.status === 403) throw new Error('Session expired or access denied. Reload the page.');
        const json = await response.json().catch(() => null);
        if (!json || typeof json.success !== 'boolean') throw new Error('Could not confirm the save. Reload the page and try again.');
        if (!json.success) throw new Error(json.data || 'Could not save labels.');
        const filters = document.querySelector('.st-filters');
        if (filters) filters.requestSubmit();
        else location.reload();
    } catch (error) {
        status.classList.add('is-error');
        status.textContent = error.message;
    } finally { button.disabled = false; }
});
