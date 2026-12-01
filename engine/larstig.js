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
    const {prompt, options, feedback} = JSON.parse(trailQuestion.textContent);
    const h = React.createElement;
    ReactDOM.createRoot(document.getElementById('trail-choice')).render(
        h(ChoiceQuestion, {
            options,
            feedback,
            onAnswer(id) {
                trailForm.elements.choice.value = id;
                trailForm.requestSubmit(document.getElementById('trail-answer'));
            }
        }, h('h3', null, prompt))
    );
    document.getElementById('trail-feedback')?.focus();
}
