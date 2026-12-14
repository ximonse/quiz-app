(() => {
    const controls = document.getElementById('trail-list-controls');
    const list = document.getElementById('trail-list-items');
    const rows = [...list.children];
    const search = document.getElementById('trail-list-search');
    const status = document.getElementById('trail-list-status');
    const sort = document.getElementById('trail-list-sort');
    const empty = document.getElementById('trail-list-empty');
    const feedback = document.getElementById('trail-list-feedback');
    const destinations = [...document.querySelectorAll('[data-trail-detail], [data-trail-delete-form]')].map(element => ({
        element,
        attribute: element instanceof HTMLFormElement ? 'action' : 'href'
    }));
    const collator = new Intl.Collator('sv', {numeric: true, sensitivity: 'base'});
    const fields = {q: search, status, sort};
    const currentUrl = new URL(location.href);
    for (const [key, field] of Object.entries(fields)) field.value = currentUrl.searchParams.get(key) || '';
    if (status.selectedIndex < 0) status.value = '';
    if (sort.selectedIndex < 0) sort.value = '';

    function sortDates(a, b, field, direction) {
        return Number(!a.dataset[field]) - Number(!b.dataset[field])
            || direction * (Number(a.dataset[field]) - Number(b.dataset[field]));
    }

    function sortRows() {
        const sorted = [...rows].sort((a, b) => {
            switch (sort.value) {
                case 'created-asc': return sortDates(a, b, 'created', 1);
                case 'updated-desc': return sortDates(a, b, 'updated', -1);
                case 'title-asc': return collator.compare(a.dataset.title, b.dataset.title);
                case 'title-desc': return collator.compare(b.dataset.title, a.dataset.title);
                case 'theme': return Number(!a.dataset.theme) - Number(!b.dataset.theme)
                    || collator.compare(a.dataset.theme, b.dataset.theme)
                    || collator.compare(a.dataset.title, b.dataset.title);
                default: return sortDates(a, b, 'created', -1);
            }
        });
        list.append(...sorted);
    }

    function updateView() {
        const words = search.value.trim().toLocaleLowerCase('sv').split(/\s+/);
        let visible = 0;
        for (const row of rows) {
            const {title, theme, audience, tags, state} = row.dataset;
            const text = [title, theme, audience, tags].join(' ').toLocaleLowerCase('sv');
            const matchesStatus = !status.value || status.value === state || (status.value === 'published' && state === 'changed');
            row.hidden = !matchesStatus || !words.every(word => text.includes(word));
            if (!row.hidden) visible++;
        }
        empty.hidden = visible > 0;
        const urls = [new URL(location.href), ...destinations.map(({element, attribute}) =>
            new URL(element.getAttribute(attribute), location.href))];
        for (const url of urls) {
            for (const [key, field] of Object.entries(fields)) {
                const value = field.value.trim();
                if (value) url.searchParams.set(key, value);
                else url.searchParams.delete(key);
            }
        }
        history.replaceState(history.state, '', urls[0]);
        destinations.forEach(({element, attribute}, index) => element.setAttribute(attribute, urls[index + 1].href));
    }

    search.addEventListener('input', updateView);
    status.addEventListener('change', updateView);
    sort.addEventListener('change', () => {
        sortRows();
        updateView();
    });
    for (const button of list.querySelectorAll('[data-trail-copy]')) {
        if (!navigator.clipboard?.writeText) break;
        const link = button.previousElementSibling;
        button.hidden = false;
        link.hidden = true;
        button.addEventListener('click', async () => {
            feedback.textContent = '';
            try {
                await navigator.clipboard.writeText(new URL(button.dataset.trailCopy, location.href).href);
                feedback.textContent = 'Elevlänken är kopierad.';
            } catch {
                link.hidden = false;
                feedback.textContent = 'Länken kunde inte kopieras. Öppna elevlänken för att kopiera adressen.';
            }
        });
    }
    sortRows();
    updateView();
    controls.hidden = false;
})();
