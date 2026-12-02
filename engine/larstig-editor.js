(() => {
    const json = document.getElementById('document');
    if (!json) return;
    const raw = document.getElementById('trail-json');
    const root = document.getElementById('trail-fields');
    let draft;
    let activeId;
    const selectionKey = 'larstig-editor:' + location.search;
    try { activeId = sessionStorage.getItem(selectionKey); } catch {}
    const status = document.getElementById('trail-editor-status');
    const original = json.value;
    document.getElementById('trail-preview')?.addEventListener('click', event => {
        if (json.value === original) return;
        event.preventDefault();
        status.hidden = false;
        status.textContent = 'Spara utkastet för att förhandsgranska dina ändringar.';
    });
    const ownedImages = JSON.parse(root.dataset.images || '[]');
    const questionTypes = [['fact','Faktafråga'], ['glossary','Glosfråga'], ['sort','Sorteringsfråga'],
        ['order','Ordningsfråga'], ['image_choice','Bildfråga']];
    const momentTypes = [['prepare','Material'], ['read','Läs'], ['watch','Titta'],
        ['do','Gör'], ['practice','Träna'], ['finish','Färdig']];

    function newId(prefix) {
        const bytes = crypto.getRandomValues(new Uint8Array(8));
        return prefix + '-' + Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    }

    function newQuestion(quizType) {
        const items = {
            fact: () => ({concept:'', description:'', wrong_options:[]}),
            glossary: () => ({sentence:'', word:'', translation:'', wrong_options:[]}),
            sort: () => ({question:'', fields:[{id:'a',title:''},{id:'b',title:''}],
                objects:[{id:'one',text:'',field:'a'},{id:'two',text:'',field:'b'}]}),
            order: () => ({question:'', objects:[{id:'one',text:''},{id:'two',text:''}]}),
            image_choice: () => ({question:'', choices:[{id:'a',image:{file:'',alt:''},correct:true},
                {id:'b',image:{file:'',alt:''},correct:false}]})
        };
        return {id:newId('question'), type:'question', source:{kind:'inline', quizType, item:items[quizType]()}};
    }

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

    function picture(parent, image, chooseFile = false) {
        if (!image) return;
        const preview = add(parent, 'img');
        function showImage() {
            preview.hidden = !image.file;
            if (image.file) preview.src = '../api/question-image.php?file=' + encodeURIComponent(image.file);
            preview.alt = image.alt;
        }
        showImage();
        if (chooseFile) {
            const files = [...new Set([image.file, ...ownedImages].filter(Boolean))];
            field(parent, 'Välj bild', image.file, file => { image.file = file; showImage(); },
                [['', 'Välj en uppladdad bild'], ...files.map((file, index) => [file, 'Bild ' + (index + 1)])]);
        }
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
        if (quizType === 'image_choice') {
            const answers = add(parent, 'div');
            answers.className = 'trail-answers';
            item.choices.forEach((choice, index) => {
                const row = group(answers, 'Svarsalternativ ' + (index + 1));
                row.className = 'trail-answer';
                row.dataset.correct = String(choice.correct);
                picture(row, choice.image, true);
                edit(row, choice, 'correct', 'Rätt alternativ', 'checkbox').addEventListener('input', () => {
                    row.dataset.correct = String(choice.correct);
                });
            });
        }
        edit(parent, block, 'correctFeedback', 'Återkoppling vid rätt svar', 'textarea', true);
        edit(parent, block, 'incorrectFeedback', 'Återkoppling vid felsvar', 'textarea', true);
    }

    const names = {introduction:'Introduktion', text:'Undervisningstext', checklist:'Checklista', image:'Bild',
        video:'Film', practical:'Praktisk uppgift', question:'Fråga', conclusion:'Avslutning'};
    function blockFields(parent, block) {
        const questionName = block.type === 'question' && questionTypes.find(([type]) => type === block.source.quizType)?.[1];
        const panel = group(parent, questionName || names[block.type] || block.type);
        panel.dataset.blockId = block.id;
        if (block.type === 'question') {
            question(panel, block);
            return panel;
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

    function action(parent, title, handle) {
        const button = add(parent, 'button', title);
        button.type = 'button';
        button.addEventListener('click', handle);
        return button;
    }

    function removeButton(parent, title, message, remove) {
        action(parent, title, () => {
            if (window.confirm(message)) remove();
        });
    }

    function showEditor(focusId) {
        root.replaceChildren();
        const metadata = add(root, 'section');
        metadata.className = 'trail-panel trail-plan';
        const planHeading = add(metadata, 'h2', 'Lärstigens planering');
        planHeading.id = 'trail-plan-heading';
        metadata.setAttribute('aria-labelledby', planHeading.id);
        const planFields = add(metadata, 'div');
        planFields.className = 'trail-plan-fields';
        edit(planFields, draft, 'title', 'Titel').addEventListener('input', () => {
            const title = document.getElementById('trail-title');
            if (title) title.textContent = draft.title;
        });
        edit(planFields, draft, 'audience', 'Målgrupp');
        lines(planFields, draft, 'learningGoals', 'Lektionsmål, ett per rad');
        const sidebar = add(root, 'aside');
        sidebar.className = 'trail-panel trail-sidebar';
        add(sidebar, 'h2', 'Moment');
        const list = add(sidebar, 'ul');
        const workspace = add(root, 'section');
        workspace.className = 'trail-panel trail-workspace';
        workspace.setAttribute('aria-label', 'Redigera utkast');
        const current = draft.moments.find(moment => moment.id === activeId) ?? draft.moments[0];
        activeId = current.id;
        try { sessionStorage.setItem(selectionKey, activeId); } catch {}

        function refresh(momentId, blockId) {
            activeId = momentId;
            sync();
            showEditor(blockId ?? momentId);
        }

        draft.moments.forEach((moment, index) => {
            const row = add(list, 'li');
            const title = () => moment.title || 'Moment ' + (index + 1);
            const selector = action(row, '', () => {
                if (activeId === moment.id) return;
                activeId = moment.id;
                showEditor(moment.id);
            });
            selector.dataset.momentId = moment.id;
            const symbol = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            symbol.setAttribute('viewBox', '0 0 24 24');
            symbol.setAttribute('aria-hidden', 'true');
            const path = document.createElementNS(symbol.namespaceURI, 'path');
            const icons = {
                prepare:'M4 7h16v13H4zM8 7V4h8v3',
                read:'M12 5v15M3 4c4-1 7 0 9 2 2-2 5-3 9-2v15c-4-1-7 0-9 2-2-2-5-3-9-2z',
                watch:'M4 5h16v14H4zm6 3 6 4-6 4z',
                do:'m4 20 4-1L20 7l-4-4L4 15zM13 6l4 4',
                practice:'M20 7a9 9 0 1 0 1 8M20 2v5h-5',
                finish:'M5 22V3h14l-3 5 3 5H5'
            };
            path.setAttribute('d', icons[moment.label] ?? icons.read);
            symbol.append(path);
            selector.append(symbol);
            const label = add(selector, 'span', title());
            if (moment !== current) return;
            selector.setAttribute('aria-current', 'true');
            const panel = workspace;
            const heading = add(panel, 'h2', title());
            edit(panel, moment, 'title', 'Momentets titel').addEventListener('input', () => {
                heading.textContent = title();
                label.textContent = title();
            });
            field(panel, 'Typ av moment', moment.label, value => {
                moment.label = value;
                path.setAttribute('d', icons[value] ?? icons.read);
                if (value !== 'do') delete moment.workIcon;
            }, momentTypes);
            moment.blocks.forEach((block, blockIndex) => {
                const fields = blockFields(panel, block);
                if (block.type === 'question') {
                    removeButton(fields, 'Ta bort fråga', 'Ta bort frågan från utkastet?', () => {
                        if (moment.blocks.length === 1) {
                            const replacement = {id:newId('text'), type:'text', body:''};
                            moment.blocks[0] = replacement;
                            refresh(moment.id, replacement.id);
                        } else {
                            moment.blocks.splice(blockIndex, 1);
                            refresh(moment.id);
                        }
                    });
                }
            });
            if (moment.blocks.length < 20) {
                const availableTypes = ownedImages.length >= 2 ? questionTypes : questionTypes.filter(([key]) => key !== 'image_choice');
                let type = 'fact';
                field(panel, 'Frågetyp', type, value => { type = value; }, availableTypes);
                action(panel, 'Lägg till fråga', () => {
                    const block = newQuestion(type);
                    const end = moment.blocks.findIndex(entry => entry.type === 'conclusion');
                    moment.blocks.splice(end === -1 ? moment.blocks.length : end, 0, block);
                    refresh(moment.id, block.id);
                });
                if (availableTypes.length < questionTypes.length) add(panel, 'p', 'En ny bildfråga kräver två uppladdade bilder.');
            }
            if (!moment.blocks.some(block => ['introduction','conclusion'].includes(block.type))) {
                removeButton(panel, 'Ta bort moment', 'Ta bort momentet och alla dess frågor från utkastet?', () => {
                    const removedIds = new Set(moment.blocks.map(block => block.id));
                    draft.moments.splice(index, 1);
                    for (const remaining of draft.moments) {
                        for (const block of remaining.blocks) {
                            if (removedIds.has(block.supportTextBlockId)) delete block.supportTextBlockId;
                        }
                    }
                    refresh(draft.moments[Math.max(0, index - 1)].id);
                });
            }
        });
        if (draft.moments.length < 20) {
            action(sidebar, 'Lägg till moment', () => {
                const id = newId('moment');
                const block = {id:newId('text'), type:'text', body:''};
                draft.moments.splice(draft.moments.length - 1, 0, {id,label:'read',title:'',blocks:[block]});
                refresh(id, block.id);
            });
        }
        if (focusId) {
            const field = root.querySelector(`[data-block-id="${CSS.escape(focusId)}"] :is(input,textarea,select)`);
            const summary = root.querySelector(`[data-moment-id="${CSS.escape(focusId)}"]`);
            (field || summary)?.focus();
        }
    }

    function render() {
        root.hidden = true;
        try {
            draft = JSON.parse(json.value);
            if (!Array.isArray(draft?.moments) || !draft.moments.length) return false;
            showEditor();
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
