// Picking several rows in the library and acting on them once. Synthetic
// fixture only: no local accounts, quizzes or trail database are touched.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {startFixture, shot, launch} = require('./fixture');

const dbDir = fs.mkdtempSync(path.join(os.tmpdir(), 'trail-bulk-'));
const php = (args, options = {}) => execFileSync('php', args, {encoding: 'utf8', ...options}).trim();
const phpOptions = php(['-r', 'echo in_array("sqlite",PDO::getAvailableDrivers(),true) ? "yes" : "no";']) === 'yes' ? [] :
    ['-d', 'extension_dir=' + path.join(path.dirname(php(['-r', 'echo PHP_BINARY;'])), 'ext'), '-d', 'extension=pdo_sqlite'];
const fixture = startFixture({phpOptions, env: {LARSTIG_DATA_DIR: dbDir}});
// En klass med en elev, så publiceringens fråga om mottagare har något att visa.
fs.writeFileSync(path.join(fixture.dir, 'data/classroom.json'), JSON.stringify({
    classes: {bulkclass: {id: 'bulkclass', name: 'Bulkklassen', teacher_id: 't1'}},
    students: {bulkpupil: {id: 'bulkpupil', name: 'Bulkeleven', teacher_id: 't1', class_id: 'bulkclass', active: true, version: 1}},
    groups: {}, assignments: {},
}));

async function submit(page, name, scope = page) {
    await Promise.all([page.waitForNavigation(), scope.getByRole('button', {name, exact: true}).click()]);
}

const trailDraft = {
    schemaVersion: 1, title: 'Bulk lärstig', audience: 'Årskurs 6', learningGoals: ['Följ en stig.'],
    moments: [
        {id: 'intro', label: 'prepare', title: 'Börja', blocks: [{id: 'opening', type: 'introduction', body: 'Vi börjar.'}]},
        {id: 'finish', label: 'finish', title: 'Avsluta', blocks: [{id: 'closing', type: 'conclusion', summary: 'Klart.', nextAction: 'Berätta för en kamrat.'}]},
    ],
};

(async () => {
    const quizFile = path.join(fixture.dir, 'data', 'quizzes.json');
    const quizzes = JSON.parse(fs.readFileSync(quizFile, 'utf8'));
    const readQuizzes = () => JSON.parse(fs.readFileSync(quizFile, 'utf8'));
    // Three drafts to pick from, one of them with a tag already in place.
    for (const [id, title, tags] of [['bulk_a', 'Bulk ett', 'NO'], ['bulk_b', 'Bulk två', ''], ['bulk_c', 'Bulk tre', '']]) {
        quizzes[id] = {...quizzes.q_fact, id, title, tags, publication: 'draft', published_at: undefined};
        delete quizzes[id].published_at;
    }
    fs.writeFileSync(quizFile, JSON.stringify(quizzes));
    await fixture.ready();
    const browser = await launch();
    try {
        const page = await browser.newPage({viewport: {width: 1024, height: 768}});
        page.setDefaultTimeout(7500);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('dialog', dialog => dialog.accept());
        await page.goto(fixture.base + '/index.php');
        await page.fill('input[name=username]', 'fixture');
        await page.fill('input[name=password]', 'pw');
        await submit(page, 'Logga in som lärare');

        const bar = page.locator('#library-bulk');
        const shareDialog = page.locator('#share-dialog');
        const count = page.locator('#library-bulk-count');
        assert.ok(await bar.isHidden(), 'The action bar showed up before anything was picked.');

        await page.locator('[data-content="quiz:bulk_a"] input[name="picked[]"]').check();
        await page.locator('[data-content="quiz:bulk_b"] input[name="picked[]"]').check();
        await bar.waitFor();
        assert.equal((await count.textContent()).trim(), '2 markerade');

        // Knapparna speglar markeringen: inget arkiverat ännu, alltså inget att återställa.
        assert.ok(await page.locator('[data-bulk-archive]').isEnabled(), 'Archive was not offered.');
        assert.ok(await page.locator('[data-bulk-restore]').isDisabled(), 'Restore was offered without anything archived.');
        assert.ok(await page.locator('[data-bulk-tag]').isEnabled(), 'Tagging was not offered for quizzes.');

        // A filter that hides a picked row keeps the pick and says so.
        await page.fill('#search-input', 'Bulk ett');
        await page.waitForFunction(() => !document.getElementById('library-bulk-note').hidden);
        assert.equal((await count.textContent()).trim(), '2 markerade');
        assert.match(await page.locator('#library-bulk-note').textContent(), /1 av dem döljs/);
        await page.screenshot({path: shot('library-bulk-selection.png'), fullPage: true});

        await page.fill('#search-input', '');
        await page.locator('#library-bulk-tag-toggle').click();
        await page.fill('#library-tag-add', 'ht26');
        await page.fill('#library-tag-remove', 'NO');
        await submit(page, 'Spara taggarna');
        const tagged = readQuizzes();
        assert.equal(tagged.bulk_a.tags, 'ht26', 'Bulk tagging did not replace the picked quiz tags.');
        assert.equal(tagged.bulk_b.tags, 'ht26', 'Bulk tagging skipped the second picked quiz.');
        assert.equal(tagged.bulk_c.tags, '', 'Bulk tagging reached a row that was not picked.');
        const receipt = page.locator('.bg-green-100');
        assert.match(await receipt.textContent(), /2 markerade fick nya taggar/);
        assert.match(await receipt.textContent(), /ligger som utkast/);

        // Enter in a tag field saves the tags; it must not reach Publicera,
        // which is the form's first submit button.
        await page.locator('[data-content="quiz:bulk_c"] input[name="picked[]"]').check();
        await page.locator('#library-bulk-tag-toggle').click();
        await page.fill('#library-tag-add', 'enter-test');
        await Promise.all([page.waitForNavigation(), page.locator('#library-tag-add').press('Enter')]);
        const afterEnter = readQuizzes();
        assert.equal(afterEnter.bulk_c.tags, 'enter-test', 'Enter in the tag field did not save the tags.');
        assert.equal(afterEnter.bulk_c.publication, 'draft', 'Enter in the tag field published the quiz.');

        // Marks are not carried over a reload, so nothing is acted on twice.
        assert.ok(await bar.isHidden(), 'The action bar stayed open after the action.');

        // Publishing several drafts at once, then deleting one of them.
        for (const id of ['bulk_a', 'bulk_c']) await page.locator(`[data-content="quiz:${id}"] input[name="picked[]"]`).check();
        await submit(page, 'Publicera');
        // Publicerat innehåll ska delas ut, så rutan frågar en gång vilka som
        // ska ha de nypublicerade raderna.
        await shareDialog.waitFor({state: 'visible'});
        assert.equal(await page.locator('#share-title').textContent(), '2 quiz',
            'Bulk publish did not ask who gets the published rows.');
        await page.locator('#share-dialog [data-close-dialog]').first().click();
        await shareDialog.waitFor({state: 'hidden'});
        const published = readQuizzes();
        assert.equal(published.bulk_a.publication, 'published', 'Bulk publish left the quiz unpublished.');
        assert.equal(published.bulk_c.publication, 'published', 'Bulk publish skipped a picked draft.');
        assert.equal(published.bulk_b.publication, 'draft', 'Bulk publish reached a row that was not picked.');

        // Arkivering lägger undan raden: den försvinner ur listan men eleverna
        // når den kvar, och statusfiltret plockar fram den igen.
        await page.locator('[data-content="quiz:bulk_a"] input[name="picked[]"]').check();
        await submit(page, 'Arkivera');
        assert.equal(readQuizzes().bulk_a.archived, true, 'Bulk archive did not shelve the quiz.');
        assert.equal(readQuizzes().bulk_a.publication, 'published', 'Archiving cut the pupils off.');
        assert.ok(await page.locator('[data-content="quiz:bulk_a"]').isHidden(), 'An archived quiz stayed in the default list.');
        await page.selectOption('#status-select', 'archived');
        await page.locator('[data-content="quiz:bulk_a"] input[name="picked[]"]').check();
        assert.ok(await page.locator('[data-bulk-tag]').isDisabled(), 'Tagging was offered for an archived quiz.');
        await submit(page, 'Återställ');
        assert.ok(!readQuizzes().bulk_a.archived, 'Restore left the quiz archived.');
        await page.selectOption('#status-select', '');

        // Topprutan gäller det listan visar: med en sökning igång markerar den träffarna, inget annat.
        await page.fill('#search-input', 'Bulk');
        await page.waitForFunction(() => document.querySelectorAll('#quiz-list .library-record:not([hidden])').length === 3);
        assert.match(await page.locator('#library-pick-all').getAttribute('title'), /alla 3 rader som visas/);
        await page.locator('#library-pick-all').check();
        assert.equal(await page.locator('#quiz-list input[name="picked[]"]:checked').count(), 3, 'Select all reached past the search results.');
        await page.locator('#library-bulk-clear').click();
        await page.fill('#search-input', '');
        await page.waitForFunction(() => !document.querySelector('#quiz-list .library-record[hidden]'));

        await page.locator('#library-pick-all').check();
        const everything = await page.locator('#quiz-list input[name="picked[]"]:checked').count();
        assert.equal(everything, await page.locator('#quiz-list input[name="picked[]"]').count(), 'Select all missed rows.');
        await page.locator('#library-bulk-clear').click();
        assert.ok(await bar.isHidden(), 'Clearing the selection left the bar open.');

        await page.locator('[data-content="quiz:bulk_b"] input[name="picked[]"]').check();
        await page.locator('[data-content="quiz:bulk_c"] input[name="picked[]"]').check();
        await submit(page, 'Radera');
        const left = readQuizzes();
        assert.ok(!left.bulk_b && !left.bulk_c, 'Bulk delete did not remove the picked quizzes.');
        assert.ok(left.bulk_a, 'Bulk delete removed a row that was not picked.');
        assert.match(await page.locator('.bg-green-100').textContent(), /2 raderade/);

        // Lärstigens taggar är lärarens egen sortering på hyllan: de sparas i
        // editorn, syns direkt i biblioteket och går att ändra i en bulkåtgärd.
        await page.goto(fixture.base + '/admin/larstig.php?new=1');
        const raw = page.locator('#trail-json');
        if (!await raw.evaluate(details => details.open)) await raw.locator('summary').click();
        await page.getByLabel('Lärstig som JSON').fill(JSON.stringify(trailDraft));
        await submit(page, 'Spara utkast');
        const trailId = new URL(page.url()).searchParams.get('id');
        await page.getByRole('button', {name: 'Inställningar'}).click();
        const tagField = page.getByLabel('Taggar för din sortering, komma mellan');
        await tagField.fill('Vatten, ht26');
        await submit(page, 'Spara utkast');
        await page.getByRole('button', {name: 'Inställningar'}).click();
        assert.equal(await tagField.inputValue(), 'Vatten, ht26', 'The trail editor lost the saved tags.');

        await page.goto(fixture.base + '/admin/dashboard.php');
        const trailRow = page.locator(`[data-content="trail:${trailId}"]`);
        assert.equal(await trailRow.getAttribute('data-tags'), 'vatten,ht26', 'The trail row carries no tags.');
        assert.deepEqual(await trailRow.locator('.workflow-item-tag').allTextContents(), ['#Vatten', '#ht26'],
            'The trail row shows no tag chips.');
        // Filtret räknar lärstigens taggar tillsammans med quizens.
        await page.selectOption('#tag-select', 'vatten');
        await page.waitForFunction(() => document.querySelectorAll('#quiz-list .library-record:not([hidden])').length === 1);
        assert.ok(await trailRow.isVisible(), 'The tag filter hid the trail that carries the tag.');
        await page.selectOption('#tag-select', '');

        // Genomgången som elev spärrar inte publiceringen (D30). Den vanliga
        // vägen från Innehåll: radens Publicera, sedan knappen i redigeraren.
        assert.equal(await trailRow.getAttribute('data-reviewed'), '0', 'A trail without a preview looked reviewed.');
        await page.goto(fixture.base + '/admin/larstig.php?id=' + trailId + '&library=1&share=1');
        await page.getByText('Du har inte gått igenom den här versionen som elev. Du kan publicera ändå.').waitFor();
        await submit(page, 'Publicera och välj mottagare');
        // Läraren blir kvar på stigen, i stället för att kastas tillbaka till
        // innehållslistan. Utan klasser finns ingen mottagare att välja här.
        assert.match(await page.locator('.trail-receipt').textContent(),
            /utan att ha gått igenom den här versionen som elev/);
        await page.goto(fixture.base + '/admin/dashboard.php');
        assert.equal(await page.locator(`[data-content="trail:${trailId}"]`).getAttribute('data-state'), 'published',
            'An unreviewed trail was refused in the editor.');

        // Avpublicering direkt från raden i Innehåll, utan omvägen via Klasser.
        await trailRow.locator('[data-more] summary').click();
        await submit(page, 'Avpublicera', trailRow);
        assert.match(await page.locator('.bg-green-100').textContent(), /Lärstigen är avpublicerad/);
        assert.equal(await page.locator(`[data-content="trail:${trailId}"]`).getAttribute('data-state'), 'draft',
            'Unpublishing from the library row left the trail published.');

        // En andra lärstig, publicerad oprövad i en bulkåtgärd i stället.
        await page.goto(fixture.base + '/admin/larstig.php?new=1');
        if (!await raw.evaluate(details => details.open)) await raw.locator('summary').click();
        await page.getByLabel('Lärstig som JSON').fill(JSON.stringify({...trailDraft, title: 'Bulk lärstig två'}));
        await submit(page, 'Spara utkast');
        const secondId = new URL(page.url()).searchParams.get('id');
        await page.goto(fixture.base + '/admin/dashboard.php');
        await page.locator(`[data-content="trail:${secondId}"] input[name="picked[]"]`).check();
        await submit(page, 'Publicera');
        await shareDialog.waitFor({state: 'visible'});
        assert.equal(await page.locator('#share-title').textContent(), 'Bulk lärstig två',
            'Bulk publish of a single trail did not ask who gets it.');
        await page.locator('#share-dialog [data-close-dialog]').first().click();
        await shareDialog.waitFor({state: 'hidden'});
        assert.match(await page.locator('.bg-green-100').textContent(),
            /1 publicerades utan att du gått igenom versionen som elev/);
        assert.equal(await page.locator(`[data-content="trail:${secondId}"]`).getAttribute('data-state'), 'published',
            'An unreviewed trail was refused in bulk.');

        // Dela ut flera redan publicerade rader, utan att publicera om dem.
        const classroom = () => JSON.parse(fs.readFileSync(path.join(fixture.dir, 'data/classroom.json'), 'utf8'));
        const live = trail => Object.values(classroom().assignments)
            .filter(a => a.kind === 'trail' && a.content_id === trail && a.target_id === 'bulkclass' && !a.ended);
        const shareBox = page.locator('#share-dialog input[name="targets[]"][value="classes:bulkclass"]');
        const shareButton = page.locator('[data-bulk-share]');
        await page.locator(`[data-content="trail:${trailId}"] input[name="picked[]"]`).check();
        assert.ok(await shareButton.isDisabled(), 'An unpublished row could be handed out.');
        await submit(page, 'Publicera');
        await shareDialog.waitFor({state: 'visible'});
        await page.locator('#share-dialog [data-close-dialog]').first().click();
        await shareDialog.waitFor({state: 'hidden'});
        // Klassen har bara den ena stigen, så den ska inte vara förkryssad och
        // inte heller märkas som avslutad.
        await page.locator(`[data-content="trail:${secondId}"] [data-share]`).click();
        await shareDialog.waitFor({state: 'visible'});
        await shareBox.check();
        await submit(page, 'Dela', shareDialog);
        assert.equal(live(secondId).length, 1, 'The single share did not reach the class.');
        for (const id of [trailId, secondId]) await page.locator(`[data-content="trail:${id}"] input[name="picked[]"]`).check();
        await page.locator(`[data-content="quiz:q_fact"] input[name="picked[]"]`).check();
        assert.ok(await shareButton.isDisabled(), 'Quizzes and trails were offered the same recipients.');
        await page.locator(`[data-content="quiz:q_fact"] input[name="picked[]"]`).uncheck();
        await shareButton.click();
        await shareDialog.waitFor({state: 'visible'});
        assert.equal(await page.locator('#share-title').textContent(), '2 lärstigar',
            'Handing out several rows did not ask once for all of them.');
        assert.equal(await shareBox.isChecked(), false, 'A class with only one of the rows was pre-ticked.');
        assert.equal(await page.locator('#share-dialog [data-target-type="classes"] .library-already').textContent(), '',
            'A class that still has one of the rows was called ended.');
        await shareBox.check();
        await submit(page, 'Dela', shareDialog);
        assert.equal(live(trailId).length, 1, 'Handing out several rows missed one of them.');
        assert.equal(live(secondId).length, 1, 'Handing out several rows duplicated an assignment that was already running.');
        // Samma ruta tar tillbaka: nu har klassen bägge, så den är förkryssad.
        for (const id of [trailId, secondId]) await page.locator(`[data-content="trail:${id}"] input[name="picked[]"]`).check();
        await shareButton.click();
        await shareDialog.waitFor({state: 'visible'});
        assert.equal(await shareBox.isChecked(), true, 'A class with every picked row was not pre-ticked.');
        await shareBox.uncheck();
        await submit(page, 'Avsluta', shareDialog);
        assert.deepEqual([live(trailId).length, live(secondId).length], [0, 0],
            'Unticking the class did not end the assignment for every picked row.');

        await trailRow.locator('input[name="picked[]"]').check();
        assert.ok(await page.locator('[data-bulk-tag]').isEnabled(), 'Tagging was not offered for a trail.');
        await page.locator('#library-bulk-tag-toggle').click();
        await page.fill('#library-tag-add', 'prov');
        await page.fill('#library-tag-remove', 'ht26');
        await submit(page, 'Spara taggarna');
        const trailReceipt = await page.locator('.bg-green-100').textContent();
        assert.match(trailReceipt, /1 markerade fick nya taggar/);
        assert.ok(!trailReceipt.includes('ligger som utkast'), 'A trail-only batch was reported as a staged quiz edit.');
        assert.equal(await trailRow.getAttribute('data-tags'), 'vatten,prov', 'Bulk tagging did not reach the trail.');

        assert.deepEqual(errors, [], 'Page errors: ' + errors.join(' | '));
        console.log('PASS: library bulk selection, tagging, publishing and deleting');
    } finally {
        await browser.close();
        fixture.stop();
        fs.rmSync(dbDir, {recursive: true, force: true});
    }
})();
