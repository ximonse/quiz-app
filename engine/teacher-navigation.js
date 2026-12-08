for (const navigation of document.querySelectorAll('.teacher-main-nav')) {
    const menus = [...navigation.querySelectorAll('[data-teacher-menu]')];
    document.addEventListener('click', event => {
        for (const menu of menus) {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        }
    });
    navigation.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const menu = event.target.closest('[data-teacher-menu][open]');
        if (!menu) return;
        menu.open = false;
        menu.querySelector('summary').focus();
    });
}

const tableCollator = new Intl.Collator('sv', {numeric: true, sensitivity: 'base'});
for (const table of document.querySelectorAll('table:has(thead th[data-sort])')) {
    const body = table.tBodies[0];
    if (!body) continue;
    const sortSelect = document.getElementById(table.dataset.sortSelect ?? '');
    const selectSorts = new Map();

    for (const heading of table.tHead.querySelectorAll('th[data-sort]')) {
        const column = heading.cellIndex;
        const type = heading.dataset.sort;
        const control = document.createElement('button');
        control.type = 'button';
        control.className = 'teacher-sort-heading';
        const label = heading.textContent.trim();
        control.textContent = label;
        control.setAttribute('aria-label', label);
        heading.replaceChildren(control);
        function sortRows(descending) {
            for (const other of table.tHead.querySelectorAll('[aria-sort]')) other.removeAttribute('aria-sort');
            heading.setAttribute('aria-sort', descending ? 'descending' : 'ascending');

            const groups = [];
            for (const row of body.rows) {
                if (row.classList.contains('detail')) {
                    if (groups.length) groups.at(-1).rows.push(row);
                    continue;
                }
                const cell = row.cells[column];
                if (!cell || row.cells[0].colSpan > 1) continue;
                const text = (cell.dataset.sortValue ?? cell.textContent).trim();
                const value = type === 'number' ? (text && Number.isFinite(parseFloat(text)) ? parseFloat(text) : null)
                    : type === 'date' ? (/^\d{4}-\d{2}-\d{2}/.test(text) ? text : null)
                    : (text && text !== '—' ? text : null);
                groups.push({value, rows: [row]});
            }
            groups.sort((left, right) => {
                if (left.value === null) return right.value === null ? 0 : 1;
                if (right.value === null) return -1;
                const comparison = type === 'number' ? left.value - right.value : tableCollator.compare(left.value, right.value);
                return descending ? -comparison : comparison;
            });
            for (const group of groups) body.append(...group.rows);
        }
        const key = heading.dataset.sortKey;
        if (sortSelect && key) {
            selectSorts.set(key+'-asc', () => sortRows(false));
            selectSorts.set(key+'-desc', () => sortRows(true));
        }
        control.addEventListener('click', () => {
            const previous = heading.getAttribute('aria-sort');
            const descending = previous ? previous === 'ascending' : type !== 'text';
            sortRows(descending);
            if (sortSelect && key) sortSelect.value = key+(descending ? '-desc' : '-asc');
        });
    }
    if (sortSelect) {
        const applySelection = () => selectSorts.get(sortSelect.value)?.();
        sortSelect.addEventListener('change', applySelection);
        applySelection();
    }
}
