function quizQuestionCsvRows(csv, isGlossary) {
    const lines = csv.trim().split(/\r?\n/).filter(line => line.trim());
    const header = isGlossary ? /^mening;ord;/i : /^begrepp;beskrivning;/i;
    if (header.test(lines[0] ?? '')) lines.shift();
    const rows = lines.map(line => line.split(';').map(value => value.trim()));
    const required = isGlossary ? 3 : 2;
    return rows.some(row => row.length < required + 3 || row.slice(0, required).some(value => !value)) ? [] : rows;
}

(() => {
    const editor = document.querySelector('#items-editor');
    const list = document.querySelector('#quiz-question-list');
    const status = document.querySelector('#quiz-question-status');
    const count = document.querySelector('#quiz-question-count');
    const empty = document.querySelector('#quiz-question-empty');
    const questionIcon = '<svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.3 9a2.7 2.7 0 1 1 4.7 1.8c-1.6 1-2 1.5-2 2.7M12 16.8h.01"/></svg>';
    const gripIcon = '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 7h14M5 12h14M5 17h14"/></svg>';
    const cards = () => Array.from(editor.children);
    const nameField = document.querySelector('[name="title"]');
    nameField?.addEventListener('input', () => { document.getElementById('studio-quiz-name').textContent = nameField.value || 'Nytt quiz'; });
    for (const toggle of document.querySelectorAll('[data-quiz-settings-toggle],[data-quiz-import-toggle]')) {
        const target = document.getElementById(toggle.getAttribute('aria-controls'));
        if (!target) continue;
        toggle.setAttribute('aria-expanded', String(!target.hidden));
        toggle.addEventListener('click', () => {
            target.hidden = !target.hidden;
            if (!target.hidden && target.tagName === 'DETAILS') target.open = true;
            if (!target.hidden && target.tagName === 'DETAILS') target.querySelector('[type="file"],textarea')?.focus();
            toggle.setAttribute('aria-expanded', String(!target.hidden));
        });
    }
    const title = card => card.querySelector('[data-field="begrepp"],[data-field="ord"]').value.trim() || 'Ny fråga';

    let selected;
    let drag;
    let scrollFrame;

    function select(card) {
        selected = card;
        cards().forEach((item, index) => {
            item.hidden = item !== selected;
            const link = list.children[index].querySelector('.quiz-question-link');
            if (item === selected) link.setAttribute('aria-current', 'true');
            else link.removeAttribute('aria-current');
        });
    }

    function button(className) {
        const node = document.createElement('button');
        node.type = 'button';
        node.className = className;
        return node;
    }

    function render() {
        const rows = cards();
        rows.forEach((card,index) => {
            if (!card.querySelector('.studio-question-step')) arrangeCard(card);
            card.querySelector('.studio-question-step').textContent = 'Fråga ' + (index + 1) + ' av ' + rows.length;
        });
        list.replaceChildren(...rows.map((card, index) => {
            const row = document.createElement('li');
            const link = button('quiz-question-link');
            link.innerHTML = '<span class="quiz-question-number"></span>' + questionIcon + '<span class="quiz-question-label"></span>';
            link.firstElementChild.textContent = index + 1;
            link.lastElementChild.textContent = title(card);
            link.addEventListener('click', () => select(card));

            const grip = button('quiz-question-grip');
            grip.innerHTML = gripIcon;
            grip.setAttribute('aria-label', 'Flytta ' + title(card));
            grip.setAttribute('aria-describedby', 'quiz-question-move-help');
            grip.disabled = rows.length < 2;
            grip.addEventListener('keydown', event => {
                if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
                event.preventDefault();
                move(card, index + (event.key === 'ArrowUp' ? -1 : 1));
            });
            grip.addEventListener('pointerdown', event => {
                if (!event.isPrimary || event.button !== 0) return;
                grip.setPointerCapture(event.pointerId);
                drag = { card, row, id: event.pointerId, start: event.clientY, y: event.clientY };
            });
            grip.addEventListener('pointermove', event => {
                if (drag?.id !== event.pointerId) return;
                if (!drag.active && Math.abs(event.clientY - drag.start) < 5) return;
                drag.active = true;
                drag.y = event.clientY;
                row.dataset.dragging = '';
                markTarget();
                if (!scrollFrame) scrollFrame = requestAnimationFrame(scrollList);
            });
            grip.addEventListener('pointerup', event => {
                if (drag?.id !== event.pointerId) return;
                const bounds = list.getBoundingClientRect();
                const target = drag.active && event.clientX >= bounds.left - 32 && event.clientX <= bounds.right + 32
                    ? targetAt(event.clientY) : null;
                endDrag();
                if (target !== null) move(card, target);
            });
            grip.addEventListener('pointercancel', endDrag);
            grip.addEventListener('lostpointercapture', endDrag);
            row.append(link, grip);
            return row;
        }));
        count.textContent = rows.length + ' st';
        empty.hidden = rows.length > 0;
        select(rows.includes(selected) ? selected : rows[0]);
    }

    function arrangeCard(card) {
        const header = document.createElement('header');
        header.className = 'flex flex-wrap items-center justify-between gap-3 pb-5 mb-6 border-b border-sand-200';
        const step = document.createElement('span');
        step.className = 'studio-question-step px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-sand-100 text-stone-700 border border-sand-200';
        header.append(step);
        const remove=card.querySelector('[data-remove-question]');
        if (remove) { remove.textContent='Ta bort fråga'; remove.className='text-xs font-medium text-rose-700 px-3 py-1.5 rounded-lg hover:bg-rose-50'; header.append(remove); }
        const question=document.createElement('div');
        question.className = 'p-5 rounded-2xl bg-emerald-50/50 border border-emerald-200/80 space-y-4';
        const correct=card.querySelector('.quiz-answer-field');
        const panels=document.createElement('div');
        panels.className='space-y-6';
        let answerPanel;
        if (correct) {
            answerPanel=document.createElement('div');
            answerPanel.className='p-5 rounded-2xl bg-emerald-50/50 border border-emerald-200/80 space-y-3';
            const answerTitle = document.createElement('div');
            answerTitle.className='flex items-center gap-2 text-emerald-900 text-xs font-bold uppercase tracking-wider';
            answerTitle.textContent=correct.querySelector('.quiz-answer-label').textContent;
            correct.querySelector('.quiz-answer-label').textContent='Svarstext';
            answerPanel.append(answerTitle,correct);
        }
        const optionPanels=[...card.querySelectorAll('.quiz-wrong-options')];
        for (const item of optionPanels) {
            item.className='studio-false-options p-5 rounded-2xl bg-white border border-sand-200 space-y-4';
            const label=item.querySelector('span');
            const titleRow=document.createElement('div');
            titleRow.className='flex items-center justify-between';
            label.className='text-xs font-bold uppercase tracking-wider text-stone-600';
            titleRow.append(label);
            const lines=document.createElement('div');
            lines.className='space-y-3';
            [...item.querySelectorAll('input')].forEach((input,index)=>{
                const field=document.createElement('label');
                field.className='block space-y-1.5';
                const caption=document.createElement('span');
                caption.className='block text-xs font-semibold uppercase tracking-wide text-stone-600';
                caption.textContent='Alternativ '+(index+1);
                field.append(caption,input);
                lines.append(field);
            });
            item.replaceChildren(titleRow,lines);
        }
        const fields=[...card.querySelectorAll('[data-field="begrepp"],[data-field="mening"],[data-field="ord"]')];
        for (const input of fields) {
            const label=document.createElement('label');
            const caption=document.createElement('span');
            caption.className='block mb-1.5 text-xs font-semibold uppercase tracking-wide text-stone-600';
            caption.textContent=input.getAttribute('aria-label') || 'Fråga';
            label.append(caption,input);
            question.append(label);
        }
        panels.append(question, ...(answerPanel ? [answerPanel] : []), ...optionPanels);
        card.replaceChildren(header,panels);
    }

    function targetAt(y) {
        const otherRows = Array.from(list.children).filter(row => row !== drag.row);
        const index = otherRows.findIndex(row => {
            const bounds = row.getBoundingClientRect();
            return y < bounds.top + bounds.height / 2;
        });
        return index === -1 ? otherRows.length : index;
    }

    function markTarget() {
        for (const row of list.querySelectorAll('[data-drop]')) delete row.dataset.drop;
        const target = targetAt(drag.y);
        const source = cards().indexOf(drag.card);
        if (target !== source) list.children[target].dataset.drop = target > source ? 'after' : 'before';
    }

    function scrollList() {
        if (!drag?.active) return;
        const bounds = list.getBoundingClientRect();
        const previous = list.scrollTop;
        if (drag.y < bounds.top + 24) list.scrollTop -= 8;
        if (drag.y > bounds.bottom - 24) list.scrollTop += 8;
        if (list.scrollTop !== previous) markTarget();
        scrollFrame = requestAnimationFrame(scrollList);
    }

    function endDrag() {
        if (drag) delete drag.row.dataset.dragging;
        for (const row of list.querySelectorAll('[data-drop]')) delete row.dataset.drop;
        cancelAnimationFrame(scrollFrame);
        scrollFrame = null;
        drag = undefined;
    }

    function move(card, target) {
        const rows = cards();
        if (target < 0 || target >= rows.length || target === rows.indexOf(card)) return;
        const remaining = rows.filter(row => row !== card);
        editor.insertBefore(card, remaining[target] ?? null);
        render();
        list.children[target].querySelector('.quiz-question-grip').focus({ preventScroll: true });
        list.children[target].scrollIntoView({ block: 'nearest' });
        status.textContent = title(card) + ' ligger nu på plats ' + (target + 1) + '.';
    }

    editor.addEventListener('input', event => {
        if (!event.target.matches('[data-field="begrepp"],[data-field="ord"]')) return;
        const card = event.target.closest('.item-row');
        const row = list.children[cards().indexOf(card)];
        row.querySelector('.quiz-question-label').textContent = title(card);
        row.querySelector('.quiz-question-grip').setAttribute('aria-label', 'Flytta ' + title(card));
    });

    editor.addEventListener('click', event => {
        const remove = event.target.closest('[data-remove-question]');
        if (!remove) return;
        const card = remove.closest('.item-row');
        selected = card.nextElementSibling ?? card.previousElementSibling;
        card.remove();
        render();
        const focus = list.querySelector('[aria-current]') ?? document.querySelector('.quiz-question-sidebar button');
        focus.focus();
    });
    editor.addEventListener('quiz:refresh', render);
    editor.addEventListener('quiz:select', event => {
        selected = event.detail;
        render();
        selected.querySelector('input, textarea').focus();
    });
    render();
})();
