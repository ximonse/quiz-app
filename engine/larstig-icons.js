'use strict';
window.trailMomentIcons = (() => {
    const library = JSON.parse(document.getElementById('trail-fields').dataset.icons);
    const defaults = {purpose:'question', prepare:"prepare", read:"read", watch:"watch", do:"do", practice:"train", finish:"finish"};
    const oldIcons = {pencil:"do", tools:"tools", run:"run", binoculars:"binoculars", hands:"hands"};

    function key(moment) {
        if (moment.icon?.name && Object.hasOwn(library, moment.icon.name)) return moment.icon.name;
        if (moment.workIcon && oldIcons[moment.workIcon]) return oldIcons[moment.workIcon];
        if (moment.blocks?.[0]?.type === 'introduction') return 'intro';
        return defaults[moment.label] ?? 'read';
    }

    function render(moment) {
        const holder = document.createElement('span');
        holder.className = 'trail-moment-icon';
        holder.setAttribute('aria-hidden', 'true');
        if (/^data:image\/png;base64,[A-Za-z0-9+/=]+$/.test(moment.icon?.png ?? '')) {
            const img = document.createElement('img');
            img.src = moment.icon.png;
            img.alt = '';
            holder.append(img);
        } else {
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('viewBox', '0 0 24 24');
            svg.innerHTML = library[key(moment)][1];
            holder.append(svg);
        }
        return holder;
    }

    function picker(trigger, moment, change) {
        const dialog = document.createElement('dialog');
        dialog.className = 'trail-icon-dialog';
        dialog.setAttribute('aria-label', 'Välj momentikon');
        const heading = document.createElement('h2');
        heading.textContent = 'Välj momentikon';
        const buttons = document.createElement('div');
        buttons.className = 'trail-icon-tools';
        const iconShelf = document.createElement('div');
        iconShelf.className = 'trail-icon-shelf';
        const upload = document.createElement('section');
        upload.hidden = true;
        const footer = document.createElement('footer');
        const note = document.createElement('p');
        note.setAttribute('role', 'status');
        dialog.append(heading, buttons, iconShelf, upload, note, footer);
        document.body.append(dialog);

        let pending = moment.icon ?? null;
        let photo;
        let zoom = 1;
        let x = 0, y = 0;
        let drag;
        let objectUrl;
        function button(parent, text, callback) {
            const node = document.createElement('button');
            node.type = 'button';
            node.textContent = text;
            node.addEventListener('click', callback);
            parent.append(node);
            return node;
        }
        const shelfTab = button(buttons, 'Ikonbibliotek', () => tab(false));
        const uploadTab = button(buttons, 'Ladda upp egen', () => tab(true));
        function tab(custom) {
            iconShelf.hidden = custom;
            upload.hidden = !custom;
            shelfTab.setAttribute('aria-pressed', String(!custom));
            uploadTab.setAttribute('aria-pressed', String(custom));
            accept.disabled = custom && !photo;
            note.textContent = '';
        }
        function choose(name) {
            pending = {name};
            for (const option of iconShelf.children) option.setAttribute('aria-pressed', String(option.dataset.icon === name));
        }
        for (const [name, [label]] of Object.entries(library)) {
            const option = button(iconShelf, label, () => choose(name));
            option.prepend(render({icon:{name}}));
            option.dataset.icon = name;
            option.setAttribute('aria-pressed', String(!moment.icon?.png && name === key(moment)));
        }
        const file = document.createElement('input');
        file.type = 'file';
        file.accept = 'image/png,image/jpeg,image/webp,image/gif';
        file.setAttribute('aria-label', 'Ladda upp en ikon');
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 192;
        canvas.tabIndex = 0;
        canvas.setAttribute('aria-label', 'Kvadratisk beskärning. Dra bilden eller använd piltangenterna.');
        canvas.hidden = true;
        const zoomLabel = document.createElement('label');
        zoomLabel.textContent = 'Zoom ';
        const slider = document.createElement('input');
        slider.type = 'range';
        slider.min = '1';
        slider.max = '3';
        slider.step = '.05';
        slider.value = '1';
        zoomLabel.append(slider);
        zoomLabel.hidden = true;
        upload.append(file, canvas, zoomLabel);

        function draw(target) {
            const side = target.width;
            const size = Math.min(photo.naturalWidth, photo.naturalHeight) / zoom;
            const extraX = photo.naturalWidth - size;
            const extraY = photo.naturalHeight - size;
            x = Math.max(-extraX / 2, Math.min(extraX / 2, x));
            y = Math.max(-extraY / 2, Math.min(extraY / 2, y));
            const context = target.getContext('2d');
            context.clearRect(0, 0, side, side);
            context.drawImage(photo, extraX / 2 - x, extraY / 2 - y, size, size, 0, 0, side, side);
        }
        file.addEventListener('change', () => {
            const picked = file.files[0];
            if (!picked) return;
            if (!/^image\/(?:png|jpeg|webp|gif)$/.test(picked.type) || picked.size > 8 * 1024 * 1024) {
                note.textContent = 'Välj en PNG-, JPG-, WebP- eller GIF-bild på högst 8 MB.';
                return;
            }
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = URL.createObjectURL(picked);
            const currentUrl = objectUrl;
            const image = new Image();
            image.onload = () => {
                if (currentUrl !== objectUrl || !dialog.open) return;
                photo = image;
                zoom = 1;
                slider.value = '1';
                x = y = 0;
                canvas.hidden = zoomLabel.hidden = false;
                accept.disabled = false;
                draw(canvas);
                note.textContent = 'Dra bilden tills den passar i kvadraten.';
            };
            image.onerror = () => { if (currentUrl === objectUrl) note.textContent = 'Bilden kunde inte öppnas.'; };
            image.src = currentUrl;
        });
        function pan(dx, dy) {
            const factor = Math.min(photo.naturalWidth, photo.naturalHeight) / zoom / canvas.getBoundingClientRect().width;
            x += dx * factor;
            y += dy * factor;
            draw(canvas);
        }
        canvas.addEventListener('pointerdown', event => {
            if (!photo || !event.isPrimary || event.button !== 0) return;
            canvas.setPointerCapture(event.pointerId);
            drag = [event.pointerId, event.clientX, event.clientY];
        });
        canvas.addEventListener('pointermove', event => {
            if (drag?.[0] !== event.pointerId) return;
            pan(event.clientX - drag[1], event.clientY - drag[2]);
            drag = [event.pointerId, event.clientX, event.clientY];
        });
        canvas.addEventListener('lostpointercapture', () => { drag = undefined; });
        canvas.addEventListener('keydown', event => {
            const direction = {ArrowUp:[0,-8], ArrowDown:[0,8], ArrowLeft:[-8,0], ArrowRight:[8,0]}[event.key];
            if (!photo || !direction) return;
            event.preventDefault();
            pan(...direction);
        });
        slider.addEventListener('input', () => { zoom = Number(slider.value); draw(canvas); });

        button(footer, 'Använd standardikon', () => finish(null));
        const accept = button(footer, 'Använd ikon', () => {
            if (upload.hidden) finish(pending);
            else if (photo) {
                const output = document.createElement('canvas');
                output.width = output.height = 32;
                draw(output);
                finish({png:output.toDataURL('image/png')});
            }
        });
        accept.className = 'trail-primary';
        button(footer, 'Avbryt', () => dialog.close());
        dialog.addEventListener('close', () => {
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            dialog.remove();
            if (trigger.isConnected) trigger.focus();
        }, {once:true});
        function finish(value) {
            dialog.close();
            change(value);
        }
        tab(false);
        dialog.showModal();
    }
    return {render, picker};
})();
