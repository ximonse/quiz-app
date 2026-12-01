document.getElementById('trail-read').addEventListener('click', event => {
    speakText(event.currentTarget.dataset.text, 'sv', true);
});
document.querySelector('.ls-step[aria-current="step"]')?.scrollIntoView({block: 'nearest', inline: 'nearest'});
const trailQuestion = document.getElementById('trail-question');
if (trailQuestion) {
    const {prompt, options, feedback} = JSON.parse(trailQuestion.textContent);
    const form = document.getElementById('trail-form');
    const h = React.createElement;
    ReactDOM.createRoot(document.getElementById('trail-choice')).render(
        h(ChoiceQuestion, {
            options,
            feedback,
            onAnswer(id) {
                form.elements.choice.value = id;
                form.requestSubmit(document.getElementById('trail-answer'));
            }
        }, h('h3', null, prompt))
    );
    document.getElementById('trail-feedback')?.focus();
}
