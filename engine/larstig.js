// Innehållets språk; gränssnittet runt omkring är svenskt.
const trailSpeakLang = document.querySelector('.ls-card')?.dataset.speakLang || 'sv';
const readingSelector = 'h1, h2, h3, p, li, figcaption, .ls-media img[alt], .sort-field-head img[alt], .ls-support-open, .ls-support-close, #trail-materials label, #trail-choice button, .ls-feedback strong, .order-labels span';
function markReadableText() {
    document.querySelectorAll(readingSelector).forEach(element => {
        if (element.closest('.ls-step') || (element.matches('li') && element.querySelector('label'))) return;
        const spoken = element.textContent.trim() || element.getAttribute('alt') || element.getAttribute('aria-label');
        if (spoken && !element.dataset.speak) element.dataset.speak = spoken;
    });
}
new MutationObserver(markReadableText).observe(document.querySelector('.ls-card'), {childList: true, subtree: true});
markReadableText();
const readToggle = document.getElementById('trail-read');
function syncReadToggle(muted) {
    document.body.toggleAttribute('data-read-muted', muted);
    readToggle.setAttribute('aria-pressed', String(!muted));
    readToggle.title = muted ? 'Slå på uppläsning' : 'Stäng av uppläsning';
}
const voiceNote = document.getElementById('trail-voice-note');
if (voiceNote && trailSpeakLang !== 'sv') {
    const names = {en: 'engelska', uk: 'ukrainska'};
    whenVoicesReady(() => {
        if (findVoice(trailSpeakLang)) return;
        voiceNote.textContent = 'Den här enheten saknar en röst för '
            + (names[trailSpeakLang] || trailSpeakLang)
            + '. Texten läses upp med en annan röst, så uttalet kan bli fel.';
        voiceNote.hidden = false;
    });
}
syncReadToggle(ttsIsMuted());
readToggle.addEventListener('click', () => {
    const muted = readToggle.getAttribute('aria-pressed') === 'true';
    ttsSetMuted(muted);
    syncReadToggle(muted);
});
const steps = document.querySelector('.ls-steps');
const activeStep = steps.querySelector('[aria-current="step"]');
if (activeStep && activeStep.offsetLeft + activeStep.offsetWidth > steps.clientWidth) {
    steps.scrollLeft = activeStep.offsetLeft + activeStep.offsetWidth - steps.clientWidth;
}

const filmDialog = document.getElementById('trail-film-dialog');
if (filmDialog) {
    const filmOpen = document.getElementById('trail-film-open');
    const embeddedFilm = filmDialog.querySelector('iframe');
    const directFilm = filmDialog.querySelector('video');
    filmOpen.addEventListener('click', () => {
        filmDialog.showModal();
        if (embeddedFilm) embeddedFilm.src = embeddedFilm.dataset.src;
    });
    filmDialog.addEventListener('close', () => {
        if (filmDialog.open) return;
        if (embeddedFilm) embeddedFilm.removeAttribute('src');
        directFilm?.pause();
        filmOpen.focus({preventScroll: true});
    });
    filmDialog.addEventListener('click', event => {
        if (event.target !== filmDialog) return;
        const bounds = filmDialog.getBoundingClientRect();
        if (event.clientX < bounds.left || event.clientX > bounds.right ||
            event.clientY < bounds.top || event.clientY > bounds.bottom) filmDialog.close();
    });
}

let choiceRoot;
let saving = false;
const card = document.querySelector('.ls-card');
const initialForm = document.getElementById('trail-form');
if (initialForm) initTrailForm(initialForm);
card.addEventListener('change', event => {
    if (!saving && event.target.matches('#trail-materials input[type="checkbox"]')) {
        event.target.form.requestSubmit(document.getElementById('trail-checklist'));
    }
});
card.addEventListener('submit', async event => {
    // A question's own check (e.g. sort objects left in the tray) may stop the answer.
    if (event.target.id !== 'trail-form' || event.defaultPrevented) return;
    const submitter = event.submitter;
    if (!submitter || !['checklist', 'answer', 'retry'].includes(submitter.value)) {
        if (saving) event.preventDefault();
        return;
    }
    event.preventDefault();
    if (saving) return;
    const form = event.target;
    const data = new FormData(form, submitter);
    const extrasOpen = form.querySelector('.ls-extras')?.open;
    const focused = document.activeElement;
    const focusedValue = focused.matches('input[type="checkbox"]') ? focused.value : null;
    saving = true;
    form.setAttribute('aria-busy', 'true');
    form.inert = true;
    try {
        const response = await fetch(form.getAttribute('action') || location.href, {method: 'POST', body: data});
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const replacement = page.getElementById('trail-form');
        if (!response.ok || !replacement) throw new Error('Save failed');
        choiceRoot?.unmount();
        choiceRoot = undefined;
        if (extrasOpen && replacement.querySelector('.ls-extras')) replacement.querySelector('.ls-extras').open = true;
        form.replaceWith(replacement);
        initTrailForm(replacement);
        if (focusedValue) {
            const same = replacement.querySelector(`input[value="${CSS.escape(focusedValue)}"]:not(:disabled):not([type=hidden])`);
            (same || replacement.querySelector('[data-state="Aktuell"] input, button[value="next"]:enabled'))?.focus({preventScroll:true});
        }
        if (submitter.value === 'retry') {
            const question = replacement.querySelector('#trail-sort, #trail-pictures, #trail-choice, #trail-hotspot-prompt');
            question?.setAttribute('tabindex', '-1');
            question?.focus({preventScroll: true});
        }
        if (submitter.value === 'answer' && replacement.querySelector('#trail-hotspots')) {
            replacement.querySelector('#trail-feedback')?.focus({preventScroll: true});
        }
    } catch {
        form.querySelector('[role="alert"]')?.remove();
        const error = document.createElement('p');
        error.setAttribute('role','alert');
        error.append('Det gick inte att läsa in sparläget. ');
        const reload = document.createElement('a');
        reload.href = location.href;
        reload.textContent = 'Ladda om sidan';
        error.append(reload);
        form.append(error);
    } finally {
        saving = false;
        form.inert = false;
        form.removeAttribute('aria-busy');
    }
});

function initTrailSupport(trailForm) {
    const dialog = trailForm.querySelector('.ls-support');
    if (!dialog) return;
    const open = trailForm.querySelector('.ls-support-open');
    open.addEventListener('click', async () => {
        dialog.showModal();
        trailForm.elements.support.value = '1';
        const request = dialog.dataset.supportRequest;
        if (!request) return;
        const data = new FormData(trailForm);
        data.set('action', 'support');
        data.set('request', request);
        try {
            const response = await fetch(location.href, {method: 'POST', body: data, keepalive: true});
            if (response.status === 204) delete dialog.dataset.supportRequest;
        } catch {
            // The answer form still submits the support flag if this request fails.
        }
    });
    dialog.querySelector('.ls-support-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => open.focus({preventScroll: true}));
}

function initTrailForm(trailForm) {
    initTrailSupport(trailForm);
    const trailQuestion = document.getElementById('trail-question');
    if (trailQuestion) {
        const question = JSON.parse(trailQuestion.textContent);
        function submitChoice(choice) {
            trailForm.elements.choice.value = choice;
            trailForm.requestSubmit(document.getElementById('trail-answer'));
        }
        if (question.type === 'sort' || question.type === 'order') {
            const root = document.getElementById('trail-sort');
            const fields = root.querySelector('.sort-fields');
            const line = root.querySelector('.order-line');
            const tray = root.querySelector('.sort-tray');
            if (fields) fields.replaceChildren(...question.fields.map(field => sortFieldNode(field)));
            tray.replaceChildren(...question.objects.map(sortObjectNode));
            const board = DragBoard({root, containerSelector: '[data-field]',
                onSpeak: (object, onTouch) => {
                    const text = object.getAttribute('aria-label');
                    if (onTouch) speakTextImmediately(text, trailSpeakLang);
                    else speakText(text, trailSpeakLang);
                }});
            if (question.feedback) {
                for (const id of question.feedback.order || []) {
                    line.append(tray.querySelector(`[data-id="${CSS.escape(id)}"]`));
                }
                for (const [id, field] of question.feedback.placements || []) {
                    if (field !== null) {
                        const object = tray.querySelector(`[data-id="${CSS.escape(id)}"]`);
                        fields.querySelector(`[data-field="${CSS.escape(field)}"]`).append(object);
                    }
                }
                // Grönt på det eleven fick rätt, rött på det som ligger fel.
                // Inget flyttas: vart det felplacerade hör hemma får eleven
                // komma på själv, ända tills inget försök återstår.
                const statuses = question.feedback.statuses || {};
                for (const object of root.querySelectorAll('.sort-object')) {
                    object.classList.add(statuses[object.dataset.id] ?? 'wrong');
                }
                for (const id of question.feedback.rightOrder || []) {
                    const object = root.querySelector(`[data-id="${CSS.escape(id)}"]`);
                    object.classList.replace('wrong', 'correct');
                    object.classList.add('revealed');
                    line.append(object);
                }
                for (const [id, field] of question.feedback.rightPlacements || []) {
                    const object = root.querySelector(`[data-id="${CSS.escape(id)}"]`);
                    object.classList.replace('wrong', 'correct');
                    object.classList.add('revealed');
                    (field === null ? tray : fields.querySelector(`[data-field="${CSS.escape(field)}"]`)).append(object);
                }
                board.lock(true);
                root.querySelectorAll('.sort-object').forEach(button => { button.disabled = true; });
            } else {
                trailForm.addEventListener('submit', event => {
                    if (event.submitter?.value !== 'answer') return;
                    // Every object belongs in a field: say how many remain instead of grading a half-done board.
                    const left = question.placeAll ? tray.querySelectorAll('.sort-object').length : 0;
                    if (left) {
                        event.preventDefault();
                        document.getElementById('trail-sort-status').textContent =
                            left === 1 ? 'Ett föremål ligger kvar. Flytta det till ett fält.' :
                            `${left} föremål ligger kvar. Flytta dem till fälten.`;
                        return;
                    }
                    const moves = line ? [...line.querySelectorAll('.sort-object')].map(object => object.dataset.id) :
                        [...root.querySelectorAll('.sort-object')].map(object =>
                        [object.dataset.id, object.closest('[data-field]').dataset.field || null]);
                    trailForm.elements.choice.value = JSON.stringify(moves);
                });
            }
        } else if (question.type === 'image_hotspot') {
            const areas = document.getElementById('trail-hotspots');
            const submit = document.getElementById('trail-answer');
            const labels = areas.querySelectorAll('label');
            question.areas.forEach((area,index) => {
                if (area.shape === 'polygon') trailHotspotDrawPolygon(labels[index],area.points);
            });
            function syncHotspotChoice() {
                const selected = areas.querySelector('input:checked:not(:disabled)');
                trailForm.elements.choice.value = selected?.value ?? '';
                submit.disabled = !selected;
            }
            areas.addEventListener('change', syncHotspotChoice);
            trailForm.addEventListener('submit', event => {
                if (event.submitter === submit) syncHotspotChoice();
            });
            syncHotspotChoice();
        } else if (question.type === 'image_choice') {
            const root = document.getElementById('trail-pictures');
            const submit = document.getElementById('trail-answer');
            const selected = new Set(question.feedback?.selected);
            if (!question.feedback && question.multiple) submit.disabled = true;
            root.replaceChildren(...question.choices.map((choice, index) => {
                const button = pictureChoiceNode(choice, index);
                button.dataset.speak = choice.image.alt || button.getAttribute('aria-label');
                button.disabled = Boolean(question.feedback);
                button.setAttribute('aria-pressed', String(selected.has(choice.id)));
                button.addEventListener('click', () => {
                    if (!question.multiple) {
                        if (question.choices.length < 3) {
                            submitChoice(JSON.stringify([choice.id]));
                            return;
                        }
                        selected.clear();
                        selected.add(choice.id);
                        for (const other of root.querySelectorAll('button')) {
                            other.setAttribute('aria-pressed', String(other === button));
                        }
                        trailForm.elements.choice.value = JSON.stringify([choice.id]);
                        submit.disabled = false;
                        return;
                    }
                    if (selected.has(choice.id)) selected.delete(choice.id);
                    else selected.add(choice.id);
                    button.setAttribute('aria-pressed', String(selected.has(choice.id)));
                    submit.disabled = selected.size === 0;
                });
                return button;
            }));
            trailForm.addEventListener('submit', event => {
                if (question.multiple && event.submitter === submit) {
                    trailForm.elements.choice.value = JSON.stringify([...selected]);
                }
            });
        } else {
            const {prompt, options, feedback} = question;
            const h = React.createElement;
            // Tre eller fler alternativ: markera först, svara sedan.
            const submit = document.getElementById('trail-answer');
            const picksFirst = !feedback && options.length >= 3;
            choiceRoot = ReactDOM.createRoot(document.getElementById('trail-choice'));
            ReactDOM.flushSync(() => choiceRoot.render(
                h(ChoiceQuestion, {
                    options,
                    feedback,
                    speakOptions: label => ({'data-speak': label}),
                    onAnswer: submitChoice,
                    onPick: picksFirst ? id => {
                        trailForm.elements.choice.value = id;
                        submit.disabled = false;
                    } : undefined
                    // Frågan står redan över spalterna när sidan skrivit ut den.
                }, document.querySelector('.ls-question-head') ? null : h('h3', {className: 'ls-question-prompt'}, prompt))
            ));
        }
        document.getElementById('trail-feedback')?.focus({preventScroll: true});
    }
}
