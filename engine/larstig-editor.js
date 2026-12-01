(() => {
    const json = document.getElementById('document');
    if (!json) return;
    const raw = document.getElementById('trail-json');
    const root = document.getElementById('trail-fields');
    let draft;

    function add(parent, tag, text) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        parent.append(node);
        return node;
    }

    function sync() {
        json.value = JSON.stringify(draft, null, 2);
    }

    function field(parent, label, value, update, type = 'text') {
        const wrapper = add(parent, 'label');
        add(wrapper, 'span', label);
        const control = add(wrapper, type === 'textarea' || Array.isArray(type) ? (Array.isArray(type) ? 'select' : type) : 'input');
        if (control.tagName === 'INPUT') control.type = type;
        if (control.tagName === 'TEXTAREA') control.rows = 3;
        if (Array.isArray(type)) {
            for (const [key, name] of type) add(control, 'option', name).value = key;
        }
        if (type === 'checkbox') control.checked = value;
        else control.value = value ?? '';
        control.addEventListener('input', () => {
            update(type === 'checkbox' ? control.checked : control.value);
            sync();
        });
        return control;
    }

    function edit(parent, object, key, label, type, optional = false) {
        return field(parent, label, object[key], value => {
            if (optional && !value) delete object[key];
            else object[key] = value;
        }, type);
    }

    function lines(parent, object, key, label) {
        field(parent, label, (object[key] ?? []).join('\n'), value => {
            object[key] = value.split('\n').map(line => line.trim()).filter(Boolean);
        }, 'textarea');
    }

    function group(parent, title) {
        const fieldset = add(parent, 'fieldset');
        add(fieldset, 'legend', title);
        return fieldset;
    }

    function picture(parent, image) {
        if (!image) return;
        const preview = add(parent, 'img');
        preview.src = '../api/question-image.php?file=' + encodeURIComponent(image.file);
        preview.alt = image.alt;
        edit(parent, image, 'alt', 'Alternativtext').addEventListener('input', event => {
            preview.alt = event.target.value;
        });
    }

    function orderedItems(parent, objects) {
        const list = add(parent, 'div');
        const status = add(parent, 'p');
        status.setAttribute('role', 'status');
        function show(focusIndex) {
            list.replaceChildren();
            const groups = objects.map((object, index) => {
                const row = group(list, 'Position ' + (index + 1));
                edit(row, object, 'text', 'Text');
                picture(row, object.image);
                for (const [direction, caption] of [[-1, 'Flytta upp'], [1, 'Flytta ned']]) {
                    const button = add(row, 'button', caption);
                    button.type = 'button';
                    const target = index + direction;
                    button.disabled = target < 0 || target >= objects.length;
                    button.addEventListener('click', () => {
                        [objects[index], objects[target]] = [objects[target], objects[index]];
                        sync();
                        show(target);
                        status.textContent = 'Flyttad till position ' + (target + 1) + '.';
                    });
                }
                return row;
            });
            groups[focusIndex]?.querySelector('input').focus();
        }
        show();
    }

    function question(parent, block) {
        const {quizType, item} = block.source;
        if (!item) return;
        if (quizType === 'fact') {
            edit(parent, item, 'concept', 'Fråga', 'textarea');
            edit(parent, item, 'description', 'Rätt svar');
        } else if (quizType === 'glossary') {
            edit(parent, item, 'sentence', 'Mening', 'textarea');
            edit(parent, item, 'word', 'Ord');
            edit(parent, item, 'translation', 'Rätt svar');
        } else {
            edit(parent, item, 'question', 'Fråga', 'textarea');
        }
        if (quizType === 'fact' || quizType === 'glossary') {
            lines(parent, item, 'wrong_options', 'Felsvar, ett per rad');
        }
        picture(parent, item.image);
        if (quizType === 'sort') {
            const controls = [];
            const choices = () => [['', 'Ingen kategori'], ...item.fields.map((category, index) =>
                [category.id, category.title || category.image?.alt || 'Kategori ' + (index + 1)])];
            function refreshCategories() {
                const options = choices();
                for (const select of controls) {
                    const value = select.value;
                    options.forEach(([key, title], index) => { select.options[index].textContent = title; });
                    select.value = value;
                }
            }
            item.fields.forEach((category, index) => {
                const row = group(parent, 'Kategori ' + (index + 1));
                edit(row, category, 'title', 'Kategorinamn').addEventListener('input', refreshCategories);
                edit(row, category, 'text', 'Beskrivning');
                picture(row, category.image);
            });
            item.objects.forEach((object, index) => {
                const row = group(parent, 'Sorteringsobjekt ' + (index + 1));
                edit(row, object, 'text', 'Text');
                controls.push(field(row, 'Rätt kategori', object.field ?? '', value => {
                    object.field = value || null;
                }, choices()));
                picture(row, object.image);
            });
        }
        if (quizType === 'order') orderedItems(parent, item.objects);
        if (quizType === 'image_choice') item.choices.forEach((choice, index) => {
            const row = group(parent, 'Svarsalternativ ' + (index + 1));
            picture(row, choice.image);
            edit(row, choice, 'correct', 'Rätt alternativ', 'checkbox');
        });
        edit(parent, block, 'correctFeedback', 'Återkoppling vid rätt svar', 'textarea', true);
        edit(parent, block, 'incorrectFeedback', 'Återkoppling vid felsvar', 'textarea', true);
    }

    const names = {introduction:'Introduktion', text:'Undervisningstext', checklist:'Checklista', image:'Bild',
        video:'Film', practical:'Praktisk uppgift', question:'Fråga', conclusion:'Avslutning'};
    function blockFields(parent, block) {
        const panel = group(parent, names[block.type] ?? block.type);
        if (block.type === 'question') {
            question(panel, block);
            return;
        }
        if (block.type === 'checklist') {
            block.items.forEach((item, index) => {
                const row = group(panel, 'Punkt ' + (index + 1));
                edit(row, item, 'label', 'Text');
                edit(row, item, 'required', 'Obligatorisk', 'checkbox');
            });
            return;
        }
        if (block.type === 'text' || block.type === 'introduction') edit(panel, block, 'body', 'Text', 'textarea');
        if (block.type === 'conclusion') {
            edit(panel, block, 'summary', 'Sammanfattning', 'textarea');
            edit(panel, block, 'nextAction', 'Vad eleven gör härnäst');
        }
        if (block.type === 'video' || block.type === 'practical') edit(panel, block, 'instruction', 'Instruktion', 'textarea');
        if (block.type === 'practical') lines(panel, block, 'criteria', 'Kriterier, ett per rad');
        if (block.type === 'video') {
            edit(panel, block, 'title', 'Filmens titel');
            edit(panel, block, 'description', 'Beskrivning', 'textarea', true);
            if (block.resource.kind === 'link') edit(panel, block.resource, 'url', 'Filmlänk');
        }
        if (block.type === 'image') {
            edit(panel, block, 'alt', 'Alternativtext');
            edit(panel, block, 'caption', 'Bildtext', 'textarea', true);
        }
        if (block.resource?.kind === 'placeholder') edit(panel, block.resource, 'note', 'Text för platshållaren');
    }

    function render() {
        root.replaceChildren();
        root.hidden = true;
        try {
            draft = JSON.parse(json.value);
            if (!Array.isArray(draft?.moments) || !draft.moments.length) return false;
            add(root, 'h2', 'Redigera utkast');
            edit(root, draft, 'title', 'Lärstigens titel');
            edit(root, draft, 'audience', 'Målgrupp');
            lines(root, draft, 'learningGoals', 'Lärandemål, ett per rad');
            draft.moments.forEach((moment, index) => {
                const panel = add(root, 'details');
                const heading = add(panel, 'summary', moment.title || 'Moment ' + (index + 1));
                panel.open = index === 0;
                edit(panel, moment, 'title', 'Momentets titel').addEventListener('input', event => {
                    heading.textContent = event.target.value || 'Moment ' + (index + 1);
                });
                moment.blocks.forEach(block => blockFields(panel, block));
            });
            root.hidden = false;
            return true;
        } catch {
            return false;
        }
    }

    if (render()) raw.open = false;
    let rawEdited = false;
    json.addEventListener('input', () => { rawEdited = true; root.hidden = true; });
    raw.addEventListener('toggle', () => {
        if (raw.open || !rawEdited) return;
        if (render()) rawEdited = false;
        else raw.open = true;
    });
})();
