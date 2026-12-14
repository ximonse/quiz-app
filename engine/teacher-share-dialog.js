// The share dialog, shared by the content library and the trail editor.
// It both hands content out and takes it back: the boxes that are ticked when
// it opens are the assignments that run right now, and clearing one ends that
// assignment instead of leaving the teacher without a way back.
(() => {
    const share = document.getElementById('share-dialog');
    if (!share) return;
    const query = document.getElementById('share-query');
    const recipients = [...share.querySelectorAll('[data-target-type]')];
    const tabs = [...share.querySelectorAll('[data-target-filter]')];
    const count = document.getElementById('share-count');
    const submit = document.getElementById('share-submit');
    let active = new Set();
    let activeFilter = '';
    function syncShare() {
        const value = query.value.trim().toLocaleLowerCase('sv');
        let matches = 0;
        let added = 0;
        let kept = 0;
        let ended = 0;
        for (const row of recipients) {
            const type = row.dataset.targetType;
            row.hidden = (activeFilter && activeFilter !== type) ||
                !row.dataset.targetSearch.toLocaleLowerCase('sv').includes(value);
            if (!row.hidden) matches++;
            const check = row.querySelector('input');
            if (check.checked) active.has(check.value) ? kept++ : added++;
            else if (active.has(check.value)) ended++;
        }
        for (const tab of tabs) tab.setAttribute('aria-pressed', String(tab.dataset.targetFilter === activeFilter));
        document.getElementById('share-empty').hidden = matches > 0;
        const parts = [];
        if (added) parts.push(added + (added === 1 ? ' ny' : ' nya'));
        if (kept) parts.push(kept + ' igång');
        if (ended) parts.push(ended === 1 ? '1 avslutas' : ended + ' avslutas');
        count.textContent = parts.join(' · ');
        submit.textContent = ended && !added ? 'Avsluta' : 'Dela';
        submit.disabled = !added && !ended;
    }
    function openShare(row, button) {
        if (!recipients.length) return;
        // Bara mottagare som har en ruta i listan. En utdelning till någon som
        // inte går att kryssa i får inte avslutas av att rutan skickas.
        const boxes = new Set(recipients.map(recipient => recipient.querySelector('input').value));
        active = new Set(JSON.parse(row.dataset.assigned || '[]').filter(key => boxes.has(key)));
        const ended = new Set(JSON.parse(row.dataset.ended || '[]'));
        activeFilter = '';
        query.value = '';
        for (const recipient of recipients) {
            const check = recipient.querySelector('input');
            check.checked = active.has(check.value);
            const label = recipient.querySelector('.library-already');
            label.textContent = active.has(check.value) ? 'Utdelad' : ended.has(check.value) ? 'Avslutad' : '';
            label.hidden = label.textContent === '';
        }
        document.getElementById('share-title').textContent = row.dataset.title;
        document.getElementById('share-content').value = row.dataset.content;
        document.getElementById('share-active').value = [...active].join(',');
        syncShare();
        if (button) share.addEventListener('close', () => button.focus(), {once:true});
        share.showModal();
        query.focus();
    }
    share.addEventListener('click', event => { if (event.target === share) share.close(); });
    share.querySelectorAll('[data-close-dialog]').forEach(button => button.addEventListener('click', () => share.close()));
    query.addEventListener('input', syncShare);
    share.addEventListener('change', syncShare);
    for (const tab of tabs) tab.addEventListener('click', () => {activeFilter = tab.dataset.targetFilter; syncShare();});
    for (const button of document.querySelectorAll('[data-share]')) button.addEventListener('click', () => openShare(button.closest('[data-content]'), button));
    // Utdelningen kan gälla flera rader. Då frågar rutan en gång vilka som ska
    // ha dem allihop. Förkryssad är bara den som redan har varenda en, så ett
    // urkryss betyder detsamma som för en ensam rad: avsluta utdelningen.
    function openMany(ids, button) {
        const rows = [...document.querySelectorAll('[data-content]')];
        const picked = ids.map(id => rows.find(row => row.dataset.content === id)).filter(Boolean);
        if (!picked.length) return;
        if (picked.length === 1) { openShare(picked[0], button ?? picked[0].querySelector('[data-share]')); return; }
        const kind = picked[0].dataset.content.split(':')[0];
        const assigned = picked.map(row => new Set(JSON.parse(row.dataset.assigned || '[]')));
        const every = assigned.reduce((left, right) => new Set([...left].filter(key => right.has(key))));
        // Den som har någon av raderna är inte avslutad, hur det än ser ut på de andra.
        const some = new Set(assigned.flatMap(keys => [...keys]));
        const ended = picked.flatMap(row => JSON.parse(row.dataset.ended || '[]')).filter(key => !some.has(key));
        openShare({dataset: {content: picked.map(row => row.dataset.content).join(','), kind,
            title: picked.length + ' ' + (kind === 'trail' ? 'lärstigar' : 'quiz'),
            assigned: JSON.stringify([...every]), ended: JSON.stringify([...new Set(ended)])}}, button);
    }
    window.teacherShareOpen = openMany;
    const resume = new URL(location.href);
    const pending = resume.searchParams.get('share');
    if (pending) {
        openMany(pending.split(',').filter(Boolean), null);
        resume.searchParams.delete('share');
        history.replaceState(history.state, '', resume);
    }
})();
