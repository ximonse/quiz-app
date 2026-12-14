(() => {
    const json = document.getElementById('document');
    if (!json) return;
    const raw = document.getElementById('trail-json');
    const root = document.getElementById('trail-fields');
    let draft;
    let activeId;
    const settings = document.getElementById('trail-settings');
    let planningOpen = !settings;
    settings?.addEventListener('click', () => {
        const plan = document.getElementById('trail-plan');
        if (!plan) return;
        planningOpen = !planningOpen;
        plan.hidden = !planningOpen;
        settings.setAttribute('aria-expanded', String(planningOpen));
    });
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
        ['order','Ordningsfråga'], ['image_choice','Bildfråga'], ['image_hotspot','Peka ut på bilden']];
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
                {id:'b',image:{file:'',alt:''},correct:false}]}),
            image_hotspot: () => ({question:'', image:{file:'',alt:''}, correctAreaId:'', areas:[]})
        };
        return {id:newId('question'), type:'question', source:{kind:'inline', quizType, item:items[quizType]()}};
    }

    function add(parent, tag, text) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        parent.append(node);
        return node;
    }

    // Textrutorna växer efter sitt innehåll: all text syns utan att man rullar inuti rutan.
    function grow(area) {
        area.style.height = '0px';
        area.style.height = (area.scrollHeight + 2) + 'px';
    }
    function growAll() {
        for (const area of root.querySelectorAll('textarea')) {
            if (!area.getClientRects().length) continue;
            area.rows = 1;
            grow(area);
        }
    }
    // Ett fält som just blivit synligt, till exempel i Inställningar, mäts först då.
    root.addEventListener('toggle', growAll, true);
    root.addEventListener('input', event => {
        if (event.target instanceof HTMLTextAreaElement) grow(event.target);
    });
    document.fonts?.ready.then(growAll);
    window.addEventListener('resize', growAll);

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
        return field(parent, label, (object[key] ?? []).join('\n'), value => {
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

    function newHotspotArea(index) {
        return {id:newId('area'), shape:'rectangle', x:100+(index%3)*300, y:200+Math.floor(index/3)*400,
            width:200, height:280};
    }

    function hotspotFields(parent, item) {
        const files = [...new Set([item.image.file, ...ownedImages].filter(Boolean))];
        const imageChoice = field(parent, 'Välj bild', item.image.file, file => {
            item.image.file = file;
            showImage();
        }, [['', 'Välj en uppladdad bild'], ...files.map((file, index) => [file, 'Bild ' + (index + 1)])]);
        edit(parent, item.image, 'alt', 'Alternativtext');
        const toolbar = add(parent, 'div');
        toolbar.className = 'trail-hotspot-toolbar';
        const status = add(parent, 'p');
        status.className = 'trail-hotspot-status';
        status.setAttribute('role','status');
        const board = add(parent, 'div');
        board.className = 'ls-hotspot-image trail-hotspot-board';
        const image = add(board, 'img');
        image.alt = '';
        image.draggable = false;
        const guide = trailHotspotSvg('svg');
        guide.classList.add('trail-hotspot-guide');
        guide.setAttribute('viewBox','0 0 1000 1000');
        guide.setAttribute('preserveAspectRatio','none');
        guide.setAttribute('aria-hidden','true');
        const guidePolygon = trailHotspotSvg('polygon');
        const guideLine = trailHotspotSvg('polyline');
        const guideVertices = trailHotspotSvg('path');
        guide.append(guidePolygon, guideLine, guideVertices);
        board.append(guide);
        const controls = add(parent, 'div');
        let current = item.areas[0]?.id;
        let drawId = null, pointerId = null, tap = null, samples = [];
        const areaName = index => 'Område ' + String.fromCharCode(65 + index);
        const areaChoices = () => item.areas.map((area, index) => [area.id, areaName(index)]);
        const draw = action(toolbar, 'Rita område', () => beginDrawing(newId('area'), 'freehand'));
        const redraw = action(toolbar, 'Rita om valt område', () => beginDrawing(current, 'freehand'));
        const plot = action(toolbar, 'Sätt ut punkter', () => beginDrawing(newId('area'), 'points'));
        const replot = action(toolbar, 'Rita om med punkter', () => beginDrawing(current, 'points'));
        const undoPoint = action(toolbar, 'Ångra sista punkten', () => {
            samples.pop();
            showPoints();
        });
        const savePoints = action(toolbar, 'Spara område', () => {
            const area = trailHotspotPolygon(drawId, samples);
            if (area) storeArea(area, replot);
            else status.textContent = 'Punkterna måste omsluta en yta utan att linjerna korsas. Ångra punkter och försök igen.';
        });
        const cancel = action(toolbar, 'Avbryt ritning', () => {
            const focusTarget = item.areas.some(area => area.id === drawId)
                ? (isPointMode() ? replot : redraw)
                : (isPointMode() ? plot : draw);
            endDrawing('Ritningen avbröts.');
            focusTarget.focus({preventScroll:true});
        });

        const isPointMode = () => board.dataset.drawing === 'points';
        const pointInstructions = 'Tryck längs områdets kant. Sätt minst tre punkter och välj Spara område.';

        function updateToolbar() {
            plot.disabled = draw.disabled = !item.image.file || !image.naturalWidth || item.areas.length >= 6;
            replot.disabled = redraw.disabled = !item.image.file || !image.naturalWidth || !current;
            plot.hidden = replot.hidden = draw.hidden = redraw.hidden = !item.image.file || Boolean(drawId);
            undoPoint.hidden = savePoints.hidden = !isPointMode();
            undoPoint.disabled = samples.length === 0;
            savePoints.disabled = samples.length < 3;
            cancel.hidden = !drawId;
        }

        function showImage() {
            board.hidden = !item.image.file;
            if (item.image.file) image.src = '../api/question-image.php?file=' + encodeURIComponent(item.image.file);
            else image.removeAttribute('src');
            updateToolbar();
        }
        image.addEventListener('load',updateToolbar);
        image.addEventListener('error',updateToolbar);

        function clearStroke() {
            if (pointerId !== null && board.hasPointerCapture(pointerId)) board.releasePointerCapture(pointerId);
            pointerId = null;
            tap = null;
            samples = [];
            guidePolygon.removeAttribute('points');
            guideLine.removeAttribute('points');
            guideVertices.removeAttribute('d');
        }

        function beginDrawing(id, mode) {
            drawId = id;
            board.dataset.drawing = mode;
            board.querySelectorAll('button').forEach(button => { button.disabled = true; });
            imageChoice.disabled = true;
            controls.inert = true;
            status.textContent = isPointMode() ? pointInstructions :
                'Dra runt området på bilden. När du släpper sluts konturen.';
            updateToolbar();
            cancel.focus({preventScroll:true});
        }

        function endDrawing(message) {
            clearStroke();
            drawId = null;
            delete board.dataset.drawing;
            board.querySelectorAll('button').forEach(button => { button.disabled = false; });
            imageChoice.disabled = false;
            controls.inert = false;
            status.textContent = message;
            updateToolbar();
        }

        function imagePoint(event) {
            const bounds = image.getBoundingClientRect();
            return [[event.clientX,bounds.left,bounds.width],[event.clientY,bounds.top,bounds.height]]
                .map(([position,start,size]) => Math.min(1000,Math.max(0,Math.round((position-start)/size*1000))));
        }

        function trackPoint(event) {
            const point = imagePoint(event);
            const previous = samples.at(-1);
            if (previous && Math.hypot(point[0]-previous[0],point[1]-previous[1]) < 4) return;
            let tolerance = 2;
            while (samples.length >= 512) samples = trailHotspotSimplify(samples,tolerance *= 2);
            samples.push(point);
            guidePolygon.setAttribute('points',samples.map(entry => entry.join(',')).join(' '));
        }

        function showPoints() {
            guideLine.setAttribute('points', samples.map(point => point.join(',')).join(' '));
            guideVertices.setAttribute('d', samples.map(point => 'M' + point.join(',') + 'h.1').join(' '));
            status.textContent = samples.length === 64 ? 'Max 64 punkter. Spara området eller ångra sista punkten.' : pointInstructions;
            updateToolbar();
        }

        function storeArea(area, focusTarget) {
            const index = item.areas.findIndex(entry => entry.id === area.id);
            if (index < 0) item.areas.push(area);
            else item.areas[index] = area;
            current = area.id;
            endDrawing('Området är ritat.');
            sync();
            showAreas();
            showControls();
            focusTarget.focus({preventScroll:true});
        }

        function movedPastTap(event) {
            return Math.hypot(event.clientX-tap.x,event.clientY-tap.y) > 10;
        }

        board.addEventListener('pointerdown', event => {
            if (isPointMode()) {
                tap = event.isPrimary && event.button === 0
                    ? {id:event.pointerId, x:event.clientX, y:event.clientY} : null;
                return;
            }
            if (!drawId || pointerId !== null || event.button !== 0 || !event.isPrimary) return;
            event.preventDefault();
            pointerId = event.pointerId;
            board.setPointerCapture(pointerId);
            trackPoint(event);
        });
        board.addEventListener('pointermove', event => {
            if (tap?.id === event.pointerId && movedPastTap(event)) tap = null;
            if (event.pointerId === pointerId) trackPoint(event);
        });
        board.addEventListener('pointerup', event => {
            if (isPointMode()) {
                if (tap?.id === event.pointerId && !movedPastTap(event) && samples.length < 64) {
                    const point = imagePoint(event);
                    if (!samples.some(([x,y]) => x === point[0] && y === point[1])) {
                        samples.push(point);
                        showPoints();
                    }
                }
                tap = null;
                return;
            }
            if (event.pointerId !== pointerId) return;
            trackPoint(event);
            const area = trailHotspotFreeform(drawId,samples);
            if (!area) {
                clearStroke();
                status.textContent = 'Rita runt en yta i ett sammanhängande drag utan att korsa linjen.';
                return;
            }
            storeArea(area, redraw);
        });
        board.addEventListener('pointercancel', event => {
            if (tap?.id === event.pointerId) tap = null;
            if (event.pointerId !== pointerId) return;
            clearStroke();
            status.textContent = 'Draget avbröts. Du kan rita igen.';
        });
        board.addEventListener('pointerleave', event => {
            if (tap?.id === event.pointerId) tap = null;
        });
        parent.addEventListener('keydown', event => {
            if (drawId && event.key === 'Escape') cancel.click();
        });

        function showAreas() {
            board.querySelectorAll('button').forEach(button => button.remove());
            item.areas.forEach((area, index) => {
                const button = action(board, '', () => {
                    current = area.id;
                    showAreas();
                    showControls();
                    controls.querySelector('select').focus();
                });
                button.className = 'ls-hotspot-area';
                button.dataset.shape = area.shape;
                button.setAttribute('aria-label', areaName(index));
                button.setAttribute('aria-pressed', String(current === area.id));
                for (const [style, key] of [['left','x'], ['top','y'], ['width','width'], ['height','height']]) {
                    button.style[style] = area[key]/10 + '%';
                }
                add(button, 'span', String.fromCharCode(65 + index));
                if (area.shape === 'polygon') trailHotspotDrawPolygon(button,area.points);
            });
            board.append(guide);
            updateToolbar();
        }

        function showControls() {
            controls.replaceChildren();
            const area = item.areas.find(entry => entry.id === current);
            const addArea = action(controls, 'Lägg till rektangel', () => {
                const newArea = newHotspotArea(item.areas.length);
                item.areas.push(newArea);
                current = newArea.id;
                sync();
                showAreas();
                showControls();
                controls.querySelector('select').focus();
            });
            addArea.disabled = item.areas.length >= 6;
            if (!area) return;
            field(controls, 'Område att redigera', current, id => {
                current = id;
                showAreas();
                showControls();
                controls.querySelector('select').focus();
            }, areaChoices());
            if (area.shape !== 'polygon') field(controls, 'Form', area.shape, shape => {
                area.shape = shape;
                showAreas();
            }, [['rectangle','Rektangel'], ['ellipse','Oval']]);
            const dimensions = add(controls, 'div');
            dimensions.className = 'trail-hotspot-dimensions';
            for (const [key, label] of [['x','Från vänster'], ['y','Uppifrån'], ['width','Bredd'], ['height','Höjd']]) {
                const size = key === 'width' || key === 'height';
                const input = field(dimensions, label + ' (%)', area[key]/10, value => {
                    area[key] = value === '' ? null : Math.round(Number(value)*10);
                    showAreas();
                }, 'number');
                input.min = size ? '0.1' : '0';
                input.max = '100';
                input.step = '0.1';
            }
            field(controls, 'Rätt område', item.correctAreaId, id => {
                item.correctAreaId = id;
            }, [['', 'Välj rätt område'], ...areaChoices()]);
            const removeArea = action(controls, 'Ta bort valt område', () => {
                item.areas = item.areas.filter(entry => entry !== area);
                if (item.correctAreaId === current) item.correctAreaId = '';
                current = item.areas[0]?.id;
                sync();
                showAreas();
                showControls();
                (controls.querySelector('select') || controls.querySelector('button')).focus();
            });
            controls.insertBefore(addArea,removeArea);
        }

        image.addEventListener('click', event => {
            const area = item.areas.find(entry => entry.id === current);
            if (drawId || !area) return;
            const [centerX,centerY] = imagePoint(event);
            area.x = Math.min(1000-area.width, Math.max(0, Math.round(centerX-area.width/2)));
            area.y = Math.min(1000-area.height, Math.max(0, Math.round(centerY-area.height/2)));
            sync();
            showAreas();
            showControls();
        });
        showImage();
        showAreas();
        showControls();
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
            edit(parent, item, 'concept', 'Fråga', 'textarea').dataset.prose = 'prompt';
            edit(parent, item, 'description', 'Rätt svar');
        } else if (quizType === 'glossary') {
            edit(parent, item, 'sentence', 'Mening', 'textarea').dataset.prose = 'prompt';
            edit(parent, item, 'word', 'Ord');
            edit(parent, item, 'translation', 'Rätt svar');
        } else {
            edit(parent, item, 'question', 'Fråga', 'textarea').dataset.prose = 'prompt';
        }
        if (quizType === 'fact' || quizType === 'glossary') {
            lines(parent, item, 'wrong_options', 'Felaktiga alternativ, ett per rad');
        }
        if (quizType === 'image_hotspot') hotspotFields(parent, item);
        else picture(parent, item.image);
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
        edit(parent, block, 'correctFeedback', 'Återkoppling vid rätt svar', 'textarea', true).dataset.prose = 'feedback';
        edit(parent, block, 'incorrectFeedback', 'Återkoppling vid felsvar', 'textarea', true).dataset.prose = 'feedback';
    }

    const hints = {"introduction":"Sätter sammanhang och väcker nyfikenhet inför momentet.","text":"Förklarar begrepp och samband på elevens nivå.","image":"Visuellt stöd med beskrivande alternativtext för tillgänglighet.","video":"Kort videoklipp med tydlig tittinstruktion till eleven.","practical":"Aktivitet där eleven skapar, testar eller undersöker.","checklist":"Steg-för-steg-stöd som hjälper eleven hålla struktur.","question":"Kontrollfråga för att befästa förståelsen.","conclusion":"Sammanfattar lärandet och visar vägen vidare."};
    const names = {introduction:'Introduktion', text:'Undervisningstext', checklist:'Checklista', image:'Bild',
        video:'Film', practical:'Praktisk uppgift', question:'Fråga', conclusion:'Avslutning'};
    function blockFields(parent, block, precedingBlocks, index) {
        const questionName = block.type === 'question' && questionTypes.find(([type]) => type === block.source.quizType)?.[1];
        const title = questionName || names[block.type] || block.type;
        const panel = add(parent, 'section');
        panel.className = 'trail-block-editor trail-block rounded-2xl border border-sand-200 bg-white p-5 shadow-2xs space-y-4 transition-shadow hover:shadow-sm';
        panel.dataset.blockId = block.id;
        panel.setAttribute('role','group');
        panel.setAttribute('aria-label',title);
        const top = add(panel, 'div');
        top.className = 'trail-block-top flex items-start justify-between gap-3 pb-3 border-b border-sand-100';
        const titleGroup = add(top, 'div');
        titleGroup.className = 'space-y-0.5';
        const groupTitle = add(titleGroup, 'div');
        groupTitle.className = 'flex items-center gap-2';
        add(groupTitle, 'span','Block ' + (index + 1)).className = 'text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md bg-sand-100 text-stone-600';
        if (questionName) groupTitle.append(window.trailMomentIcons.render({icon:{name:questionIcons[block.source.quizType] ?? 'question'}}));
        add(groupTitle, 'h3', title).className = 'text-base font-bold text-stone-900';
        if (hints[block.type]) add(titleGroup,'p',hints[block.type]).className = 'text-xs text-stone-500';
        if (block.type === 'question') {
            question(panel, block);
            {
                const textBlocks = precedingBlocks.filter(entry => entry.type === 'text');
                if (textBlocks.length || block.supportTextBlockId) {
                    const choices = textBlocks.map(entry => [entry.id, entry.body.slice(0, 70) || 'Undervisningstext']);
                    if (block.supportTextBlockId && !choices.some(([id]) => id === block.supportTextBlockId)) {
                        choices.push([block.supportTextBlockId, 'Befintlig undervisningstext från tidigare moment']);
                    }
                    const sourceOptions = [['', 'Välj text'], ...choices];
                    const modes = [['', 'Utan stödtext'], ['on_request', 'På begäran'], ['inline', 'Synlig vid frågan']];
                    const hasMode = Boolean(block.supportMode);
                    const legacy = block.supportTextBlockId && !hasMode;
                    if (legacy) modes.push(['legacy', 'Befintlig placering']);
                    const selected = legacy ? 'legacy' : (block.supportMode ?? '');
                    const mode = field(panel, 'Undervisningsstöd', selected, value => {
                        if (!value) {
                            delete block.supportTextBlockId;
                            delete block.supportMode;
                            text.value = '';
                        } else {
                            block.supportTextBlockId ??= choices.at(-1)?.[0];
                            text.value = block.supportTextBlockId ?? '';
                            if (value === 'legacy') delete block.supportMode;
                            else block.supportMode = value;
                        }
                        text.closest('label').hidden = !value;
                    }, modes);
                    const text = field(panel, 'Stödtext', block.supportTextBlockId, value => {
                        if (value) block.supportTextBlockId = value;
                        else {
                            delete block.supportTextBlockId;
                            delete block.supportMode;
                            mode.value = '';
                            text.closest('label').hidden = true;
                        }
                    }, sourceOptions);
                    text.closest('label').hidden = !selected;
                }
            }
            return panel;
        }
        if (block.type === 'checklist') {
            block.items.forEach((item, index) => {
                const row = group(panel, 'Punkt ' + (index + 1));
                edit(row, item, 'label', 'Text');
                edit(row, item, 'required', 'Obligatorisk', 'checkbox');
                if (block.items.length > 1) action(row, 'Ta bort punkt', () => {
                    block.items.splice(index, 1);
                    sync();
                    showEditor(block.id);
                });
            });
            if (block.items.length < 20) action(panel, 'Lägg till punkt', () => {
                block.items.push({id:newId('point'), label:'', required:true});
                sync();
                showEditor(block.id);
            });
            return panel;
        }
        if (block.type === 'text' || block.type === 'introduction')
            edit(panel, block, 'body', 'Text', 'textarea').dataset.prose = block.type === 'introduction' ? 'note' : 'body';
        if (block.type === 'conclusion') {
            edit(panel, block, 'summary', 'Sammanfattning', 'textarea').dataset.prose = 'body';
            edit(panel, block, 'nextAction', 'Före Slutför').dataset.prose = 'strong';
            edit(panel, block, 'afterCompletion', 'Praktisk påminnelse när eleven är klar', 'textarea', true)
                .dataset.prose = 'strong';
        }
        if (block.type === 'video' || block.type === 'practical')
            edit(panel, block, 'instruction', 'Instruktion', 'textarea').dataset.prose = 'body';
        if (block.type === 'practical') lines(panel, block, 'criteria', 'Kriterier, ett per rad').dataset.prose = 'list';
        if (block.type === 'video') {
            edit(panel, block, 'title', 'Filmens titel');
            edit(panel, block, 'description', 'Beskrivning', 'textarea', true);
            field(panel, 'Filmresurs', block.resource.kind, kind => {
                block.resource = kind === 'link' ? {kind:'link',url:''} : {kind:'placeholder',note:'Film att lägga till'};
                sync();
                showEditor(block.id);
            }, [['link','Filmlänk'],['placeholder','Platshållare']]);
            if (block.resource.kind === 'link') edit(panel, block.resource, 'url', 'Filmlänk');
        }
        if (block.type === 'image') {
            const selectedFile = block.resource.image?.file ?? '';
            if (ownedImages.length || selectedFile) {
                const options = [['','Platshållare'], ...ownedImages.map(file => [file,file])];
                if (selectedFile && !ownedImages.includes(selectedFile)) options.push([selectedFile, 'Befintlig bild']);
                field(panel, 'Välj bild', selectedFile, value => {
                    block.resource = value ? {kind:'asset',image:{file:value,alt:block.alt || 'Bild i lärstigen'}}
                        : {kind:'placeholder',note:'Bild att lägga till'};
                    sync();
                    showEditor(block.id);
                }, options);
            }
            if (block.resource.image) picture(panel, block.resource.image);
            edit(panel, block, 'alt', 'Alternativtext');
            edit(panel, block, 'caption', 'Bildtext', 'textarea', true).dataset.prose = 'caption';
        }
        if (block.resource?.kind === 'placeholder') edit(panel, block.resource, 'note', 'Text för platshållaren');
        return panel;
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


    const momentPalette = {"intro":["bg-amber-100/90 text-amber-900 border-amber-200","bg-amber-50/60"],"prepare":["bg-stone-200/80 text-stone-800 border-stone-300","bg-stone-50"],"read":["bg-sky-100/90 text-sky-900 border-sky-200","bg-sky-50/50"],"watch":["bg-indigo-100/90 text-indigo-900 border-indigo-200","bg-indigo-50/50"],"do":["bg-emerald-100/90 text-emerald-900 border-emerald-200","bg-emerald-50/50"],"practice":["bg-orange-100/90 text-orange-900 border-orange-200","bg-orange-50/50"],"finish":["bg-teal-100/90 text-teal-900 border-teal-200","bg-teal-50/50"]};
    const questionIcons = {fact:'fact', glossary:'glossary', sort:'sort', order:'order',
        image_choice:'image_choice', image_hotspot:'image_hotspot'};
    const fixedMoment = moment => moment.label === 'purpose' ||
        moment.blocks.some(block => block.type === 'introduction' || block.type === 'conclusion');

    function newBlock(type) {
        const entries = {
            text: {body:''},
            checklist: {items:[{id:newId('point'), label:'', required:true}]},
            image: {alt:'', resource:{kind:'placeholder',note:'Bild att lägga till'}},
            video: {title:'',instruction:'',resource:{kind:'link',url:''}},
            practical: {instruction:'',criteria:[]},
        };
        return {id:newId(type),type,...entries[type]};
    }

    function validSupportOrder(moments) {
        const priorText = new Set();
        for (const block of moments.flatMap(moment => moment.blocks)) {
            if (block.supportTextBlockId && !priorText.has(block.supportTextBlockId)) return false;
            if (block.type === 'text') priorText.add(block.id);
        }
        return true;
    }

    function dropHandle(row, list, moment, move) {
        const handle = add(row, 'button', '☰');
        handle.type = 'button';
        handle.className = 'trail-grip';
        handle.dataset.trailGrip = moment.id;
        handle.setAttribute('aria-label', 'Flytta ' + (moment.title || 'moment'));
        handle.title = 'Dra eller använd pil upp och ned';
        let pointer;
        let frame;
        function marker(y, draw) {
            const movable = [...list.children].filter(item => item.querySelector('.trail-grip'));
            const from = movable.indexOf(row);
            const others = movable.filter(item => item !== row);
            let slot = others.findIndex(item => {
                const b = item.getBoundingClientRect();
                return y < b.top + b.height / 2;
            });
            if (slot < 0) slot = others.length;
            if (draw) {
                for (const item of movable) delete item.dataset.drop;
                if (slot !== from) movable[slot].dataset.drop = slot > from ? 'after' : 'before';
            }
            return draft.moments.indexOf(moment) + slot - from;
        }
        function scroll() {
            if (!pointer?.moved) return;
            const bounds = list.getBoundingClientRect();
            const top = list.scrollTop;
            if (pointer.y < bounds.top + 22) list.scrollTop -= 8;
            else if (pointer.y > bounds.bottom - 22) list.scrollTop += 8;
            if (list.scrollTop !== top) marker(pointer.y, true);
            frame = requestAnimationFrame(scroll);
        }
        function clear() {
            pointer = undefined;
            cancelAnimationFrame(frame);
            frame = 0;
            delete row.dataset.dragging;
            for (const item of list.querySelectorAll('[data-drop]')) delete item.dataset.drop;
        }
        handle.addEventListener('keydown', event => {
            if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
            event.preventDefault();
            move(moment, draft.moments.indexOf(moment) + (event.key === 'ArrowUp' ? -1 : 1));
        });
        handle.addEventListener('pointerdown', event => {
            if (!event.isPrimary || event.button !== 0) return;
            handle.setPointerCapture(event.pointerId);
            pointer = {id:event.pointerId,start:event.clientY};
        });
        handle.addEventListener('pointermove', event => {
            if (pointer?.id !== event.pointerId) return;
            if (!pointer.moved && Math.abs(event.clientY - pointer.start) < 5) return;
            pointer.moved = true;
            pointer.y = event.clientY;
            row.dataset.dragging = '';
            marker(pointer.y, true);
            if (!frame) frame = requestAnimationFrame(scroll);
        });
        handle.addEventListener('pointerup', event => {
            if (pointer?.id !== event.pointerId) return;
            const bounds = list.getBoundingClientRect();
            const target = pointer.moved && event.clientX >= bounds.left - 32 && event.clientX <= bounds.right + 32
                ? marker(event.clientY, false) : null;
            clear();
            if (target !== null) move(moment,target);
        });
        handle.addEventListener('pointercancel', clear);
        handle.addEventListener('lostpointercapture', clear);
        return handle;
    }
    function showEditor(focusId, focusGrip = false) {
        root.replaceChildren();
        const metadata = add(root, 'section');
        metadata.className = 'trail-panel trail-plan';
        metadata.id = 'trail-plan';
        metadata.hidden = !planningOpen;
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
        // Taggarna är lärarens egen sortering i biblioteket och ligger utanför
        // dokumentet, så de skrivs till formulärets eget fält.
        const tagsInput = document.getElementById('trail-tags');
        if (tagsInput) field(planFields, 'Taggar för din sortering, komma mellan', tagsInput.value, value => {
            tagsInput.value = value;
        });
        const goalLabel = use => (!use || use === 'lesson' ? 'Lektionsmål' : 'Lärmål') + ', ett per rad';
        const goals = lines(planFields, draft, 'learningGoals', goalLabel(draft.settings?.use));
        goals.dataset.prose = 'goals';
        field(planFields, 'Användning', draft.settings?.use ?? '', value => {
            draft.settings = draft.settings ?? {};
            if (value) draft.settings.use = value;
            else delete draft.settings.use;
            goals.closest('label').querySelector('span').textContent = goalLabel(value);
        }, [['', 'Ingen angiven'], ['lesson', 'Lektion'], ['homework', 'Läxa'], ['extra', 'Extrauppgift'],
            ['challenge', 'Utmaning'], ['explore', 'Lär dig mer']]);
        field(planFields, 'Uppläsningsspråk', draft.settings?.language ?? 'sv', value => {
            draft.settings = draft.settings ?? {};
            draft.settings.language = value;
        }, [['sv', 'Svenska'], ['en', 'Engelska'], ['uk', 'Ukrainska']]);
        const sidebar = add(root, 'aside');
        sidebar.className = 'trail-sidebar bg-sand-50/90 border-b md:border-b-0 md:border-r border-sand-200 p-4 flex flex-col gap-3.5 md:rounded-bl-2xl';
        const listHead = add(sidebar, 'div');
        listHead.className = 'flex items-center justify-between';
        add(listHead, 'h2', 'Moment').className = 'text-sm font-bold uppercase tracking-wider text-stone-600';
        add(listHead, 'span', draft.moments.length + ' st').className = 'text-xs font-medium text-stone-500 bg-sand-200/70 px-2 py-0.5 rounded-full';
        const picker = add(sidebar, 'details');
        picker.className = 'trail-add-menu';
        const summary = add(picker, 'summary', '+ Lägg till');
        summary.className = 'w-full inline-flex items-center justify-between gap-2 px-3.5 py-2 rounded-xl text-sm font-semibold text-white bg-pine-600 hover:bg-pine-700 cursor-pointer';
        const arrow = document.createElementNS('http://www.w3.org/2000/svg','svg');
        arrow.setAttribute('class','studio-icon chevron');
        arrow.setAttribute('viewBox','0 0 24 24');
        arrow.setAttribute('aria-hidden','true');
        arrow.innerHTML = '<path d="m6 9 6 6 6-6"/>';
        summary.append(arrow);
        const choices = add(picker, 'div');
        const list = add(sidebar, 'ol');
        list.className = 'trail-order flex md:flex-col gap-2 overflow-x-auto md:overflow-visible pb-1 md:pb-0';
        const moveStatus = add(sidebar, 'p');
        moveStatus.id = 'trail-move-status';
        moveStatus.className = 'trail-sr-only';
        moveStatus.setAttribute('role', 'status');
        const workspace = add(root, 'section');
        workspace.className = 'trail-workspace p-5 sm:p-7 lg:p-8 min-w-0 bg-white md:rounded-br-2xl';
        workspace.setAttribute('aria-label', 'Redigera utkast');
        let current = draft.moments.find(moment => moment.id === activeId) ?? draft.moments[0];
        activeId = current.id;
        try { sessionStorage.setItem(selectionKey, activeId); } catch {}

        function refresh(momentId, blockId) {
            activeId = momentId;
            sync();
            showEditor(blockId ?? momentId);
        }


        const purpose = draft.moments[0].label === 'purpose' ? draft.moments[0] : null;
        const firstMovable = purpose ? 2 : 1;

        function move(moment, target) {
            const source = draft.moments.indexOf(moment);
            if (target < firstMovable || target >= draft.moments.length - 1 || target === source) return;
            const order = draft.moments.slice();
            order.splice(source, 1);
            order.splice(target, 0, moment);
            if (!validSupportOrder(order)) {
                moveStatus.textContent = 'Momentet kan inte flyttas förbi undervisningsstödet som en fråga använder.';
                status.hidden = false;
                status.textContent = moveStatus.textContent;
                return;
            }
            draft.moments = order;
            sync();
            showEditor(moment.id, true);
            document.getElementById('trail-move-status').textContent = moment.title + ' ligger nu på plats ' + (target + 1) + '.';
        }

        function appendBlock(block, target = current) {
            const end = target.blocks.findIndex(entry => entry.type === 'conclusion');
            target.blocks.splice(end === -1 ? target.blocks.length : end, 0, block);
            refresh(target.id, block.id);
        }

        // Samma val som i sidofältet, men riktade: ett nytt moment hamnar på platsen `at`.
        function momentChoices(box, at) {
            if (draft.moments.length >= 20) return;
            const defaults = {prepare:'checklist', read:'text', watch:'video', do:'practical', practice:'question'};
            for (const [type,label] of momentTypes.filter(([kind]) => kind !== 'finish')) {
                action(box, 'Moment: ' + label, () => {
                    const id = newId('moment');
                    const blockType = defaults[type];
                    const block = blockType === 'question' ? newQuestion('fact') : newBlock(blockType);
                    const next = Math.max(firstMovable, Math.min(at, draft.moments.length - 1));
                    draft.moments.splice(next, 0, {id,label:type,title:label,blocks:[block]});
                    refresh(id, block.id);
                });
            }
        }

        // Blocken som kan läggas till i ett bestämt moment.
        function blockChoices(box, target, heading = 'Block') {
            if (target === purpose) {
                const available = ['text','image','video'].filter(type => !target.blocks.some(block => block.type === type));
                if (available.length) add(box, 'strong', 'Innehåll på syftessidan');
                for (const type of available) {
                    action(box, type === 'text' ? 'Text' : names[type], () => appendBlock(newBlock(type), target));
                }
                return;
            }
            if (target.blocks.length >= 20) return;
            add(box, 'strong', heading);
            for (const type of ['text','image','video','practical','checklist']) {
                action(box, names[type], () => appendBlock(newBlock(type), target));
            }
            add(box, 'strong', 'Frågor');
            const available = questionTypes.filter(([type]) =>
                (type !== 'image_choice' || ownedImages.length >= 2) && (type !== 'image_hotspot' || ownedImages.length));
            for (const [type,name] of available) {
                const control = action(box, name, () => appendBlock(newQuestion(type), target));
                control.prepend(window.trailMomentIcons.render({icon:{name:questionIcons[type]}}));
            }
        }

        // Escape stänger menyn och lämnar tillbaka fokus till dess knapp.
        function closeOnEscape(menu) {
            menu.addEventListener('keydown', event => {
                if (event.key !== 'Escape' || !menu.open) return;
                menu.open = false;
                menu.querySelector('summary').focus();
            });
        }

        function renderPicker() {
        choices.replaceChildren();
        if (draft.moments.length < 20) {
            add(choices, 'strong', 'Nytt moment');
            if (!purpose) action(choices, 'Sida: Varför lära sig det här?', () => {
                const id = newId('purpose');
                const block = newBlock('text');
                draft.moments.unshift({id,label:'purpose',title:'Syfte',blocks:[block]});
                refresh(id, block.id);
            });
            momentChoices(choices, draft.moments.indexOf(current) + 1);
        }
        blockChoices(choices, current, 'Block i valt moment');
        picker.hidden = !choices.children.length;
        }
        renderPicker();
        closeOnEscape(picker);

        function markActive(id) {
            activeId = id;
            try { sessionStorage.setItem(selectionKey, id); } catch {}
            for (const button of list.querySelectorAll('[data-moment-id]')) {
                if (button.dataset.momentId === id) button.setAttribute('aria-current', 'true');
                else button.removeAttribute('aria-current');
            }
            for (const section of workspace.querySelectorAll('.trail-module'))
                section.classList.toggle('is-active', section.dataset.moduleId === id);
        }
        draft.moments.forEach((moment, index) => {
            const row = add(list, 'li');
            const tone = () => moment.label === 'purpose' || moment.blocks[0].type === 'introduction' ? 'intro' : moment.label;
            row.className = 'shrink-0 md:shrink rounded-xl border transition-all duration-150';
            row.dataset.kind = tone();
            row.classList.add(momentPalette[tone()][1]);
            const title = () => moment.label === 'purpose' ? 'Varför lära sig det här?'
                : (moment.title || 'Moment ' + (index + 1));
            // Listan hoppar i stället för att byta ut arbetsytan: alla moment står framme.
            const selector = action(row, '', () => {
                current = moment;
                markActive(moment.id);
                renderPicker();
                document.getElementById('moment-' + moment.id)?.scrollIntoView({block: 'start'});
            });
            selector.dataset.momentId = moment.id;
            const number = add(selector, 'span', String(index + 1));
            number.setAttribute('aria-hidden', 'true');
            number.className = 'trail-moment-number';
            const badge = add(selector, 'span');
            badge.append(window.trailMomentIcons.render(moment));
            const label = add(selector, 'span', title());
            const count = add(label, 'small', moment.blocks.length + ' block');
            count.setAttribute('aria-hidden', 'true');
            const grip = fixedMoment(moment) ? null : dropHandle(row, list, moment, move);
            const isPurpose = moment === purpose;
            // Varje moment står framme i samma svep, åtskilda av sidbrytningen eleven möter.
            // Brytningen bär ett plus som lägger in en ny sida just där.
            if (index) {
                const divider = add(workspace, 'div');
                divider.className = 'trail-module-break';
                const breakMenu = add(divider, 'details');
                breakMenu.className = 'trail-add-menu trail-break-add';
                const breakSummary = add(breakMenu, 'summary');
                add(breakSummary, 'span', 'Sidbrytning').className = 'trail-break-word';
                add(breakSummary, 'span', '+').className = 'trail-break-plus';
                breakSummary.setAttribute('aria-label', 'Lägg till en sida före ' + title());
                const breakChoices = add(breakMenu, 'div');
                momentChoices(breakChoices, index);
                if (!breakChoices.children.length) breakMenu.open = false;
                closeOnEscape(breakMenu);
            }
            const module = add(workspace, 'section');
            module.className = 'trail-module';
            module.id = 'moment-' + moment.id;
            module.dataset.moduleId = moment.id;
            module.dataset.kind = isPurpose ? 'intro' : moment.label;
            if (moment === current) {
                module.classList.add('is-active');
                selector.setAttribute('aria-current', 'true');
            }
            // Fältet man skriver i avgör vilket moment Lägg till-menyn gäller.
            module.addEventListener('focusin', () => {
                if (current === moment) return;
                current = moment;
                markActive(moment.id);
                renderPicker();
            });
            const heading = add(module, 'div');
            heading.className = 'trail-module-top';
            const headingLeft = add(heading, 'div');
            headingLeft.className = 'trail-module-kind';
            add(headingLeft, 'span', String(index + 1)).className = 'trail-module-number';
            add(headingLeft, 'span').append(window.trailMomentIcons.render(moment));
            const kindBadge = add(headingLeft, 'span', isPurpose ? 'Varför lära sig det här?'
                : momentTypes.find(([value]) => value === moment.label)?.[1] ?? 'Moment');
            kindBadge.className = 'trail-module-type';
            add(headingLeft, 'span', 'Moment ' + (index + 1) + ' av ' + draft.moments.length)
                .className = 'trail-module-count';
            const panel = add(module, 'div');
            panel.className = 'trail-module-body';
            if (isPurpose) {
                const setup = add(panel, 'div');
                setup.className = 'trail-moment-setup trail-purpose-setup p-5 rounded-2xl bg-sand-50/80 border border-sand-200';
                const purposeTitle = field(setup, 'Rubrik eleven ser', moment.title === 'Syfte' ? '' : moment.title,
                    value => { moment.title = value.replace(/\s+/g, ' ').trim() || 'Syfte'; }, 'textarea');
                purposeTitle.rows = 2;
                purposeTitle.dataset.prose = 'heading';
                purposeTitle.placeholder = 'Svara på frågan: varför lära sig det här?';
                add(setup, 'p', 'Frågan är till dig som bygger stigen. Rubriken eleven läser ska svara på den, '
                    + 'till exempel med en vardagsfråga eller ett konkret problem. Lämnar du fältet tomt står '
                    + 'frågan kvar som rubrik.').className = 'text-sm text-stone-600';
            }
            if (!isPurpose) {
                const setup = add(panel, 'div');
                setup.className = 'trail-moment-setup grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_170px_auto] items-end gap-3 p-5 rounded-2xl bg-sand-50/80 border border-sand-200';
                const momentTitle = edit(setup, moment, 'title', 'Momentets titel');
                momentTitle.dataset.prose = 'heading';
                momentTitle.addEventListener('input', () => {
                    label.firstChild.textContent = title();
                    grip?.setAttribute('aria-label', 'Flytta ' + title());
                });
                const updateIcon = () => {
                    badge.replaceChildren(window.trailMomentIcons.render(moment));
                    iconButton.replaceChildren(window.trailMomentIcons.render(moment));
                };
                field(setup, 'Typ av moment', moment.label, value => {
                    moment.label = value;
                    const previousTone = row.dataset.kind;
                    row.dataset.kind = tone();
                    row.classList.replace(momentPalette[previousTone][1],momentPalette[tone()][1]);
                    module.dataset.kind = value;
                    kindBadge.textContent = momentTypes.find(([key]) => key === value)?.[1] ?? 'Moment';
                    kindBadge.dataset.kind = tone();
                    if (value !== 'do') delete moment.workIcon;
                    updateIcon();
                }, momentTypes);
                const iconButton = action(setup, '', () => window.trailMomentIcons.picker(iconButton, moment, value => {
                    if (value) moment.icon = value;
                    else delete moment.icon;
                    delete moment.workIcon;
                    sync();
                    updateIcon();
                }));
                const iconField = add(setup, 'div');
                add(iconField, 'span', 'Ikon').className = 'block text-xs font-semibold uppercase tracking-wide text-stone-600';
                iconField.append(iconButton);
                iconButton.className = 'studio-btn mt-1.5';
                iconButton.setAttribute('aria-label', 'Byt momentikon');
                iconButton.title = 'Byt momentikon';
                updateIcon();
            }

            const preceding = draft.moments.slice(0,index).flatMap(entry => entry.blocks);
            moment.blocks.forEach((block, blockIndex) => {
                const fields = blockFields(panel, block, preceding.concat(moment.blocks.slice(0, blockIndex)), blockIndex);
                if (['introduction','conclusion'].includes(block.type) || (isPurpose && moment.blocks.length === 1)) return;
                const controls = add(fields.firstElementChild, 'div');
                controls.className = 'trail-block-actions flex items-center gap-1 shrink-0';
                function moveBlock(offset) {
                    const to = blockIndex + offset;
                    const order = moment.blocks.slice();
                    [order[blockIndex],order[to]] = [order[to],order[blockIndex]];
                    if (!validSupportOrder(draft.moments.map(entry => entry === moment ? {...entry,blocks:order} : entry))) {
                        status.hidden = false;
                        status.textContent = 'Blocket kan inte flyttas förbi undervisningsstödet som en fråga använder.';
                        return;
                    }
                    moment.blocks = order;
                    refresh(moment.id,block.id);
                }
                if (!isPurpose && blockIndex && moment.blocks[blockIndex - 1].type !== 'introduction') action(controls,'Flytta block upp',()=>moveBlock(-1));
                if (!isPurpose && blockIndex + 1 < moment.blocks.length && moment.blocks[blockIndex + 1].type !== 'conclusion') action(controls,'Flytta block ned',()=>moveBlock(1));
                removeButton(controls, block.type === 'question' ? 'Ta bort fråga' : 'Ta bort block', 'Ta bort blocket från utkastet?', () => {
                    if (moment.blocks.length === 1) moment.blocks[0] = newBlock('text');
                    else moment.blocks.splice(blockIndex, 1);
                    for (const remaining of draft.moments.flatMap(entry => entry.blocks)) {
                        if (remaining.supportTextBlockId !== block.id) continue;
                        delete remaining.supportTextBlockId;
                        delete remaining.supportMode;
                    }
                    refresh(moment.id);
                });
            });

            // Lägg till sitt eget moment sist i kortet, så blocket hamnar där man tittar.
            const momentMenu = add(panel, 'details');
            momentMenu.className = 'trail-add-menu trail-module-add';
            add(momentMenu, 'summary', '+ Lägg till');
            const momentOptions = add(momentMenu, 'div');
            blockChoices(momentOptions, moment);
            momentMenu.hidden = !momentOptions.children.length;
            closeOnEscape(momentMenu);
            if (isPurpose || !fixedMoment(moment)) {
                const removeLabel = isPurpose ? 'Ta bort syftessidan' : 'Ta bort moment';
                const removeMessage = isPurpose ? 'Ta bort syftessidan och dess innehåll från utkastet?' :
                    'Ta bort momentet och alla dess frågor från utkastet?';
                removeButton(heading, removeLabel, removeMessage, () => {
                    const removedIds = new Set(moment.blocks.map(block => block.id));
                    draft.moments.splice(index, 1);
                    for (const block of draft.moments.flatMap(entry => entry.blocks)) {
                        if (!removedIds.has(block.supportTextBlockId)) continue;
                        delete block.supportTextBlockId;
                        delete block.supportMode;
                    }
                    refresh(draft.moments[Math.max(0, index - 1)].id);
                });
            }
        });
        growAll();
        if (focusId) {
            const field = root.querySelector(`[data-block-id="${CSS.escape(focusId)}"] :is(input,textarea,select)`);
            const grip = root.querySelector('[data-trail-grip="' + CSS.escape(focusId) + '"]');
            const summary = root.querySelector(`[data-moment-id="${CSS.escape(focusId)}"]`);
            (field || (focusGrip ? grip : null) || summary)?.focus();
        }
    }

    function render() {
        root.hidden = true;
        try {
            draft = JSON.parse(json.value);
            if (!Array.isArray(draft?.moments) || !draft.moments.length) return false;
            showEditor();
            root.hidden = false;
            growAll();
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
