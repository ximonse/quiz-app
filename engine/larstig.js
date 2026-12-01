document.getElementById('trail-read').addEventListener('click', event => {
    speakText(event.currentTarget.dataset.text, 'sv', true);
});
document.querySelector('.ls-step[aria-current="step"]')?.scrollIntoView({block: 'nearest', inline: 'nearest'});
const trailForm = document.getElementById('trail-form');
document.getElementById('trail-materials')?.addEventListener('change', () => {
    trailForm.requestSubmit(document.getElementById('trail-checklist'));
});
document.querySelector('.ls-support')?.addEventListener('toggle', event => {
    if (event.currentTarget.open) trailForm.elements.support.value = '1';
});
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
        const speak = text => speakText(text, 'sv', true);
        if (fields) fields.replaceChildren(...question.fields.map(field => sortFieldNode(field, speak)));
        tray.replaceChildren(...question.objects.map(sortObjectNode));
        const board = DragBoard({root, containerSelector: '[data-field]', onSpeak: object => speak(object.getAttribute('aria-label'))});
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
            board.lock(true);
            root.querySelectorAll('.sort-object').forEach(button => { button.disabled = true; });
        } else {
            trailForm.addEventListener('submit', event => {
                if (event.submitter?.value !== 'answer') return;
                const moves = line ? [...line.querySelectorAll('.sort-object')].map(object => object.dataset.id) :
                    [...root.querySelectorAll('.sort-object')].map(object =>
                    [object.dataset.id, object.closest('[data-field]').dataset.field || null]);
                trailForm.elements.choice.value = JSON.stringify(moves);
            });
        }
    } else if (question.type === 'image_choice') {
        const root = document.getElementById('trail-pictures');
        const submit = document.getElementById('trail-answer');
        const selected = new Set(question.feedback?.selected);
        if (!question.feedback && question.multiple) submit.disabled = true;
        root.replaceChildren(...question.choices.map((choice, index) => {
            const button = pictureChoiceNode(choice, index);
            button.disabled = Boolean(question.feedback);
            button.setAttribute('aria-pressed', String(selected.has(choice.id)));
            button.addEventListener('click', () => {
                if (!question.multiple) {
                    submitChoice(JSON.stringify([choice.id]));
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
        ReactDOM.createRoot(document.getElementById('trail-choice')).render(
            h(ChoiceQuestion, {
                options,
                feedback,
                onAnswer: submitChoice
            }, h('h3', null, prompt))
        );
    }
    document.getElementById('trail-feedback')?.focus();
}
