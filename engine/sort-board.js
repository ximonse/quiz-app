// Shared DOM controls for the sorting board.
function sortImageNode(image) {
    const img = document.createElement('img'); img.alt = image.alt; img.draggable = false;
    img.src = '../api/question-image.php?file=' + encodeURIComponent(image.file);
    img.addEventListener('error', () => { img.alt = 'Bilden kunde inte laddas. ' + image.alt; });
    return img;
}
function sortText(entry) { return [entry.title, entry.text].filter(Boolean).join('. ') || entry.image?.alt || ''; }

function sortObjectNode(object) {
    const el = document.createElement('button'); el.type = 'button'; el.className = 'sort-object' + (object.image ? ' has-image' : '');
    el.dataset.id = object.id; el.dataset.flip = ''; el.setAttribute('aria-pressed', 'false');
    if (object.image) el.append(sortImageNode(object.image));
    if (object.text) { const span = document.createElement('span'); span.textContent = object.text; el.append(span); }
    el.setAttribute('aria-label', object.text || object.image.alt);
    return el;
}
function sortFieldNode(field, speak) {
    const wrap = document.createElement('div'); wrap.className = 'sort-field'; wrap.dataset.dropTarget = '';
    const head = document.createElement('div'); head.className = 'sort-field-head speakable';
    if (field.image) head.append(sortImageNode(field.image));
    if (field.title) { const h = document.createElement('h3'); h.textContent = field.title; head.append(h); }
    if (field.text) { const p = document.createElement('p'); p.textContent = field.text; head.append(p); }
    if (speak) attachLongPress(head, () => speak(sortText(field)));
    const zone = document.createElement('div'); zone.className = 'sort-zone'; zone.dataset.field = field.id; zone.tabIndex = 0;
    zone.setAttribute('aria-label', 'Fält: ' + sortText(field));
    wrap.append(head, zone); return wrap;
}
