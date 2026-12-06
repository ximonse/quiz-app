// Shared drag-and-drop for sort and order quizzes.
// Items always live inside flex containers, so they can never overlap: a drop
// only picks a container and an index, and the others make room (FLIP animated).
// Pointer Events work for mouse, pen and iPad touch; tap-to-select is the
// keyboard/motor-friendly alternative. Holding still on an item speaks it
// (timing from hold-speak.js, which must load first).
const DRAG_THRESHOLD = 8;
// Answer reveals glide slowly so pupils can follow where each object belongs.
const REVEAL_MS = 900;
function flipAnimate(root, change, duration = 260) {
    const nodes = [...root.querySelectorAll('[data-flip]')];
    const before = new Map(nodes.map(n => [n, n.getBoundingClientRect()]));
    change();
    for (const node of nodes) {
        const a = before.get(node), b = node.getBoundingClientRect();
        const dx = a.left - b.left, dy = a.top - b.top;
        if ((dx || dy) && node.animate) node.animate([{transform: `translate(${dx}px,${dy}px)`}, {transform: 'none'}], {duration, easing: 'ease-in-out'});
    }
}
function insertionIndex(container, x, y, dragged, axis) {
    const children = [...container.children].filter(c => c !== dragged && c.matches('[data-flip]'));
    for (let i = 0; i < children.length; i++) {
        const r = children[i].getBoundingClientRect();
        if (axis === 'x' && x < r.left + r.width / 2) return i;
        if (axis === 'y' && y < r.top + r.height / 2) return i;
        if (!axis && (y < r.top || (y <= r.bottom && x < r.left + r.width / 2))) return i;
    }
    return children.length;
}
// A container may set data-axis="x"|"y" for single-row/column lines (order quiz).
function DragBoard({root, containerSelector, onSpeak = () => {}, onChange = () => {}}) {
    const axisOf = container => container.dataset.axis || null;
    let locked = false, selected = null, drag = null;
    function containerOf(el) { return el.closest(containerSelector); }
    function place(el, container, index, duration) {
        flipAnimate(root, () => {
            const siblings = [...container.children].filter(c => c !== el && c.matches('[data-flip]'));
            container.insertBefore(el, siblings[index] || null);
        }, duration);
        onChange();
    }
    function select(el) {
        if (selected) selected.setAttribute('aria-pressed', 'false');
        selected = selected === el ? null : el;
        if (selected) selected.setAttribute('aria-pressed', 'true');
        root.classList.toggle('has-selection', !!selected);
    }
    function containerAt(x, y) {
        const hit = document.elementFromPoint(x, y);
        return hit && hit.closest(containerSelector) && root.contains(hit) ? hit.closest(containerSelector) : null;
    }
    function startDrag(state, e) {
        const el = state.el, rect = el.getBoundingClientRect();
        const ghost = el.cloneNode(true); ghost.removeAttribute('data-flip'); ghost.classList.add('drag-ghost');
        Object.assign(ghost.style, {width: rect.width + 'px', height: rect.height + 'px', left: rect.left + 'px', top: rect.top + 'px'});
        document.body.append(ghost); el.classList.add('drag-placeholder');
        drag = {...state, ghost, offX: e.clientX - rect.left, offY: e.clientY - rect.top};
        if (selected) select(selected);
    }
    function moveDrag(e) {
        drag.ghost.style.left = (e.clientX - drag.offX) + 'px'; drag.ghost.style.top = (e.clientY - drag.offY) + 'px';
        if (e.clientY < 50) window.scrollBy(0, -12); else if (e.clientY > innerHeight - 50) window.scrollBy(0, 12);
        const target = containerAt(e.clientX, e.clientY);
        if (!target) return;
        const index = insertionIndex(target, e.clientX, e.clientY, drag.el, axisOf(target));
        const position = [...target.children].filter(c => c.matches('[data-flip]')).indexOf(drag.el);
        if (containerOf(drag.el) !== target || position !== index) place(drag.el, target, index);
    }
    function endDrag() {
        const {ghost, el} = drag; drag = null;
        const r = el.getBoundingClientRect();
        const done = () => { ghost.remove(); el.classList.remove('drag-placeholder'); };
        if (ghost.animate) ghost.animate([{left: ghost.style.left, top: ghost.style.top}, {left: r.left + 'px', top: r.top + 'px'}], {duration: 140}).onfinish = done; else done();
    }
    root.addEventListener('pointerdown', e => {
        const el = e.target.closest('[data-flip]');
        if (!el || !root.contains(el) || e.button > 0) return;
        const state = {el, x: e.clientX, y: e.clientY, moved: false, spoke: false};
        const isTrail = Boolean(root.closest('.larstig'));
        state.timer = setTimeout(() => {
            state.spoke = true;
            if (isTrail) onSpeak(el, e.pointerType === 'touch');
            else speakOnHold(e.pointerType, () => onSpeak(el));
        }, isTrail ? TRAIL_HOLD_SPEAK_MS : HOLD_SPEAK_MS);
        const move = ev => {
            if (!state.moved && Math.hypot(ev.clientX - state.x, ev.clientY - state.y) > DRAG_THRESHOLD) {
                state.moved = true; clearTimeout(state.timer);
                if (!locked) startDrag(state, ev);
            }
            if (drag) { ev.preventDefault(); moveDrag(ev); }
        };
        const up = () => {
            clearTimeout(state.timer); window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); window.removeEventListener('pointercancel', up);
            if (drag) endDrag();
            else if (!state.moved && !state.spoke && !locked) state.tapped = true;
        };
        window.addEventListener('pointermove', move, {passive: false}); window.addEventListener('pointerup', up); window.addEventListener('pointercancel', up);
        el.addEventListener('click', ev => { ev.stopPropagation(); if (state.tapped) select(el); }, {once: true});
    });
    // Keyboard: Enter/Space on an item triggers click without pointer events.
    root.addEventListener('keydown', e => {
        if ((e.key === 'Enter' || e.key === ' ') && !locked) {
            const item = e.target.closest('[data-flip]'), container = e.target.matches(containerSelector) ? e.target : null;
            if (item) { e.preventDefault(); select(item); }
            else if (container && selected) { e.preventDefault(); const el = selected; select(el); place(el, container, container.children.length); }
        }
    });
    root.addEventListener('click', e => {
        if (locked || !selected || e.target.closest('[data-flip]')) return;
        const container = e.target.closest('[data-drop-target]')?.querySelector(containerSelector) || e.target.closest(containerSelector);
        if (!container || !root.contains(container)) return;
        const el = selected; select(el); place(el, container, insertionIndex(container, e.clientX, e.clientY, el, axisOf(container)));
    });
    return {
        place, flip: (change, duration) => flipAnimate(root, change, duration),
        lock(value) { locked = value; if (selected) select(selected); },
    };
}
if (typeof module !== 'undefined') module.exports = {insertionIndex};
