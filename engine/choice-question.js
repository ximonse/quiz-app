// Renders one choice interaction. The host owns the prompt, grading and progression.
// onPick opts in to select-then-submit: the host owns the submit button and
// grades when the pupil presses it. Without it a click answers straight away.
function ChoiceQuestion({children, options, onAnswer, onPick, speakOptions, feedback}) {
    const h = React.createElement;
    const [picked, setPicked] = React.useState(null);
    const style = {
        background: 'var(--card-bg)',
        color: 'var(--text-primary)',
        borderColor: 'var(--border)'
    };

    return h(React.Fragment, null, children,
        h('div', {className: 'mt-4 space-y-2'}, options.map(({id, label}) => {
            let className = 'w-full text-left px-4 py-3 rounded-lg border text-sm';
            if (!feedback) {
                className += ' transition-colors hover:border-blue-400';
                if (id === picked) className += ' answer-picked';
            } else if (id === feedback.selectedId) {
                className += feedback.correct ? ' answer-correct-pulse' : ' answer-wrong';
            } else if (!feedback.correct && id === feedback.correctId) {
                className += ' answer-correct-glow';
            }

            return h('button', {
                key: id, type: 'button', style, className,
                disabled: Boolean(feedback),
                'aria-pressed': onPick && !feedback ? String(id === picked) : undefined,
                onClick: feedback ? undefined : () => {
                    if (!onPick) { onAnswer(id); return; }
                    setPicked(id);
                    onPick(id);
                },
                ...(!feedback && speakOptions ? speakOptions(label) : {})
            }, label);
        }))
    );
}
