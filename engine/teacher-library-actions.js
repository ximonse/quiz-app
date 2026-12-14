// Statistics and QR dialogs for the teacher's content library.
// The share dialog lives in teacher-share-dialog.js, which both this page and
// the trail editor load.
(() => {
    function open(dialog, button) {
        if (button) dialog.addEventListener('close', () => button.focus(), {once:true});
        dialog.showModal();
    }
    for (const dialog of document.querySelectorAll('.library-dialog:not(#share-dialog)')) {
        dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
        dialog.querySelectorAll('[data-close-dialog]').forEach(button => button.addEventListener('click', () => dialog.close()));
    }

    const stats = document.getElementById('trail-stats-dialog');
    for (const button of document.querySelectorAll('[data-trail-stats]')) button.addEventListener('click', () => {
        const row = button.closest('[data-content]');
        document.getElementById('trail-stats-title').textContent = 'Statistik – ' + row.dataset.title;
        const body = document.getElementById('trail-stats-recipients');
        const links = [...row.querySelectorAll('.library-recipients a')];
        body.replaceChildren(...links.map(link => link.cloneNode(true)));
        if (!links.length) body.textContent = 'Ingen utdelning att följa upp ännu.';
        open(stats, button);
    });

    const qr = document.getElementById('qr-modal');
    const image = document.getElementById('qr-modal-image');
    const link = document.getElementById('qr-modal-url');
    const note = document.getElementById('qr-feedback');
    let pngBlob;
    function openQr(path, title, button) {
        const url = new URL(path, location.href).href;
        const offscreen = document.createElement('div');
        // Render into a real PNG with a white quiet zone for scanning and saving.
        new QRCode(offscreen,{text:url,width:336,height:336});
        const data = offscreen.querySelector('canvas');
        if (!data) return;
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 384;
        const context = canvas.getContext('2d');
        context.fillStyle = '#fff';
        context.fillRect(0,0,384,384);
        context.drawImage(data,24,24);
        image.src = canvas.toDataURL('image/png');
        pngBlob = new Promise(resolve => canvas.toBlob(resolve,'image/png'));
        link.href = url;
        link.textContent = url;
        document.getElementById('qr-caption').textContent = path.includes('../student/') ? 'QR-kod med elevinloggning' : 'QR-kod';
        qr.querySelector('.library-qr-options').open = false;
        note.textContent = '';
        document.getElementById('qr-modal-title').textContent = title;
        const download = document.getElementById('qr-modal-download');
        download.href = image.src;
        download.download = (title || 'QR-kod').replace(/[\\/:*?"<>|]/g,'-') + '.png';
        open(qr, button);
    }
    for (const button of document.querySelectorAll('[data-qr]')) button.addEventListener('click', () => {
        const row = button.closest('[data-content]');
        const menu = button.closest('details');
        if (menu) menu.open = false;
        openQr(button.dataset.qr,row.dataset.title,menu?.querySelector('summary') ?? button);
    });
    let pressedAt = 0;
    let pointerType;
    const copyImage = document.getElementById('qr-copy-image');
    copyImage.addEventListener('pointerdown', event => {
        pressedAt = performance.now();
        pointerType = event.pointerType;
    });
    copyImage.addEventListener('contextmenu', () => { pressedAt = 0; });
    copyImage.addEventListener('click', async event => {
        // Leave the native image menu available on long press and right-click.
        if (event.detail && pointerType === 'touch' && performance.now() - pressedAt > 450) return;
        try {
            await navigator.clipboard.write([new ClipboardItem({'image/png':pngBlob})]);
            note.textContent = 'QR-koden är kopierad.';
        } catch { note.textContent = 'Använd Spara bild för att hämta QR-koden.'; }
    });
    document.getElementById('qr-copy-link').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(link.href);
            note.textContent = 'Länken är kopierad.';
        } catch { link.focus(); }
    });
    document.getElementById('qr-print').addEventListener('click', () => {
        qr.querySelector('.library-qr-options').open = false;
        document.body.classList.add('print-quiz-qr');
        window.addEventListener('afterprint', () => document.body.classList.remove('print-quiz-qr'),{once:true});
        window.print();
    });
})();
