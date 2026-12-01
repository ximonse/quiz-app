// Renders one choice interaction. The host owns the prompt, grading and progression.
function ChoiceQuestion({children, options, onAnswer, speakOptions, feedback}) {
    const h = React.createElement;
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
            } else if (id === feedback.selectedId) {
                className += feedback.correct ? ' answer-correct-pulse' : ' answer-wrong';
            } else if (!feedback.correct && id === feedback.correctId) {
                className += ' answer-correct-glow';
            }

            return h('button', {
                key: id, type: 'button', style, className,
                disabled: Boolean(feedback),
                onClick: feedback ? undefined : () => onAnswer(id),
                ...(!feedback && speakOptions ? speakOptions(label) : {})
            }, label);
        }))
    );
}
