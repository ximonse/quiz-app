// Hold-to-listen for all quiz players: holding still on text for a second reads
// it aloud, instead of showing 🔊 buttons. The only visible speaker is the mute
// switch in the header, and it silences this too.
// Elements opt in with data-speak="text", inheriting data-speak-lang from the
// nearest ancestor that sets it (Swedish when none does), or through
// attachLongPress() when the text must be computed when the hold fires.
// A hold never counts as a tap: the click that follows it is swallowed, so
// holding on an answer option or a flashcard only reads it.
const HOLD_SPEAK_MS = 1000, TRAIL_HOLD_SPEAK_MS = 800, HOLD_MOVE_PX = 8;
let holdSpokeAt = 0;
let touchSpeechReady = false;
let firstTouchSpeech = null;
function holdSpeakSwallowsClick() { return Date.now() - holdSpokeAt < 5000; }

function speakOnHold(pointerType, speak) {
    if (pointerType === 'touch' && !touchSpeechReady) firstTouchSpeech = speak;
    else speak();
}

function attachLongPress(el, speak) {
    let timer = null, start = null;
    const cancel = () => { clearTimeout(timer); timer = null; };
    el.addEventListener('pointerdown', e => {
        start = [e.clientX, e.clientY];
        cancel();
        timer = setTimeout(() => {
            timer = null; holdSpokeAt = Date.now();
            speakOnHold(e.pointerType, speak);
        }, HOLD_SPEAK_MS);
    });
    el.addEventListener('pointermove', e => { if (timer && Math.hypot(e.clientX - start[0], e.clientY - start[1]) > HOLD_MOVE_PX) cancel(); });
    for (const type of ['pointerup', 'pointercancel', 'pointerleave']) el.addEventListener(type, cancel);
    el.addEventListener('contextmenu', e => e.preventDefault());
}
(function () {
    let timer = null, start = null;
    const cancel = () => { clearTimeout(timer); timer = null; };
    const speakable = e => e.target.closest && e.target.closest('[data-speak]');
    document.addEventListener('pointerdown', e => {
        holdSpokeAt = 0; firstTouchSpeech = null; cancel();
        if (e.button !== 0 || !e.isPrimary) return;
        const el = speakable(e); if (!el) return;
        const isTrail = Boolean(el.closest('.larstig'));
        if (isTrail && ttsIsMuted()) return;
        start = [e.clientX, e.clientY];
        timer = setTimeout(() => {
            timer = null; holdSpokeAt = Date.now();
            const speak = () => {
                if (!el.isConnected || ttsIsMuted()) return;
                const lang = el.closest('[data-speak-lang]')?.dataset.speakLang || 'sv';
                if (isTrail && e.pointerType === 'touch') speakTextImmediately(el.dataset.speak, lang);
                else speakText(el.dataset.speak, lang);
            };
            if (isTrail) speak();
            else speakOnHold(e.pointerType, speak);
        }, isTrail ? TRAIL_HOLD_SPEAK_MS : HOLD_SPEAK_MS);
    }, true);
    document.addEventListener('pointermove', e => { if (timer && Math.hypot(e.clientX - start[0], e.clientY - start[1]) > HOLD_MOVE_PX) cancel(); }, true);
    for (const type of ['pointerup', 'pointercancel']) document.addEventListener(type, cancel, true);
    document.addEventListener('touchcancel', () => { firstTouchSpeech = null; }, true);
    document.addEventListener('keydown', () => { holdSpokeAt = 0; }, true);
    document.addEventListener('click', e => { if (holdSpokeAt && holdSpeakSwallowsClick()) { holdSpokeAt = 0; e.preventDefault(); e.stopPropagation(); } }, true);
    document.addEventListener('contextmenu', e => {
        const el = speakable(e);
        if (el && getComputedStyle(el).userSelect === 'none') e.preventDefault();
    });
    function unlockSpeech() {
        if (!('speechSynthesis' in window)) return;
        const silent = new SpeechSynthesisUtterance(' ');
        silent.volume = 0;
        window.speechSynthesis.speak(silent);
    }
    let trailSpeechPrimed = false;
    function primeTrailSpeech(e) {
        if (trailSpeechPrimed || !e.isTrusted || ttsIsMuted() || navigator.userActivation?.isActive === false) return;
        unlockSpeech();
        trailSpeechPrimed = true;
    }
    // Ordinary quizzes can defer their first touch utterance until release.
    // Lärstig only uses release to enable later holds, never to read the text.
    document.addEventListener('touchend', e => {
        if (document.body?.classList.contains('larstig')) {
            primeTrailSpeech(e);
            return;
        }
        unlockSpeech();
        touchSpeechReady = true;
        const speak = firstTouchSpeech;
        firstTouchSpeech = null;
        if (speak) {
            holdSpokeAt = Date.now();
            speak(true);
        }
    }, {capture: true, once: true, passive: true});
    if (document.body?.classList.contains('larstig')) {
        document.addEventListener('mousedown', primeTrailSpeech);
        document.addEventListener('click', primeTrailSpeech);
    } else {
        document.addEventListener('mousedown', () => {
            if (!touchSpeechReady) unlockSpeech();
        }, {once: true});
    }
    const style = document.createElement('style');
    style.textContent = '[data-speak]{-webkit-touch-callout:none;-webkit-user-select:none;user-select:none}';
    document.head.append(style);
})();
