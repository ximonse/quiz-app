const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {execFile, execFileSync} = require('node:child_process');
const {promisify} = require('node:util');
const {startFixture, shot, launch} = require('./fixture');

const dbDir = fs.mkdtempSync(path.join(os.tmpdir(), 'trail-data-'));
const php = (args, options = {}) => execFileSync('php', args, {encoding: 'utf8', ...options}).trim();
const phpOptions = php(['-r', 'echo in_array("sqlite", PDO::getAvailableDrivers(), true) ? "yes" : "no";']) === 'yes'
    ? [] : ['-d', 'extension_dir=' + path.join(path.dirname(php(['-r', 'echo PHP_BINARY;'])), 'ext'), '-d', 'extension=pdo_sqlite'];
assert.equal(php([...phpOptions, '-r', 'echo in_array("sqlite", PDO::getAvailableDrivers(), true) ? "yes" : "no";']), 'yes');
const fixture = startFixture({phpOptions, env: {LARSTIG_DATA_DIR: dbDir, SUPER_ADMIN_PASSWORD: 'synthetic-admin-password'}});
const sample = {
    schemaVersion: 1, title: 'En enkel hävarm', audience: 'Årskurs 6', learningGoals: ['Förklara vad kraftarmen gör.'],
    settings: {requireCorrect: true, repeatWrongAtEnd: false},
    moments: [
        {id: 'intro', label: 'prepare', title: 'Förbered dig', blocks: [{id: 'hello', type: 'introduction', body: 'Börja med att **läsa**.\n*Jämför* <span>två exempel</span>.'}]},
        {id: 'read', label: 'do', workIcon: 'binoculars', title: 'Längre kraftarm', blocks: [
            {id: 'text', type: 'text', body: 'Samma last kan lyftas med mindre kraft när kraftarmen är längre.'},
            {id: 'question', type: 'question', supportTextBlockId: 'text', source: {kind: 'inline', quizType: 'fact',
                item: {concept: 'Vilken kraftarm kräver mindre kraft?', description: 'Den längre', wrong_options: ['Den kortare']}}}
        ]},
        {id: 'finish', label: 'finish', title: 'Avsluta', blocks: [{id: 'done', type: 'conclusion', summary: 'Du har jämfört två kraftarmar.', nextAction: 'Visa din ritning.'}]}
    ]
};
let browser;
function rows() {
    return JSON.parse(php([...phpOptions, '-r', `$db=new PDO("sqlite:".$argv[1]); echo json_encode([
        "sessions"=>$db->query("SELECT student,version,revision,state FROM trail_sessions ORDER BY student")->fetchAll(PDO::FETCH_ASSOC),
        "attempts"=>$db->query("SELECT student,number,correct FROM trail_attempts ORDER BY student,number")->fetchAll(PDO::FETCH_ASSOC)
    ]);`, path.join(dbDir,'larstig.sqlite3')]));
}
async function saveInPlace(page, control, action = () => control.click()) {
    const request = page.locator('#trail-form input[name=request]');
    const before = await request.inputValue();
    await action();
    await page.waitForFunction(old => document.querySelector('#trail-form input[name=request]')?.value !== old, before);
}
async function advance(page, name = 'Nästa') {
    const button = page.getByRole('button', {name, exact: true});
    if (new URL(page.url()).pathname.endsWith('/play/larstig.php') &&
        await page.locator('#trail-question').count() &&
        !['Nästa', 'Fortsätt med frågan olöst', 'Tillbaka'].includes(name)) {
        // Tre eller fler alternativ: klicket markerar bara, Svara skickar.
        const submit = page.locator('#trail-answer:not([hidden])');
        if (!['Kontrollera svaret', 'Svara'].includes(name) && await submit.count()) {
            await button.click();
            await saveInPlace(page, submit, () => submit.click());
            return;
        }
        await saveInPlace(page, button);
        return;
    }
    await Promise.all([page.waitForNavigation(), button.click()]);
}
async function login(page, code, id = null) {
    await page.goto(fixture.base + (id ? '/play/larstig.php?id=' + id : '/student/'));
    await page.getByLabel('Dina tre ord').fill(code);
    await page.getByLabel('PIN, fyra siffror').fill('4321');
    await Promise.all([page.waitForNavigation(), page.getByRole('button', {name: 'Logga in som elev', exact: true}).click()]);
}
async function saveDraft(page, document) {
    const raw = page.locator('#trail-json');
    if (!await raw.count()) await page.getByRole('link',{name:'Nytt utkast'}).click();
    if (!await raw.evaluate(details => details.open)) await raw.locator('summary').click();
    await page.getByLabel('Lärstig som JSON').fill(JSON.stringify(document));
    await advance(page, 'Spara utkast');
}
async function preview(page) {
    // 6.5: the editor shows the same review warnings; the sample trail has no learning contract.
    const warnings = page.locator('details.trail-warnings');
    assert.equal(await warnings.count(),1);
    await warnings.locator('summary').click();
    await warnings.getByText('Lärandekontraktet saknas i draftNotes.',{exact:false}).waitFor();
    await page.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    await page.getByRole('heading',{name:'Lektionsmål',level:2}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Hem',exact:true}).count(),0);
    await page.getByRole('heading',{name:'Tänk på',level:3}).waitFor();
    assert.equal(await page.locator('.ls-goals').textContent(),sample.learningGoals[0]);
    const opening = page.locator('.ls-opening-note p');
    assert.equal(await opening.locator('strong').textContent(),'läsa');
    assert.equal(await opening.locator('em').textContent(),'Jämför');
    assert.ok((await opening.textContent()).includes('.\n'));
    assert.equal(await opening.evaluate(el => getComputedStyle(el).whiteSpace),'pre-line');
    assert.equal(await opening.locator('span').count(),0);
    assert.ok((await opening.textContent()).includes('<span>två exempel</span>'));
    const viewport = page.viewportSize();
    await page.setViewportSize({width:1024,height:768});
    await page.screenshot({path:shot('larstig-oppning-ipad.png')});
    await page.setViewportSize(viewport);
    await advance(page);
    await advance(page, 'Den längre');
    await advance(page);
    await advance(page, 'Slutför');
    await page.getByText('Granskningen är registrerad.', {exact: false}).waitFor();
    await page.getByRole('link',{name:'Till utkastet',exact:true}).click();
}
(async () => {
    const pinHash = php(['-r', 'echo password_hash("4321",PASSWORD_DEFAULT);']);
    const students = {};
    for (const [id, code, teacher] of [['one','Blå Ek Vind','t1'],['two','Röd Ek Vind','t1'],['legacy','Grön Ek Vind','t1'],['other','Gul Ek Vind','t2']]) {
        const classId = {one:'class',two:'parallel',legacy:'parallel',other:'foreign'}[id];
        students[id] = {id, name: id, code, teacher_id: teacher, class_id: classId, active: true, pin_hash: pinHash,version:1};
    }
    const classes = {
        class:{id:'class',name:'Testklass',teacher_id:'t1'},
        empty:{id:'empty',name:'Testklass',teacher_id:'t1'},
        parallel:{id:'parallel',name:'Parallellklass',teacher_id:'t1'},
        foreign:{id:'foreign',name:'Annan lärares klass',teacher_id:'t2'},
    };
    const classroomFile = path.join(fixture.dir,'data/classroom.json');
    const groups = {practice:{id:'practice',name:'Mattestöd',teacher_id:'t1',students:['one']}};
    const assignedQuiz = {teacher_id:'t1',kind:'quiz',content_id:'q_sort',title:'Rikena',created:'2026-12-01T10:00:00Z'};
    const assignmentsForLibrary = {
        quizClass:{...assignedQuiz,id:'quizClass',target_type:'classes',target_id:'class'},
        quizGroup:{...assignedQuiz,id:'quizGroup',target_type:'groups',target_id:'practice'},
    };
    fs.writeFileSync(classroomFile, JSON.stringify({students,classes,groups,assignments:assignmentsForLibrary}));
    const quizFile = path.join(fixture.dir,'data/quizzes.json');
    const quizzes = JSON.parse(fs.readFileSync(quizFile,'utf8'));
    quizzes.q_sort.tags = 'Ritning; Fysik\nEnkla maskiner, ritning';
    quizzes.q_sort.subject = 'Naturvetenskap';
    quizzes.q_fact.tags = 'Ritningsprov, ' + 'Sammanslagentagg'.repeat(12);
    fs.writeFileSync(quizFile,JSON.stringify(quizzes));
    await fixture.ready();
    browser = await launch();
    async function loginTeacher(page, username, password) {
        await page.goto(fixture.base + '/index.php');
        await page.fill('input[name=username]', username);
        await page.fill('input[name=password]', password);
        await advance(page, 'Logga in som lärare');
    }
    const superAdmin = await browser.newPage();
    await loginTeacher(superAdmin, 'superadmin', 'synthetic-admin-password');
    const createTeacher = superAdmin.locator('form').filter({has:superAdmin.locator('input[value=create_teacher]')});
    await createTeacher.locator('[name=username]').fill('new-colleague');
    await createTeacher.locator('[name=name]').fill('Ny kollega');
    await createTeacher.locator('[name=password]').fill('colleague-password');
    await advance(superAdmin, 'Skapa');

    const colleague = await browser.newPage();
    await loginTeacher(colleague, 'new-colleague', 'colleague-password');
    assert.equal(new URL(colleague.url()).pathname,'/admin/dashboard.php');
    await colleague.locator('.teacher-tools-menu summary').click();
    assert.equal(await colleague.getByRole('link',{name:'AI-anslutning'}).count(),0);
    const aiUrl = fixture.base + '/admin/ai.php';
    assert.equal((await colleague.request.get(aiUrl)).status(),403);
    const colleagueCsrf = await colleague.locator('input[name=csrf_token]').first().inputValue();
    assert.equal((await colleague.request.post(aiUrl,{
        form:{action:'create',label:'Blocked',csrf_token:colleagueCsrf}
    })).status(),403);
    assert.equal(await colleague.getByRole('link',{name:'Lärstig',exact:true}).isVisible(),true);
    await colleague.context().close();

    const ownerRow = superAdmin.getByRole('row').filter({hasText:'fixture'});
    await ownerRow.getByRole('button',{name:'Tillåt AI-inställningar'}).click();
    await ownerRow.getByRole('button',{name:'Dölj AI-inställningar'}).waitFor();
    await superAdmin.context().close();

    const teacher = await browser.newPage();
    await teacher.goto(fixture.base + '/index.php');
    await teacher.fill('input[name=username]', 'fixture');
    await teacher.fill('input[name=password]', 'pw');
    await advance(teacher, 'Logga in som lärare');
    await teacher.locator('.teacher-tools-menu summary').click();
    assert.equal(await teacher.getByRole('link',{name:'AI-anslutning'}).isVisible(),true);
    await teacher.locator('.teacher-tools-menu summary').click();
    assert.equal(await teacher.locator('#search-input').evaluate(el => getComputedStyle(el,'::placeholder').color),'rgb(68, 64, 60)');
    const libraryTags = teacher.getByRole('combobox',{name:'Tagg',exact:true});
    const librarySearch = teacher.getByRole('searchbox',{name:'Sök innehåll'});
    const sortQuizTitle = teacher.getByRole('heading',{name:'Rikena',exact:true});
    const factQuizTitle = teacher.getByRole('heading',{name:'Faktaquiz',exact:true});
    const sortCard = teacher.locator('#quiz-list article').filter({has:sortQuizTitle});
    const recipients = sortCard.locator('.library-recipients');
    assert.deepEqual(await recipients.getByRole('link').allTextContents(),['Testklass','Mattestöd']);
    assert.equal(await recipients.getByRole('link',{name:'Följ upp Klass Testklass'}).count(),1);
    assert.equal(await recipients.getByRole('link',{name:'Följ upp Grupp Mattestöd'}).count(),1);
    assert.equal(await sortQuizTitle.evaluate(el => getComputedStyle(el).fontWeight),'600');
    const shareButton = sortCard.getByRole('button',{name:'Dela igen',exact:true});
    await shareButton.click();
    const quizShare = teacher.getByRole('dialog',{name:'Rikena'});
    await quizShare.getByRole('searchbox',{name:'Sök mottagare'}).fill('Mattestöd');
    assert.equal(await quizShare.locator('.library-targets label:visible').count(),1);
    // Den som redan har innehållet är förkryssad och märkt, så ett urkryssat
    // kryss betyder att utdelningen avslutas.
    assert.equal(await quizShare.locator('.library-targets label:visible').getByText('Utdelad').isVisible(),true);
    assert.equal(await quizShare.locator('input[name="targets[]"][value="groups:practice"]').isChecked(),true);
    await quizShare.getByRole('button',{name:'Avbryt',exact:true}).click();
    assert.equal(await shareButton.evaluate(el => document.activeElement === el),true);
    const tags = sortCard.locator('.workflow-item-tag');
    assert.equal(await sortCard.locator('.text-stone-500').first().evaluate(el => getComputedStyle(el).color),'rgb(41, 37, 36)');
    assert.deepEqual(await tags.allTextContents(), ['#Ritning', '#Fysik', '#Enkla maskiner']);
    assert.equal(await libraryTags.getByRole('option',{name:'Ritning (1)',exact:true}).count(),1);
    await teacher.mouse.move(0,0);
    const libraryTones = () => teacher.locator('#quiz-list > article:visible').evaluateAll(rows =>
        rows.map(row => getComputedStyle(row).backgroundColor));
    const initialTones = await libraryTones();
    assert.ok(initialTones.length > 2);
    assert.deepEqual(initialTones.slice(0,3),['rgb(246, 243, 237)','rgb(255, 255, 255)','rgb(246, 243, 237)']);
    await teacher.screenshot({path:shot('larstig-admin-library.png')});
    await teacher.setViewportSize({width:390,height:844});
    assert.equal(await teacher.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    await teacher.screenshot({path:shot('larstig-admin-library-mobile.png')});
    await teacher.setViewportSize({width:1280,height:720});
    await libraryTags.selectOption('ritning');
    assert.equal(await libraryTags.inputValue(),'ritning');
    assert.equal(await sortQuizTitle.isVisible(),true);
    assert.equal(await factQuizTitle.isVisible(),false);
    assert.deepEqual(await libraryTones(),[initialTones[0]]);
    await teacher.reload();
    assert.equal(await libraryTags.inputValue(),'ritning');
    await libraryTags.selectOption('');
    await librarySearch.fill('ritningsprov');
    assert.equal(await factQuizTitle.isVisible(),true);
    assert.equal(await sortQuizTitle.isVisible(),false);
    await librarySearch.fill('');
    const mainMenu = teacher.getByRole('navigation',{name:'Huvudmeny'});
    const trailTab = mainMenu.getByRole('link',{name:'Lärstig',exact:true});
    await trailTab.click();
    assert.equal(new URL(teacher.url()).pathname,'/admin/dashboard.php');
    assert.equal(new URL(teacher.url()).searchParams.get('kind'),'trail');
    assert.equal(await trailTab.getAttribute('aria-current'),'page');

    {
        const navCheckPage = await teacher.context().newPage();
        await navCheckPage.goto(fixture.base + '/admin/followup.php?target=classes:parallel');
        const followupMenu = navCheckPage.getByRole('navigation',{name:'Huvudmeny'});
        assert.equal(await followupMenu.getByRole('link',{name:'Uppföljning'}).getAttribute('aria-current'),'page');
        const names = navCheckPage.locator('tbody tr td:first-child');
        const sortNames = navCheckPage.getByRole('button',{name:'Elev',exact:true});
        await sortNames.click();
        assert.deepEqual(await names.allTextContents(),['legacy','two']);
        await sortNames.click();
        assert.deepEqual(await names.allTextContents(),['two','legacy']);
        const sortDue = navCheckPage.getByRole('button',{name:'Repetition att göra',exact:true});
        await sortDue.click();
        assert.equal(await sortDue.locator('..').getAttribute('aria-sort'),'descending');
        await sortDue.click();
        assert.equal(await sortDue.locator('..').getAttribute('aria-sort'),'ascending');
        assert.equal(await sortNames.locator('..').getAttribute('aria-sort'),null);
        await navCheckPage.screenshot({path:shot('teacher-followup-shared-nav.png')});
        await followupMenu.getByRole('link',{name:'Admin'}).click();
        assert.equal(await followupMenu.getByRole('link',{name:'Admin'}).getAttribute('aria-current'),'page');
        assert.equal(await navCheckPage.getByRole('heading',{name:'Admin',exact:true}).isVisible(),true);
        const pupilRows = navCheckPage.locator('#panel-pupils tbody tr');
        assert.ok(await pupilRows.count() > 2);
        const tableStyles = await pupilRows.evaluateAll(rows => rows.slice(0,3).map(row => ({
            bordered:getComputedStyle(row.cells[0]).borderBottomWidth !== '0px',
            tinted:getComputedStyle(row).backgroundColor === 'rgb(246, 243, 237)'
        })));
        assert.deepEqual(tableStyles,[{bordered:false,tinted:true},{bordered:false,tinted:false},{bordered:false,tinted:true}]);
        await navCheckPage.screenshot({path:shot('admin-alternating-rows.png'),fullPage:true});
        await followupMenu.locator('.teacher-create-menu summary').click();
        await followupMenu.locator('.teacher-create-menu').getByRole('link',{name:'Quiz',exact:true}).click();
        assert.equal(new URL(navCheckPage.url()).pathname,'/admin/create.php');
        await navCheckPage.close();
    }

    const teacherViewport = teacher.viewportSize();
    await teacher.setViewportSize({width:390,height:844});
    const menuLinks = await mainMenu.getByRole('link').all();
    const menuBoxes = await Promise.all(menuLinks.map(link => link.boundingBox()));
    assert.ok(menuBoxes.every(box => box.height >= 44 && box.x >= 0 && box.x + box.width <= 390));
    const createMenu = mainMenu.locator('.teacher-create-menu');
    const createSummary = createMenu.locator('summary');
    await createSummary.click({position:{x:8,y:2}});
    await createMenu.getByRole('link',{name:'Lärstig',exact:true}).waitFor();
    const sizes = await mainMenu.locator('.teacher-nav-label:visible').evaluateAll(labels => labels.map(label => {
        const bounds = label.getBoundingClientRect();
        const target = label.parentElement.getBoundingClientRect();
        return {height: bounds.height, targetHeight: target.height,
            top: getComputedStyle(label).paddingTop, bottom: getComputedStyle(label).paddingBottom,
            left: target.left, right: target.right, y: target.top, end: target.bottom};
    }));
    assert.ok(sizes.every(size => size.height <= 26 && size.targetHeight >= 44 &&
        size.top === '1px' && size.bottom === '1px'));
    assert.ok(sizes.every((one, index) => sizes.slice(index + 1).every(other =>
        one.right <= other.left || other.right <= one.left || one.end <= other.y || other.end <= one.y)));
    await createSummary.press('Escape');
    await mainMenu.screenshot({path:shot('larstig-admin-main-menu-phone.png')});
    await teacher.setViewportSize(teacherViewport);
    await mainMenu.locator('.teacher-create-menu summary').click();
    await mainMenu.locator('.teacher-create-menu').getByRole('link',{name:'Lärstig',exact:true}).click();
    assert.equal(new URL(teacher.url()).pathname,'/admin/larstig.php');
    assert.equal(await mainMenu.locator('.teacher-kind-pills').getByRole('link',{name:'Lärstig',exact:true}).getAttribute('aria-current'),'page');
    await teacher.getByRole('heading',{name:'Ny lärstig'}).waitFor();
    await teacher.goto(fixture.base + '/admin/larstig.php');
    await saveDraft(teacher, {...sample,schemaVersion:9});
    await teacher.getByRole('alert').getByText('Använd schemaVersion 1.').waitFor();
    const invalidIcon = structuredClone(sample);
    invalidIcon.moments[0].workIcon = 'run';
    await saveDraft(teacher, invalidIcon);
    await teacher.getByRole('alert').getByText('Välj en giltig arbetsikon för ett Gör-moment.').waitFor();
    await saveDraft(teacher, sample);
    const id = new URL(teacher.url()).searchParams.get('id');
    assert.match(id, /^[a-f0-9]{32}$/);
    php([...phpOptions, '-r', `$db=new PDO("sqlite:".$argv[1]);
        $copy=$db->prepare("INSERT INTO trails (id,teacher,draft,draft_revision)
            SELECT ?,teacher,?,? FROM trails WHERE id=?");
        $copy->execute([str_repeat("a",32),$argv[2],str_repeat("b",32),$argv[3]]);`,
        path.join(dbDir,'larstig.sqlite3'), JSON.stringify({...sample,title:'Äldre lärstig',theme:'Teknik'}), id]);
    await teacher.getByRole('link',{name:'Alla lärstigar',exact:false}).click();
    const trailCard = teacher.locator('.trail-list-row').filter({hasText:sample.title});
    assert.equal(await trailCard.locator('.trail-badge').innerText(),'Utkast');
    assert.equal(await trailCard.getByText(sample.audience,{exact:true}).isVisible(),true);
    assert.match(await trailCard.locator('time').innerText(),/^\d{4}-\d{2}-\d{2}$/);
    const creationTime = await trailCard.getAttribute('data-created');
    assert.ok(Number(creationTime) > 0);
    assert.equal(await teacher.locator('#trail-json').count(),0);
    await teacher.screenshot({path:shot('larstig-admin-list.png')});
    const trailSearch = teacher.getByRole('searchbox',{name:'Sök'});
    const listSort = teacher.getByLabel('Sortera',{exact:true});
    const listTitles = teacher.locator('.trail-list-title');
    await listSort.selectOption('title-desc');
    assert.deepEqual(await listTitles.allTextContents(),['Äldre lärstig',sample.title]);
    await listSort.selectOption('created-asc');
    assert.deepEqual(await listTitles.allTextContents(),[sample.title,'Äldre lärstig']);
    await listSort.selectOption('');
    await trailSearch.fill('teknik');
    const legacyCard = teacher.locator('.trail-list-row').filter({hasText:'Äldre lärstig'});
    assert.equal(await legacyCard.getByText('Skapandedatum saknas').isVisible(),true);
    assert.equal(await legacyCard.locator('time').count(),0);
    await trailSearch.fill('finns inte');
    await teacher.getByText('Inga lärstigar matchar dina filter.').waitFor();
    assert.equal(await trailCard.isVisible(),false);
    await trailSearch.fill('HÄVARM årskurs');
    await teacher.getByLabel('Status',{exact:true}).selectOption('published');
    assert.equal(await trailCard.isVisible(),false);
    await teacher.getByLabel('Status',{exact:true}).selectOption('draft');
    await trailCard.getByRole('link',{name:'Redigera'}).click();
    await teacher.getByRole('link',{name:/Alla lärstigar/}).click();
    assert.equal(await trailSearch.inputValue(),'HÄVARM årskurs');
    assert.equal(await teacher.getByLabel('Status',{exact:true}).inputValue(),'draft');
    await trailSearch.fill('');
    await teacher.getByLabel('Status',{exact:true}).selectOption('');
    await trailCard.getByRole('link',{name:'Redigera'}).click();
    const signedOut = await fetch(teacher.url(),{redirect:'manual'});
    assert.equal(signedOut.status,302);
    assert.equal(signedOut.headers.get('location'),'../index.php');
    assert.equal(await teacher.getByRole('region',{name:'Dela ut lärstigen'}).count(),0);
    const draftCsrf = await teacher.locator('#trail-editor-form input[name="csrf_token"]').inputValue();
    const draftAssignment = await teacher.request.post(teacher.url(),{
        form:{action:'assign',class_id:'class',csrf_token:draftCsrf}, maxRedirects:0
    });
    assert.equal(draftAssignment.status(),422);
    // Genomgången som elev spärrar inte publiceringen (D30): knappen erbjuder
    // den ändå, och sidan säger vad som inte är gjort. Här går vi igenom först.
    await teacher.getByText('Du har inte gått igenom den här versionen som elev. Du kan publicera ändå.').waitFor();
    await teacher.getByRole('button',{name:'Publicera utan genomgång',exact:true}).waitFor();
    await preview(teacher);
    assert.deepEqual(rows(), {sessions: [], attempts: []});
    const revisionField = teacher.locator('#trail-editor-form input[name=revision]');
    const reviewedRevision = await revisionField.inputValue();
    await advance(teacher, 'Spara utkast');
    assert.equal(await revisionField.inputValue(), reviewedRevision);
    await saveDraft(teacher, Object.fromEntries(Object.entries(sample).reverse()));
    assert.equal(await revisionField.inputValue(), reviewedRevision);
    await advance(teacher, 'Publicera granskad version');
    await teacher.getByRole('link',{name:'Elevlänk'}).first().waitFor();
    assert.equal(await teacher.locator('.studio-trail-head [data-state]').innerText(),'Publicerad');
    // 6.2: publishing gives a receipt with the version and the way on to sharing.
    const receipt = teacher.locator('.trail-receipt');
    await receipt.getByRole('heading',{name:'Publicerad: version 1'}).waitFor();
    assert.equal(await receipt.getByRole('link',{name:'Dela nu'}).count(),1);
    // Utdelningen sker i samma ruta som i Innehåll: klass, grupp eller enskild
    // elev, och läraren blir kvar på stigen.
    const assignPanel = teacher.getByRole('region',{name:'Dela ut lärstigen'});
    const shareDialog = teacher.locator('#share-dialog');
    const csrf = await shareDialog.locator('input[name="csrf_token"]').inputValue();
    const assign = (target, token = csrf, extra = {}) => teacher.request.post(teacher.url(), {
        form:{action:'assign','targets[]':target,csrf_token:token,...extra}, maxRedirects:0
    });
    assert.equal((await assign('classes:foreign')).status(), 422);
    assert.equal((await assign('classes:empty')).status(), 422);
    assert.equal((await assign('classes:class','invalid')).status(), 403);
    await assignPanel.getByRole('button',{name:'Dela ut',exact:true}).click();
    await shareDialog.waitFor({state:'visible'});
    assert.equal(await shareDialog.locator('input[name="targets[]"][value="groups:practice"]').count(), 1,
        'A trail could not be handed to a group.');
    assert.equal(await shareDialog.locator('input[name="targets[]"][value="students:one"]').count(), 1);
    assert.equal(await shareDialog.locator('input[name="targets[]"][value="classes:foreign"]').count(), 0);
    assert.equal(await shareDialog.locator('input[name="targets[]"][value="students:other"]').count(), 0);
    await teacher.screenshot({path:shot('larstig-share-dialog.png')});
    await shareDialog.locator('input[name="targets[]"][value="classes:class"]').check();
    await Promise.all([teacher.waitForNavigation(),
        shareDialog.getByRole('button',{name:'Dela',exact:true}).click()]);
    await assignPanel.getByRole('status').getByText('Utdelad till Testklass.',{exact:false}).waitFor();
    await teacher.screenshot({path:shot('larstig-assign-to-class.png')});
    const followup = await assignPanel.getByRole('link',{name:'Följ upp utdelningen'}).getAttribute('href');
    assert.equal((await assign('classes:class')).status(), 303);
    const assignments = Object.values(JSON.parse(fs.readFileSync(classroomFile)).assignments).filter(a=>a.kind==='trail');
    assert.equal(assignments.length,1);
    assert.equal(assignments[0].target_id,'class');

    // Samma ruta tar tillbaka utdelningen: den som är igång är förkryssad, och
    // ett urkryssat kryss avslutar den utan att röra resultaten.
    await assignPanel.getByRole('button',{name:'Dela ut',exact:true}).click();
    await shareDialog.waitFor({state:'visible'});
    assert.equal(await shareDialog.locator('input[name="targets[]"][value="classes:class"]').isChecked(), true,
        'A trail that is already out opened with the recipient unticked.');
    await shareDialog.locator('input[name="targets[]"][value="classes:class"]').uncheck();
    await Promise.all([teacher.waitForNavigation(),
        shareDialog.getByRole('button',{name:'Avsluta',exact:true}).click()]);
    await assignPanel.getByRole('status').getByText('Avslutad för Testklass.',{exact:false}).waitFor();
    const afterEnd = Object.values(JSON.parse(fs.readFileSync(classroomFile)).assignments)
        .filter(a=>a.kind==='trail');
    assert.equal(afterEnd.length,1,'Ending the assignment deleted it.');
    assert.ok(afterEnd[0].ended,'Unticking the recipient did not end the assignment.');
    // Och tillbaka igen, så provet lämnar stigen utdelad som förut.
    await assignPanel.getByRole('button',{name:'Dela ut',exact:true}).click();
    await shareDialog.waitFor({state:'visible'});
    assert.equal(await shareDialog.locator('input[name="targets[]"][value="classes:class"]').isChecked(), false);
    await shareDialog.locator('input[name="targets[]"][value="classes:class"]').check();
    await Promise.all([teacher.waitForNavigation(),
        shareDialog.getByRole('button',{name:'Dela',exact:true}).click()]);
    assert.ok(!Object.values(JSON.parse(fs.readFileSync(classroomFile)).assignments)
        .find(a=>a.kind==='trail').ended,'Resuming the assignment left it ended.');

    const mixedLibrary = await browser.newPage({hasTouch:true, storageState:await teacher.context().storageState()});
    await mixedLibrary.setViewportSize({width:1024,height:768});
    await mixedLibrary.goto(fixture.base+'/admin/dashboard.php');
    const library = mixedLibrary.getByRole('region',{name:'Ditt innehåll'});
    const trailTitle = library.getByRole('heading',{name:sample.title,exact:true});
    const libraryNav = mixedLibrary.getByRole('navigation',{name:'Huvudmeny'});
    await trailTitle.waitFor();
    await libraryNav.getByRole('link',{name:'Quiz',exact:true}).click();
    assert.equal(await trailTitle.isVisible(),false);
    await libraryNav.getByRole('link',{name:'Alla',exact:true}).click();
    await trailTitle.waitFor();
    assert.equal(await trailTitle.evaluate(el => getComputedStyle(el).fontWeight),'600');
    await library.getByRole('heading',{name:'Rikena',exact:true}).waitFor();
    await mixedLibrary.screenshot({path:shot('admin-unified-library-ipad.png')});
    const libraryTitleSort = library.getByRole('button',{name:/Titel & innehåll/});
    await libraryTitleSort.click();
    assert.equal(await library.getByRole('combobox',{name:'Sortera',exact:true}).inputValue(),'title-asc');
    await libraryTitleSort.click();
    assert.equal(await library.getByRole('combobox',{name:'Sortera',exact:true}).inputValue(),'title-desc');
    await mixedLibrary.setViewportSize({width:768,height:1024});
    assert.equal(await mixedLibrary.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    assert.equal(await trailTitle.evaluate(el => getComputedStyle(el).fontSize),'16px');
    await mixedLibrary.screenshot({path:shot('teacher-library-ipad-portrait.png')});
    await libraryNav.getByRole('link',{name:'Lärstig',exact:true}).click();
    assert.equal(await library.getByRole('heading',{name:'Rikena',exact:true}).isVisible(),false);
    await library.getByRole('searchbox').fill('hävarm');
    const trailRow = library.locator('article').filter({hasText:sample.title});
    await trailRow.getByRole('link',{name:'Följ upp Klass Testklass'}).waitFor();
    await trailRow.getByRole('link',{name:'Redigera'}).click();
    await mixedLibrary.getByRole('link',{name:'Innehåll',exact:true}).click();
    assert.equal(await library.getByRole('searchbox').inputValue(),'hävarm');
    assert.equal(await libraryNav.getByRole('link',{name:'Lärstig',exact:true}).getAttribute('aria-current'),'page');
    await mixedLibrary.close();

    const outsider = await browser.newPage();
    await login(outsider, 'Röd Ek Vind');
    assert.equal(await outsider.getByRole('heading',{name:sample.title}).count(),0);
    assert.equal((await outsider.request.get(fixture.base+'/student/open.php?assignment='+assignments[0].id)).status(),403);
    await outsider.close();
    const first = await browser.newPage({viewport: {width: 390, height: 844}});
    await login(first, 'Blå Ek Vind');
    const card = first.locator('.assignment').filter({has:first.getByRole('heading',{name:sample.title})});
    await card.getByRole('link',{name:'Börja',exact:true}).click();
    assert.equal(new URL(first.url()).searchParams.get('id'),id);
    await advance(first);
    await first.getByRole('button',{name:'Den kortare'}).waitFor();
    const home = first.getByRole('link',{name:'Hem',exact:true});
    const homeTarget = await home.boundingBox();
    const listenTarget = await first.getByRole('button',{name:'Uppläsning'}).boundingBox();
    assert.ok(homeTarget.x >= listenTarget.x + listenTarget.width && homeTarget.y === listenTarget.y);
    assert.ok(homeTarget.width >= 44 && homeTarget.height >= 44);
    await home.focus();
    await first.keyboard.press('Enter');
    await first.getByRole('heading',{name:'Mina uppgifter',exact:true}).waitFor();
    const resumeLink = card.getByRole('link',{name:'Fortsätt',exact:true});
    await resumeLink.waitFor();
    assert.ok(await resumeLink.evaluate(link => {
        const {left, top, width, height} = link.getBoundingClientRect();
        return height <= 34 && document.elementFromPoint(left + width / 2, top - 5) === link;
    }));
    await first.screenshot({path:shot('pupil-home-mobile.png'),fullPage:true});
    await first.setViewportSize({width:1280,height:800});
    await first.screenshot({path:shot('pupil-home-desktop.png'),fullPage:true});
    await first.setViewportSize({width:390,height:844});
    await card.getByRole('link',{name:'Fortsätt',exact:true}).click();
    await first.getByRole('button',{name:'Den kortare'}).waitFor();
    assert.equal(await first.getByRole('button',{name:'Nästa',exact:true}).isDisabled(),true);
    const steps = first.getByRole('list',{name:'Arbetsmoment'});
    assert.equal(await steps.getByRole('link',{name:'Avsluta'}).count(),0);
    await steps.getByRole('link',{name:'Förbered dig'}).click();
    await first.getByRole('link',{name:'Nästa',exact:true}).click();
    // D28: the text and the question that refers to it share a page, even without an image.
    await first.getByText('Samma last kan lyftas med mindre kraft när kraftarmen är längre.').waitFor();
    await first.getByRole('button',{name:'Den kortare'}).waitFor();
    assert.equal(await first.getByRole('button',{name:'Visa stödtext'}).count(),0);
    assert.equal(await first.locator('input[name=support]').inputValue(),'1');
    assert.equal(await first.locator('.ls-step[aria-current="step"] svg circle').count(),2);
    assert.equal(await first.locator('#trail-question').textContent().then(JSON.parse).then(x => 'correctId' in x), false);
    await first.screenshot({path:shot('larstig-first-question.png'),fullPage:true});
    await first.setViewportSize({width:1024,height:768});
    const back = await first.getByRole('link',{name:'Tillbaka'}).boundingBox();
    const next = await first.getByRole('button',{name:'Nästa',exact:true}).boundingBox();
    assert.ok(back.x < next.x && Math.abs(back.y + back.height/2 - next.y - next.height/2) < 1);
    assert.equal(await first.getByRole('link',{name:'Avsluta',exact:true}).count(),0);
    assert.equal(await first.getByRole('link',{name:'Nästa utan att svara'}).count(),0);
    await first.screenshot({path:shot('larstig-ipad-landscape.png'),fullPage:true});
    await first.setViewportSize({width:390,height:844});
    const oldForm = await first.locator('#trail-form').evaluate(form => Object.fromEntries(new FormData(form)));
    const wrongId = await first.locator('#trail-question').textContent().then(JSON.parse).then(x => x.options.find(o => o.label === 'Den kortare').id);
    const payload = {...oldForm,action:'answer',choice:wrongId};
    const request = form => first.request.post(first.url(), {form, maxRedirects:0});
    assert.equal((await request(payload)).status(), 303);
    assert.equal((await request(payload)).status(), 303);
    assert.equal((await request({...payload,request:'a'.repeat(32)})).status(), 409);
    assert.equal((await request({...payload,action:'next'})).status(), 409);
    assert.deepEqual(rows().attempts, [{student:'one',number:1,correct:0}]);
    const resumed = await browser.newPage({viewport: {width: 390, height: 844}});
    await login(resumed, 'Blå Ek Vind', id);
    await resumed.getByRole('button',{name:'Försök igen'}).waitFor();
    await first.close();

    const newRevision = structuredClone(sample);
    newRevision.title = 'Hävarm – ny version';
    const newItem = newRevision.moments[1].blocks[1].source.item;
    newItem.concept = 'Vilken arm är längst i den nya versionen?';
    newItem.wrong_options = ['Ett nytt alternativ','Oförändrat svar'];
    await saveDraft(teacher, newRevision);
    await teacher.getByRole('link',{name:/Alla lärstigar/}).click();
    const changedCard = teacher.locator('.trail-list-row').filter({hasText:'Hävarm – ny version'});
    assert.equal(await changedCard.getAttribute('data-created'),creationTime);
    assert.ok(Number(await changedCard.getAttribute('data-updated')) >= Number(creationTime));
    assert.equal(await changedCard.locator('time').count(),2);
    await teacher.getByLabel('Status',{exact:true}).selectOption('published');
    await changedCard.getByRole('link',{name:'Följ upp Testklass'}).waitFor();
    assert.equal(new URL(await changedCard.getByRole('link',{name:'Dela ut'}).getAttribute('href'),teacher.url()).hash,'#trail-assignment');
    await teacher.context().grantPermissions(['clipboard-read','clipboard-write']);
    await changedCard.getByRole('button',{name:'Kopiera elevlänk'}).click();
    await teacher.getByText('Elevlänken är kopierad.').waitFor();
    assert.equal(await teacher.evaluate(() => navigator.clipboard.readText()),fixture.base+'/play/larstig.php?id='+id);
    const viewport = teacher.viewportSize();
    await teacher.setViewportSize({width:390,height:844});
    assert.equal(await teacher.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true);
    await teacher.screenshot({path:shot('larstig-admin-list-mobile.png')});
    await teacher.setViewportSize(viewport);
    await teacher.getByLabel('Status',{exact:true}).selectOption('');
    await changedCard.getByRole('link',{name:'Redigera'}).click();
    // Genomgången som elev är ett råd, inte en spärr: knappen säger vad som
    // saknas och publicerar ändå om läraren bekräftar. Här går vi igenom den.
    await teacher.getByText('Du har inte gått igenom den här versionen som elev. Du kan publicera ändå.').waitFor();
    await teacher.getByRole('button',{name:'Publicera utan genomgång',exact:true}).waitFor();
    assert.equal(await teacher.getByRole('button',{name:'Publicera granskad version',exact:true}).count(), 0,
        'The publish button claimed the version was reviewed.');
    await teacher.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    const otherPreview = await teacher.context().newPage();
    await otherPreview.goto(teacher.url());
    await otherPreview.getByRole('link',{name:'Avsluta',exact:true}).click();
    await otherPreview.getByRole('button',{name:'Slutför'}).waitFor();
    await advance(teacher);
    await teacher.getByRole('heading',{name:'Längre kraftarm',exact:true}).waitFor();
    await Promise.all([
        otherPreview.waitForNavigation(),
        otherPreview.getByRole('button',{name:'Slutför'}).click()
    ]);
    await otherPreview.getByRole('alert').getByText('Utkastet eller förhandsgranskningen har ändrats.').waitFor();
    await otherPreview.close();
    const moments = teacher.getByRole('list',{name:'Arbetsmoment'});
    await moments.getByRole('link',{name:'Avsluta',exact:true}).click();
    await teacher.getByRole('button',{name:'Slutför'}).waitFor();
    await teacher.getByRole('link',{name:'Tillbaka'}).click();
    await teacher.getByRole('button',{name:'Ett nytt alternativ'}).waitFor();
    await teacher.screenshot({path:shot('larstig-teacher-browse.png'),fullPage:true});
    await teacher.getByRole('link',{name:'Nästa utan att svara'}).click();
    await advance(teacher, 'Slutför');
    await teacher.getByText('Granskningen är registrerad.', {exact: false}).waitFor();
    await teacher.getByRole('link',{name:'Till utkastet',exact:true}).click();
    assert.equal(rows().attempts.length, 1);
    await advance(teacher, 'Publicera granskad version');
    await teacher.locator('.trail-receipt').getByRole('heading',{name:'Publicerad: version 2'}).waitFor();
    const second = await browser.newPage();
    await login(second, 'Röd Ek Vind', id);
    await second.getByRole('heading', {name:'Hävarm – ny version'}).waitFor();
    await resumed.reload();
    await resumed.getByRole('heading', {name:'En enkel hävarm'}).waitFor();
    for (let retry = 0; retry < 2; retry++) {
        await advance(resumed, 'Försök igen');
        await advance(resumed, 'Den kortare');
    }
    await advance(resumed, 'Fortsätt med frågan olöst');
    await resumed.getByText('Visa din ritning.').waitFor();
    await advance(resumed, 'Slutför');
    await resumed.getByRole('heading',{name:'Färdig'}).waitFor();
    // The conclusion's next action points forward, so it is not repeated once the trail is finished.
    assert.equal(await resumed.getByText('Visa din ritning.').count(),0);
    const saved = rows();
    assert.equal(saved.attempts.length, 3);
    assert.deepEqual(saved.attempts.map(row => row.number), [1,2,3]);
    assert.notEqual(saved.sessions[0].version, saved.sessions[1].version);
    assert.equal(JSON.parse(saved.sessions[0].state).results.question, 'unresolved');
    assert.equal(JSON.parse(saved.sessions[1].state).position, 0);
    await resumed.goto(fixture.base+'/student/');
    await resumed.locator('.assignment').filter({hasText:sample.title}).getByText('Klart',{exact:true}).waitFor();
    const pupilSearch = resumed.getByRole('searchbox',{name:'Sök'});
    const pupilTag = resumed.getByRole('combobox',{name:'Etikett'});
    const pupilTrail = resumed.getByRole('heading',{name:sample.title,exact:true});
    const pupilQuiz = resumed.getByRole('heading',{name:'Rikena',exact:true}).first();
    await resumed.screenshot({path:shot('pupil-assignment-tags.png')});
    assert.ok(await resumed.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await pupilTag.selectOption('ritning');
    assert.equal(await pupilTag.inputValue(),'ritning');
    assert.equal(await pupilQuiz.isVisible(),true);
    assert.equal(await pupilTrail.isVisible(),false);
    await pupilSearch.fill('Lärstig');
    await resumed.getByRole('status').filter({hasText:'Inget matchar'}).waitFor();
    await pupilTag.selectOption('');
    assert.equal(await pupilTrail.isVisible(),true);
    assert.equal(await pupilQuiz.isVisible(),false);
    await resumed.getByRole('combobox',{name:'Sortera'}).selectOption('tags');
    assert.equal(await pupilTrail.isVisible(),true);
    await resumed.reload();
    assert.equal(await pupilSearch.inputValue(),'');
    assert.equal(await resumed.getByRole('combobox',{name:'Sortera'}).inputValue(),'tags');
    assert.equal(await pupilQuiz.isVisible(),true);
    const followupPage = await teacher.context().newPage();
    await followupPage.goto(new URL(followup,teacher.url()).href);
    const pupilRow = followupPage.getByRole('row').filter({hasText:'one'});
    await pupilRow.getByText('Klart',{exact:true}).waitFor();
    // 6.2: the trail's own columns are filled, not "—".
    const cells = await pupilRow.locator('td').allInnerTexts();
    assert.equal(cells[2],'0 av 1 lösta · 1 olösta');
    assert.equal(cells[3],'3 svar');
    assert.match(cells[4],/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/);
    // 6.4: per question and pupil × question. Pupil "one" answered wrong three times and moved on.
    await followupPage.getByRole('navigation',{name:'Visning'}).getByRole('link',{name:'Frågor'}).click();
    const questionRow = followupPage.locator('table.trail-report tbody tr').first();
    assert.deepEqual((await questionRow.locator('td').allInnerTexts()).slice(1,4).map(text=>text.trim()),['0 av 1','0','1']);
    await questionRow.locator('summary').click();
    await questionRow.getByText('Olöst: one').waitFor();
    await followupPage.screenshot({path:shot('larstig-followup-questions.png'),fullPage:true});
    await followupPage.getByRole('link',{name:'Elev × fråga'}).click();
    const matrixRow = followupPage.locator('table.trail-report-matrix tbody tr').filter({hasText:'one'});
    assert.equal(await matrixRow.locator('td.o-unresolved').count(),1);
    await followupPage.screenshot({path:shot('larstig-followup-matrix.png'),fullPage:true});
    await followupPage.getByRole('link',{name:'Elever',exact:true}).click();
    await followupPage.getByRole('row').filter({hasText:'one'}).getByText('3 svar').waitFor();
    // The class overview's "Senast övat" counts the trail too.
    await followupPage.goto(fixture.base + '/admin/followup.php?target=classes:class');
    assert.match((await followupPage.getByRole('row').filter({hasText:'one'}).locator('td').allInnerTexts())[2],/^\d{4}-\d{2}-\d{2}$/);
    await followupPage.close();

    const other = await browser.newPage();
    await login(other, 'Gul Ek Vind', id);
    await other.getByRole('alert').getByText('Lärstigen är inte tillgänglig.').waitFor();
    assert.equal(rows().sessions.length, 2);
    const restored = path.join(dbDir,'restored.sqlite3');
    const original = path.join(dbDir,'larstig.sqlite3');
    const copy = php([...phpOptions, '-r', `$source=new PDO("sqlite:".$argv[1]);
        $source->exec("VACUUM INTO ".$source->quote($argv[2]));
        $db=new PDO("sqlite:".$argv[2]); echo json_encode([
            $db->query("PRAGMA integrity_check")->fetchColumn(),
            $db->query("SELECT COUNT(*) FROM trail_attempts")->fetchColumn()
        ]);`, original, restored]);
    assert.deepEqual(JSON.parse(copy), ['ok', 3]);
    const extended = structuredClone(sample);
    const image = 'ai_' + 'c'.repeat(32) + '.png';
    fs.mkdirSync(path.join(fixture.dir,'data/images'),{recursive:true});
    const diagram = await teacher.evaluate(() => {
        const canvas = document.createElement('canvas');
        canvas.width = 360;
        canvas.height = 140;
        const draw = canvas.getContext('2d');
        draw.fillStyle = '#e2eef5';
        draw.fillRect(0,0,360,140);
        draw.fillStyle = '#436277';
        draw.fillRect(24,62,312,12);
        draw.beginPath();
        draw.moveTo(132,74);
        draw.lineTo(98,116);
        draw.lineTo(166,116);
        draw.closePath();
        draw.fill();
        return canvas.toDataURL('image/png').split(',')[1];
    });
    fs.writeFileSync(path.join(fixture.dir,'data/images',image), Buffer.from(diagram,'base64'));
    fs.writeFileSync(path.join(fixture.dir,'data/ai-images.json'), JSON.stringify({[image]:{teacher_id:'t1'}}));
    extended.title = 'Hävarm med material och repetition';
    extended.settings = {requireCorrect:false,repeatWrongAtEnd:true,maxImmediateRetries:3};
    extended.moments[0].blocks.push({id:'gear',type:'checklist',items:[{id:'pen',label:'Penna',required:true}]});
    extended.moments[0].blocks.push({id:'work-steps',type:'checklist',mode:'steps',items:[
        {id:'base',label:'Rita basen',required:true},
        {id:'mid',label:'Markera mitten',required:true},
        {id:'compare',label:'Jämför med grannen',required:false},
        {id:'tip',label:'Markera toppen',required:true}
    ]});
    extended.moments[1].blocks.splice(1,0,{id:'chart',type:'image',alt:'Illustration av en hävarm',
        caption:'En **längre kraftarm** kräver mindre kraft.',
        resource:{kind:'asset',image:{file:image,alt:'Illustration av en hävarm'}}});
    const driveFilm = 'https://drive.google.com/file/d/synthetic-film_1/view?resourcekey=0-test&usp=sharing';
    const drivePreview = 'https://drive.google.com/file/d/synthetic-film_1/preview?resourcekey=0-test';
    extended.moments[1].blocks.push({id:'movie',type:'video',title:'Kraftarmen',instruction:'Titta på var handen tar i.',
        resource:{kind:'link',url:driveFilm}});
    extended.moments[1].blocks.push({id:'draw',type:'practical',instruction:'Rita en hävarm.',criteria:['Markera stödpunkten.']});

    async function runActivities(page, saveImage = false) {
        const previewing = new URL(page.url()).searchParams.has('preview');
        await page.context().route('https://drive.google.com/file/d/synthetic-film_1/**', route =>
            route.fulfill({contentType:'text/html',body:'<p>Synthetic Drive film</p>'}));
        const expectPendingChecklist = async () => {
            if (previewing) await page.getByRole('link',{name:'Nästa utan att bocka av'}).waitFor();
            else assert.equal(await page.getByRole('button',{name:'Nästa',exact:true}).isDisabled(),true);
        };
        await advance(page);
        await expectPendingChecklist();
        const pen = page.getByRole('checkbox',{name:'Penna'});
        await saveInPlace(page, pen, () => pen.check());
        await page.reload();
        assert.equal(await page.getByRole('checkbox',{name:'Penna'}).isChecked(),true);
        await advance(page);
        const work = page.locator('.ls-worklist');
        await work.waitFor();
        assert.equal(await work.getByRole('checkbox').count(),3);
        assert.equal(await work.getByRole('checkbox',{name:/Markera mitten/}).isDisabled(),true);
        const form=await page.locator('#trail-form').evaluate(node=>Object.fromEntries(new FormData(node)));
        const blocked=await page.request.post(page.url(),{form:{...form,action:'checklist','checked[]':'mid'},maxRedirects:0});
        assert.equal(blocked.status(),409);
        const extra = work.getByRole('checkbox',{name:'Jämför med grannen'});
        assert.equal(await extra.count(),0);
        await work.getByText('Valfria extrauppgifter').locator('..').click();
        await saveInPlace(page, extra, () => extra.check());
        assert.equal(await extra.isChecked(),true);
        await work.getByText('Valfria extrauppgifter').locator('..').click();
        const first=work.getByRole('checkbox',{name:/Rita basen/});
        const middle=work.getByRole('checkbox',{name:/Markera mitten/});
        await first.scrollIntoViewIfNeeded();
        const checklistScroll = await page.evaluate(() => scrollY);
        await saveInPlace(page, first, () => first.check());
        assert.equal(await page.evaluate(() => scrollY),checklistScroll);
        assert.equal(await first.isChecked(),true);
        assert.equal(await middle.isEnabled(),true);
        assert.equal(await middle.evaluate(node=>document.activeElement===node),true);
        if (saveImage) await page.screenshot({path:shot('larstig-worklist.png'),fullPage:true});
        await saveInPlace(page, middle, () => middle.check());
        assert.equal(await work.getByRole('checkbox').count(),3);
        await expectPendingChecklist();
        const last=work.getByRole('checkbox',{name:/Markera toppen/});
        await saveInPlace(page, last, () => last.check());
        await page.reload();
        assert.equal(await last.isChecked(),true);
        await advance(page);
        const picture = page.getByRole('img',{name:'Illustration av en hävarm'});
        const text = page.locator('.ls-reading').getByText(/Samma last kan lyftas/);
        const prompt = page.getByRole('heading',{name:'Vilken kraftarm kräver mindre kraft?'});
        await picture.waitFor();
        await text.waitFor();
        await prompt.waitFor();
        const caption = page.locator('.ls-reading figcaption');
        assert.equal(await caption.textContent(),'En längre kraftarm kräver mindre kraft.');
        assert.equal(await caption.locator('strong').textContent(),'längre kraftarm');
        await page.waitForFunction(() => document.querySelector('.ls-media img').naturalWidth > 0);
        await page.reload();
        await picture.waitFor();
        await prompt.waitFor();
        if (saveImage) {
            await page.screenshot({path:shot('larstig-lesson-with-image.png'),fullPage:true});
            const viewport = page.viewportSize();
            await page.setViewportSize({width:1024,height:768});
            await page.screenshot({path:shot('larstig-lesson-with-image-tablet.png'),fullPage:true});
            await page.setViewportSize(viewport);
        }
        await page.getByRole('link',{name:'Tillbaka'}).click();
        if (previewing) await advance(page);
        else await page.getByRole('link',{name:'Nästa',exact:true}).click();
        await page.locator('.ls-reading').getByText(sample.moments[1].blocks[0].body).waitFor();
        await page.locator('.ls-reading').getByRole('img',{name:'Illustration av en hävarm'}).waitFor();
        assert.equal(await page.locator('.ls-reading + #trail-form').count(),1);
        assert.equal(await page.getByRole('button',{name:'Visa stödtext'}).count(),0);
        await page.locator('input[name=support][value="1"]').waitFor({state:'attached'});
        await advance(page,'Den kortare');
        // D28: continuing unsolved is offered only after the third wrong answer.
        for (let wrong = 1; wrong < 3; wrong++) {
            assert.equal(await page.getByRole('button',{name:'Fortsätt med frågan olöst'}).count(),0);
            await advance(page,'Försök igen');
            await advance(page,'Den kortare');
        }
        await advance(page,'Fortsätt med frågan olöst');
        const openFilm = page.getByRole('button',{name:'Visa filmen'});
        const filmDialog = page.getByRole('dialog',{name:'Kraftarmen'});
        const drivePlayer = page.locator('.ls-film iframe[title="Kraftarmen"]');
        assert.equal(await drivePlayer.getAttribute('src'),null);
        await openFilm.scrollIntoViewIfNeeded();
        const filmScroll = await page.evaluate(() => scrollY);
        await openFilm.click();
        await filmDialog.waitFor();
        assert.equal(await drivePlayer.getAttribute('src'), drivePreview);
        await drivePlayer.contentFrame().getByText('Synthetic Drive film').waitFor();
        const playerBounds = await drivePlayer.boundingBox();
        const {width: viewportWidth, height: viewportHeight} = page.viewportSize();
        assert.ok(playerBounds.height >= 340);
        assert.ok(playerBounds.x >= 0 && playerBounds.x + playerBounds.width <= viewportWidth);
        if (viewportWidth <= 520 && viewportHeight > viewportWidth) {
            assert.ok(playerBounds.height >= 360);
            assert.ok(await drivePlayer.evaluate(frame => frame.clientWidth > frame.getBoundingClientRect().width));
        }
        const closeFilm = filmDialog.getByRole('button',{name:'Stäng',exact:true});
        assert.equal(await closeFilm.evaluate(button => button === document.activeElement),true);
        if (saveImage) await page.screenshot({path:shot('larstig-film-overlay-phone.png')});
        await closeFilm.press('Escape');
        await filmDialog.waitFor({state:'hidden'});
        await page.waitForFunction(() => !document.querySelector('.ls-film iframe').hasAttribute('src'));
        assert.equal(await openFilm.evaluate(button => button === document.activeElement),true);
        assert.equal(await page.evaluate(() => scrollY),filmScroll);
        const fallback = page.getByRole('link',{name:'Öppna filmen i ny flik'});
        assert.equal(await fallback.getAttribute('href'), driveFilm);
        const [popup] = await Promise.all([page.waitForEvent('popup'),fallback.click()]);
        await popup.close();
        await page.reload();
        await page.getByRole('heading',{name:'Kraftarmen'}).waitFor();
        await advance(page,previewing ? 'Nästa' : 'Jag har tittat klart');
        await page.getByText('Markera stödpunkten.').waitFor();
        await openFilm.click();
        assert.equal(await drivePlayer.getAttribute('src'), drivePreview);
        await closeFilm.click();
        await filmDialog.waitFor({state:'hidden'});
        await advance(page,previewing ? 'Nästa' : 'Jag är klar med uppgiften');
        await page.getByRole('heading',{name:'Repetition',exact:true}).waitFor();
        assert.equal(await page.locator('[aria-current=step]').textContent().then(x=>x.includes('Repetera')),true);
        // 6.3: the repetition says what is repeated and why, and the passed moment with the
        // unsolved question is marked neutrally rather than with ✓.
        assert.match(await page.locator('.ls-review-intro').innerText(),/frågorna du inte löste.*En fråga kvar\./s);
        if (!previewing) {
            const openStep = page.locator('.ls-step[data-state="open"]');
            assert.equal(await openStep.count(),1);
            assert.equal(await openStep.getByLabel('Genomfört, med olöst fråga').count(),1);
        }
        const openSupport = page.getByRole('button',{name:'Visa stödtext'});
        const support = page.getByRole('dialog',{name:'Stödtext'});
        const closeSupport = support.getByRole('button',{name:'Tillbaka till frågan'});
        assert.equal(await support.isVisible(),false);
        assert.equal(await page.locator('input[name=support]').inputValue(),'0');
        const supportSaved = !previewing && page.waitForResponse(response =>
            response.status() === 204 && response.url().includes('/play/larstig.php'));
        await openSupport.click();
        await support.getByRole('img',{name:'Illustration av en hävarm'}).waitFor();
        assert.equal(await page.getByRole('button',{name:'Den kortare',exact:true}).evaluate(button => {
            button.focus();
            return button === document.activeElement;
        }),false);
        assert.equal(await support.evaluate(dialog => dialog.matches(':modal') && dialog.contains(document.activeElement)),true);
        await page.locator('input[name=support][value="1"]').waitFor({state:'attached'});
        if (saveImage) {
            const viewport = page.viewportSize();
            await page.screenshot({path:shot('larstig-support-phone.png')});
            await page.setViewportSize({width:1024,height:768});
            await page.screenshot({path:shot('larstig-support-tablet.png')});
            await page.setViewportSize(viewport);
        }
        await closeSupport.click();
        await support.waitFor({state:'hidden'});
        assert.equal(await openSupport.evaluate(button => button === document.activeElement),true);
        await openSupport.press('Enter');
        await support.waitFor();
        await page.keyboard.press('Escape');
        await support.waitFor({state:'hidden'});
        if (supportSaved) {
            await supportSaved;
            await page.reload();
            await page.locator('input[name=support][value="1"]').waitFor({state:'attached'});
            assert.equal(await support.isVisible(),false);
        }
        await advance(page,'Den kortare');
        assert.equal(await page.getByRole('button',{name:'Fortsätt med frågan olöst'}).count(),0);
        for (let retry=0;retry<3;retry++) {
            await advance(page,'Försök igen');
            await advance(page,'Den kortare');
        }
        if (saveImage) await page.screenshot({path:shot('larstig-review.png'),fullPage:true});
        await advance(page,'Fortsätt med frågan olöst');
        await advance(page,'Slutför');
        await page.getByRole('heading',{name:'Färdig'}).waitFor();
    }

    await teacher.getByRole('link',{name:/Alla lärstigar/}).click();
    await teacher.getByRole('link',{name:'Nytt utkast'}).click();
    await saveDraft(teacher,extended);
    const extendedId = new URL(teacher.url()).searchParams.get('id');
    await teacher.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    await advance(teacher);
    await teacher.getByRole('link',{name:'Nästa utan att bocka av'}).click();
    await teacher.getByText('Rita basen', {exact:true}).waitFor();
    const [readingResponse] = await Promise.all([
        teacher.waitForNavigation(),
        teacher.getByRole('link',{name:'Nästa utan att bocka av'}).click()
    ]);
    assert.equal(readingResponse.status(),200);
    assert.match(readingResponse.headers()['content-type'],/^text\/html\b/i);
    await teacher.getByRole('button',{name:'Den kortare'}).waitFor();
    await teacher.getByRole('link',{name:'Förbered dig',exact:true}).click();
    await runActivities(teacher);
    await teacher.getByRole('link',{name:'Till utkastet',exact:true}).click();
    await advance(teacher,'Publicera granskad version');
    await resumed.goto(fixture.base + '/play/larstig.php?id=' + extendedId);
    await runActivities(resumed,true);
    const attempts = php([...phpOptions,'-r',`$db=new PDO("sqlite:".$argv[1]);
        $q=$db->prepare("SELECT number,phase,support FROM trail_attempts WHERE trail=? ORDER BY number");
        $q->execute([$argv[2]]); echo json_encode($q->fetchAll(PDO::FETCH_ASSOC));`,original,extendedId]);
    assert.deepEqual(JSON.parse(attempts),[
        // D28: three wrong answers in the trail before continuing unsolved, then four in the repetition.
        {number:1,phase:'work',support:1},
        {number:2,phase:'work',support:1},
        {number:3,phase:'work',support:1},
        {number:4,phase:'review',support:1},
        {number:5,phase:'review',support:1},
        {number:6,phase:'review',support:1},
        {number:7,phase:'review',support:1}
    ]);
    const legacyPupil = await browser.newPage({viewport:{width:390,height:844}});
    await login(legacyPupil, 'Grön Ek Vind', extendedId);
    // Simulate the old player saving after the text on its separate image page.
    const oldImageIndex = extended.moments[0].blocks.length +
        extended.moments[1].blocks.findIndex(block=>block.id==='chart');
    php([...phpOptions,'-r',`$db=new PDO("sqlite:".$argv[1]);
        $q=$db->prepare("UPDATE trail_sessions SET state=json_set(state,'$.position',?) WHERE trail=? AND student='legacy'");
        $q->execute([(int)$argv[3],$argv[2]]);`,original,extendedId,String(oldImageIndex)]);
    await legacyPupil.reload();
    await legacyPupil.getByRole('img',{name:'Illustration av en hävarm'}).waitFor();
    await legacyPupil.getByRole('heading',{name:'Vilken kraftarm kräver mindre kraft?'}).waitFor();
    await advance(legacyPupil,'Den längre');
    await advance(legacyPupil);
    await legacyPupil.getByRole('heading',{name:'Kraftarmen'}).waitFor();
    const oldSession = rows().sessions.find(session=>session.student==='legacy');
    assert.equal(JSON.parse(oldSession.state).position,oldImageIndex+2);
    await legacyPupil.close();
    const newPupil = await browser.newPage();
    await teacher.getByText('Avancerat',{exact:true}).click();
    await advance(teacher,'Avpublicera');
    await login(newPupil, 'Röd Ek Vind', extendedId);
    await newPupil.getByRole('alert').getByText('Lärstigen är inte tillgänglig.').waitFor();
    await resumed.reload();
    await resumed.getByRole('heading',{name:'Färdig'}).waitFor();
    await teacher.getByText('Avancerat',{exact:true}).click();
    await advance(teacher,'Arkivera');
    await teacher.getByRole('button',{name:'Återställ till biblioteket'}).waitFor();

    const resultsPage = await teacher.context().newPage();
    await resultsPage.goto(fixture.base + '/admin/pupil.php?id=one');
    const results = resultsPage.locator('#trail-results');
    const oldVersion = results.getByRole('row').filter({hasText:sample.title});
    assert.equal(await oldVersion.getByText('Klar',{exact:true}).count(),1);
    const summary = oldVersion.locator('summary');
    const answers = oldVersion.locator('.wrong-list');
    assert.equal(await summary.textContent(),'1 fråga blev fel');
    assert.equal(await answers.isVisible(),false);
    await summary.press('Enter');
    assert.equal(await answers.isVisible(),true);
    assert.match(await answers.textContent(),/Vilken kraftarm kräver mindre kraft\?/);
    assert.equal((await answers.textContent()).match(/Eleven svarade: Den kortare/g).length,3);
    assert.match(await answers.textContent(),/Rätt svar: Den längre/);
    await summary.press('Space');
    assert.equal(await answers.isVisible(),false);
    const archivedResult = results.getByRole('row').filter({hasText:extended.title});
    await archivedResult.locator('summary').click();
    assert.equal((await archivedResult.locator('.wrong-list').textContent()).match(/slutrepetition/g).length,4);
    const trailTitleSort = results.getByRole('button',{name:'Lärstig',exact:true});
    await trailTitleSort.click();
    assert.deepEqual(await results.locator('tbody tr td:first-child').allTextContents(),[sample.title, extended.title]);
    await trailTitleSort.click();
    assert.deepEqual(await results.locator('tbody tr td:first-child').allTextContents(),[extended.title, sample.title]);
    const trailErrorsSort = results.getByRole('button',{name:'Felsvar',exact:true});
    await trailErrorsSort.click();
    assert.equal(await trailErrorsSort.locator('..').getAttribute('aria-sort'),'descending');
    assert.equal(await archivedResult.locator('td:last-child').getAttribute('data-sort-value'),'1');
    assert.equal(await archivedResult.locator('.wrong-list').isVisible(),true);
    await results.screenshot({path:shot('larstig-pupil-results.png')});
    await resultsPage.goto(fixture.base + '/admin/pupil.php?id=two');
    await results.getByText('Inga sparade svar ännu.').waitFor();
    assert.equal(await results.locator('details').count(),0);
    assert.equal(await results.getByText(extended.title).count(),0);
    await advance(second);
    await advance(second,'Den längre');
    await resultsPage.reload();
    await results.getByText('Inga felsvar.',{exact:true}).waitFor();
    assert.equal(await results.locator('details').count(),0);
    await resultsPage.goto(fixture.base + '/admin/pupil.php?id=other');
    await resultsPage.getByRole('alert').getByText('Eleven hittades inte.').waitFor();
    assert.equal(await results.count(),0);
    await resultsPage.close();

    await advance(teacher,'Återställ till biblioteket');
    assert.equal(await teacher.getByRole('link',{name:'Elevlänk'}).count(),0);

    const mcpToken = async scope => {
        await teacher.goto(fixture.base + '/admin/ai.php');
        await teacher.getByLabel('Namn på kopplingen').fill('Synthetic ' + scope);
        await teacher.locator('select[name=scope]').selectOption(scope);
        await teacher.getByLabel('Tillåt innehållsändringar').check();
        await advance(teacher,'Skapa nyckel');
        return teacher.locator('code.secret').textContent();
    };
    const quizKey = await mcpToken('quiz');
    const trailKey = await mcpToken('larstig');
    const teacherKey = await mcpToken('teacher');
    async function rpc(key,method,params = {}) {
        const response = await teacher.request.post(fixture.base + '/api/mcp.php',{
            headers:{Authorization:'Bearer '+key},
            data:{jsonrpc:'2.0',id:1,method,params}
        });
        assert.equal(response.status(),200);
        return (await response.json()).result;
    }
    const names = async key => (await rpc(key,'tools/list')).tools.map(tool=>tool.name);
    assert.deepEqual((await names(trailKey)).sort(),['larstig_create','larstig_get','larstig_list','larstig_schema','larstig_update','larstig_upload_image','larstig_validate']);
    assert.equal((await names(quizKey)).some(name=>name.startsWith('larstig_')),false);
    assert.ok((await names(quizKey)).includes('quiz_update_tags'));
    assert.ok((await names(teacherKey)).includes('larstig_change_status'));
    assert.ok((await names(teacherKey)).includes('classroom_followup'));
    assert.ok(!(await names(quizKey)).includes('classroom_followup'));
    assert.equal((await teacher.request.get(fixture.base + '/api/ai.php',{
        headers:{Authorization:'Bearer '+trailKey}
    })).status(),403);
    const call = (name,args) => rpc(trailKey,'tools/call',{name,arguments:args});
    const schema = (await call('larstig_schema',{})).structuredContent;
    assert.deepEqual(schema.supported_questions,['fact','glossary','sort','order','image_choice','image_hotspot']);
    assert.equal(schema.schema.properties.schemaVersion.const,1);
    const example = JSON.parse(fs.readFileSync(path.join(fixture.root,'docs/larstig/examples/havarmen.json'),'utf8'));
    const validated = (await call('larstig_validate',{document:example})).structuredContent;
    assert.equal(validated.valid,true);
    // 6.5: review warnings come with validation and never make it invalid.
    assert.ok(Array.isArray(validated.warnings));
    const noContract = (await call('larstig_validate',{document:{...example,draftNotes:undefined}})).structuredContent;
    assert.equal(noContract.valid,true);
    assert.ok(noContract.warnings.some(warning => warning.code === 'contract_missing'));
    assert.equal(schema.schema.properties.settings.properties.language.enum.join(),'sv,en,uk');
    // Uppläsningsspråket: svenska utan fält, valfritt engelska eller ukrainska, inget annat.
    assert.equal((await call('larstig_validate',{document:{...example,settings:{language:'en'}}})).structuredContent.valid,true);
    for (const rejected of ['fi','sv-SE','']) {
        const answer = await call('larstig_validate',{document:{...example,settings:{language:rejected}}});
        assert.equal(answer.isError,true);
        assert.match(answer.content[0].text,/language/);
    }
    const base64 = fs.readFileSync(path.join(fixture.dir,'data/images',image)).toString('base64');
    const uploaded = (await call('larstig_upload_image',{base64})).structuredContent;
    assert.ok(fs.existsSync(path.join(fixture.dir,'data/images',uploaded.image)));
    const taggedQuiz = (await rpc(quizKey,'tools/call',{name:'quiz_get',arguments:{id:'q_fact'}})).structuredContent;
    const tagUpdate = await rpc(quizKey,'tools/call',{name:'quiz_update_tags',arguments:{
        id:taggedQuiz.id,revision:taggedQuiz.revision,request_id:'tag-synthetic-quiz',add:['MCP-test']
    }});
    assert.ok(tagUpdate.structuredContent.tags.split(', ').includes('MCP-test'));
    const created = (await call('larstig_create',{document:sample,request_id:'create-one'})).structuredContent;
    assert.equal(created.status,'draft');
    assert.deepEqual((await call('larstig_create',{document:sample,request_id:'create-one'})).structuredContent,created);
    assert.equal((await call('larstig_create',{document:{...sample,title:'Different'},request_id:'create-one'})).isError,true);
    const draft = (await call('larstig_get',{id:created.id})).structuredContent;
    assert.equal(draft.document.title,sample.title);
    const filteredTrails = (await call('larstig_list',{query:'HÄVARM',status:'draft',limit:1})).structuredContent;
    assert.equal(filteredTrails.trails[0].id,created.id);
    assert.equal(filteredTrails.trails[0].review_url,created.review_url);
    assert.equal(filteredTrails.trails[0].revision,created.revision);
    const pageOne = (await call('larstig_list',{limit:1})).structuredContent;
    assert.equal(pageOne.has_more,true);
    const pageTwo = (await call('larstig_list',{limit:1,offset:pageOne.next_offset})).structuredContent;
    assert.notEqual(pageOne.trails[0].id,pageTwo.trails[0].id);
    const updated = (await call('larstig_update',{id:created.id,revision:created.revision,
        document:{...sample,title:'Nytt utkast via MCP'},request_id:'update-one'})).structuredContent;
    assert.notEqual(updated.revision,created.revision);
    assert.equal((await call('larstig_update',{id:created.id,revision:created.revision,
        document:sample,request_id:'update-two'})).isError,true);
    assert.equal((await call('quiz_publish',{id:created.id})).isError,true);
    const teacherCall = (name,args) => rpc(teacherKey,'tools/call',{name,arguments:args});
    const publish = {action:'publish',id:created.id,state_revision:updated.state_revision,approved:true,request_id:'publish-one'};
    // Nyckeln utan läraråtkomst spärrar fortfarande. Genomgången som elev gör
    // det inte: approved är lärarens bekräftelse, också här (D30).
    assert.equal((await call('larstig_change_status',publish)).isError,true);
    assert.equal((await teacherCall('larstig_get',{id:created.id})).structuredContent.review_completed,false);
    const publishedByMcp = (await teacherCall('larstig_change_status',publish)).structuredContent;
    assert.ok(publishedByMcp.student_url);
    await teacher.goto(fixture.base+'/admin/larstig.php?id='+created.id);
    await preview(teacher);
    assert.equal((await teacherCall('larstig_get',{id:created.id})).structuredContent.review_completed,true);
    assert.equal(php([...phpOptions,'-r','echo (new PDO("sqlite:".$argv[1]))->query("PRAGMA user_version")->fetchColumn();',
        path.join(dbDir,'larstig.sqlite3')]),'3','Review receipts broke rollback compatibility.');
    assert.deepEqual((await teacherCall('larstig_change_status',publish)).structuredContent,publishedByMcp);
    const assignArgs = {id:created.id,class_id:'class',request_id:'trail-mcp-assign',approved:true};
    assert.equal((await teacherCall('larstig_assign',{...assignArgs,approved:false})).isError,true);
    const assignment = (await teacherCall('larstig_assign',assignArgs)).structuredContent;
    assert.equal(assignment.recipients,1);
    const mcpFollowup = (await teacherCall('classroom_followup',{assignment_id:assignment.assignment_id})).structuredContent;
    assert.equal(mcpFollowup.rows[0].student_id,'one');
    assert.equal((await teacherCall('larstig_change_status',{...publish,action:'archive',request_id:'archive-old'})).isError,true);
    const archived = (await teacherCall('larstig_change_status',{...publish,action:'archive',request_id:'archive-mcp',
        state_revision:publishedByMcp.state_revision})).structuredContent;
    assert.equal(archived.status,'archived');
    const restoredByMcp = (await teacherCall('larstig_change_status',{...publish,action:'restore',request_id:'restore-mcp',
        state_revision:archived.state_revision})).structuredContent;
    // Arkivering rör inte publiceringen, så lärstigen är publicerad igen efter återställning.
    assert.equal(restoredByMcp.status,'published');
    const prepareCards = {action:'create_pupils',class_id:'empty',names:['MCP Testelev'],request_id:'mcp-card-test'};
    const handoff = (await teacherCall('classroom_prepare_login_cards',prepareCards)).structuredContent;
    assert.ok(!JSON.stringify(handoff).includes('MCP Testelev'));
    const cardUrl = new URL(handoff.review_url);
    await teacher.goto(fixture.base+cardUrl.pathname.replace('/quiz-app','')+cardUrl.search);
    await teacher.getByText('MCP Testelev',{exact:true}).waitFor();
    await teacher.screenshot({path:shot('mcp-card-handoff.png')});
    await advance(teacher,'Skapa elevkonton');
    await teacher.getByRole('link',{name:'Visa och skriv ut nya inloggningskort'}).click();
    await teacher.getByRole('heading',{name:'MCP Testelev'}).waitFor();
    assert.match(await teacher.getByText(/^PIN:/).textContent(),/PIN: \d{4}/);
    assert.equal((await teacherCall('classroom_prepare_login_cards',prepareCards)).structuredContent.completed,true);
    const types = structuredClone(sample);
    const secondImage = 'ai_'+'d'.repeat(32)+'.png';
    fs.copyFileSync(path.join(fixture.dir,'data/images',image),path.join(fixture.dir,'data/images',secondImage));
    fs.writeFileSync(path.join(fixture.dir,'data/ai-images.json'),
        JSON.stringify({[image]:{teacher_id:'t1'},[secondImage]:{teacher_id:'t1'}}));
    const quizSource = (await rpc(quizKey,'tools/call',{name:'quiz_get',arguments:{id:'q_fact'}})).structuredContent;
    const question = (id, quizType, item) => ({id,type:'question',source:{kind:'inline',quizType,item}});
    types.title = 'Delade frågetyper';
    types.moments[1].blocks = [
        {id:'snapshot',type:'question',source:{kind:'quiz_item',quizId:'q_fact',revision:quizSource.revision,itemIndex:0}},
        {id:'sort-film',type:'video',title:'Kort demonstration',instruction:'Titta på kanten.',
            resource:{kind:'link',url:'https://example.invalid/synthetic-movie.mp4'}},
        question('sort','sort',{question:'Sortera delarna.',fields:[{id:'pivot',title:'Stödpunkt',text:'Där hävarmen vilar.'}],
            objects:[{id:'wheel',text:'Hjulaxeln',field:'pivot'},{id:'grip',text:'Handtag',field:null}]}),
        question('sortall','sort',{question:'Sortera alla delarna.',fields:[{id:'pivot',title:'Stödpunkt',text:'Där hävarmen vilar.'},
            {id:'load',title:'Last',text:'Det som lyfts.'}],
            objects:[{id:'axle',text:'Axeln',field:'pivot'},{id:'stone',text:'Stenen',field:'load'}]}),
        question('order','order',{question:'Lägg dem i ordning.',objects:[{id:'start',text:'Först'},{id:'end',text:'Sist'}]}),
        question('pictures','image_choice',{question:'Välj bilden som stämmer.',choices:[
            {id:'a',image:{file:image,alt:'Stödpunkten'},correct:true},
            {id:'b',image:{file:secondImage,alt:'Handtaget'},correct:false}]}),
        question('gloss','glossary',{sentence:'Le chat dort.',word:'chat',translation:'Katt',wrong_options:['Hund']}),
        question('three','fact',{concept:'Vilken arm kräver minst kraft?',description:'Den längsta',
            wrong_options:['Den kortaste','Lika mycket']})
    ];
    const authored = (await call('larstig_create',{document:types,request_id:'question-types'})).structuredContent;
    const snapshot = (await call('larstig_get',{id:authored.id})).structuredContent.document.moments[1].blocks[0].source;
    assert.equal(snapshot.kind,'inline');
    assert.equal(snapshot.item.concept,'Fotosyntes');
    const formattedAnswers = JSON.parse(php([...phpOptions, '-r', `
        require "config.php";
        require "includes/larstig-results.php";
        $draft = json_decode(trailGet(trailDb(), $argv[1], "t1")["draft"], true);
        $blocks = array_column(trailBlocks($draft), null, "id");
        $gloss = $blocks["gloss"];
        $hotspot = ["source"=>["quizType"=>"image_hotspot","item"=>[
            "image"=>$blocks["pictures"]["source"]["item"]["choices"][0]["image"],
            "areas"=>[
                ["id"=>"a","shape"=>"ellipse","x"=>100,"y"=>200,"width"=>300,"height"=>400],
                ["id"=>"b","shape"=>"polygon","x"=>500,"y"=>200,"width"=>300,"height"=>400,"points"=>[[10,20],[900,20],[420,890]]]
            ],
            "correctAreaId"=>"a"
        ]]];
        echo json_encode([
            trailResultAnswerHtml($blocks["sort"], json_encode([["wheel",null],["grip","pivot"]])),
            trailResultAnswerHtml($blocks["order"], json_encode(["end","start"])),
            trailResultAnswerHtml($blocks["order"], "[]"),
            trailResultAnswerHtml($blocks["pictures"], json_encode(["b"])),
            trailResultAnswerHtml($blocks["pictures"], null),
            trailResultAnswerHtml($gloss, array_search("Hund",trailOptions($gloss),true)),
            trailResultAnswerHtml($hotspot, "b"),
            trailResultAnswerHtml($hotspot, null),
        ]);
    `, authored.id], {cwd: fixture.dir, env: {...process.env,LARSTIG_DATA_DIR:dbDir}}));
    assert.deepEqual(formattedAnswers.slice(0,3),[
        'Hjulaxeln → Utanför fälten · Handtag → Stödpunkt', 'Sist → Först', 'Inga objekt placerades.'
    ]);
    assert.match(formattedAnswers[3], /alt="Handtaget"/);
    assert.match(formattedAnswers[4], /alt="Stödpunkten"/);
    assert.equal(formattedAnswers[5], 'Hund');
    assert.match(formattedAnswers[6], /^Område B .*<svg x="500".*<polygon points="10,20 900,20 420,890"/);
    assert.match(formattedAnswers[7], /^Område A .*<svg x="100".*<ellipse /);
    // Elevens innehåll märks med lärstigens språk; gränssnittet runt det är svenskt.
    const english = (await call('larstig_create',{document:{...types,title:'A simple lever',
        settings:{...(types.settings ?? {}),language:'en'}},request_id:'english-trail'})).structuredContent;
    await teacher.goto(fixture.base + '/play/larstig.php?id='+english.id+'&preview=1');
    assert.deepEqual(await teacher.evaluate(() => {
        const card = document.querySelector('.ls-card');
        return {lang: card.lang, speak: card.dataset.speakLang, page: document.documentElement.lang,
            note: Boolean(document.getElementById('trail-voice-note'))};
    }),{lang:'en',speak:'en',page:'sv',note:true});
    await teacher.goto(fixture.base + '/play/larstig.php?id='+authored.id+'&preview=1');
    assert.deepEqual(await teacher.evaluate(() => {
        const card = document.querySelector('.ls-card');
        return {speak: card.dataset.speakLang, note: Boolean(document.getElementById('trail-voice-note'))};
    }),{speak:'sv',note:false});
    const previewNote = teacher.locator('.ls-opening-note p');
    const noteBounds = await previewNote.evaluate(element => {
        const range = document.createRange();
        range.selectNodeContents(element);
        const {left, top, height} = range.getClientRects()[0];
        const {right} = element.querySelector('strong').getBoundingClientRect();
        return {left, right, y: top + height / 2};
    });
    await teacher.mouse.move(noteBounds.left + 1, noteBounds.y);
    await teacher.mouse.down();
    await teacher.mouse.move(noteBounds.right - 1, noteBounds.y, {steps: 8});
    await teacher.mouse.up();
    assert.match(await teacher.evaluate(() => getSelection().toString()), /med att läsa/);
    await teacher.screenshot({path:shot('larstig-selected-text.png')});
    const touchContext = await browser.newContext({
        hasTouch: true,
        viewport: {width: 390, height: 720},
        storageState: await teacher.context().storageState()
    });
    await touchContext.addInitScript(() => {
        window.spoken = [];
        let speechAllowed = false;
        let fingerDown = false;
        document.addEventListener('touchstart', () => { fingerDown = true; }, {capture: true});
        document.addEventListener('touchend', () => { fingerDown = false; }, {capture: true});
        speechSynthesis.getVoices = () => [];
        speechSynthesis.cancel = () => {};
        speechSynthesis.speak = utterance => {
            if (utterance.volume === 0 && navigator.userActivation.isActive) speechAllowed = true;
            if (speechAllowed && fingerDown && utterance.text.trim()) window.spoken.push(utterance.text);
        };
    });
    const touchPreview = await touchContext.newPage();
    await touchPreview.goto(teacher.url());
    const touchInput = await touchContext.newCDPSession(touchPreview);
    async function holdWithFinger(locator, duration) {
        await locator.scrollIntoViewIfNeeded();
        const {x, y, width, height} = await locator.boundingBox();
        await touchInput.send('Input.dispatchTouchEvent', {
            type: 'touchStart', touchPoints: [{x: x + width / 2, y: y + height / 2}]
        });
        await touchPreview.waitForTimeout(duration);
    }
    const learningGoal = touchPreview.locator('.ls-goals li').first();
    const openingNote = touchPreview.locator('.ls-opening-note p');
    const goalText = await learningGoal.textContent();
    const noteText = await openingNote.textContent();
    const touchReadToggle = touchPreview.getByRole('button',{name:'Uppläsning',exact:true});
    await touchReadToggle.tap();
    await touchReadToggle.tap();
    const releaseFinger = () => touchInput.send('Input.dispatchTouchEvent', {type: 'touchEnd', touchPoints: []});
    await holdWithFinger(learningGoal, 400);
    await releaseFinger();
    assert.deepEqual(await touchPreview.evaluate(() => window.spoken), []);
    await holdWithFinger(learningGoal, 900);
    assert.deepEqual(await touchPreview.evaluate(() => window.spoken), [goalText]);
    await releaseFinger();
    await holdWithFinger(openingNote, 900);
    assert.deepEqual(await touchPreview.evaluate(() => window.spoken), [goalText, noteText]);
    await releaseFinger();
    await touchReadToggle.tap();
    assert.equal(await openingNote.evaluate(el => getComputedStyle(el).userSelect), 'text');
    await touchContext.close();
    await advance(teacher);
    await advance(teacher,'Växter gör socker av ljus');
    await advance(teacher);
    await advance(teacher);
    const movie = await teacher.locator('.ls-film video').elementHandle();
    assert.equal(await teacher.locator('#trail-form').evaluate(form =>
        Boolean(form.previousElementSibling.querySelector('video'))),true);
    const sortProjection = JSON.parse(await teacher.locator('#trail-question').textContent());
    assert.equal(sortProjection.objects.some(object => 'field' in object),false);
    await teacher.setViewportSize({width:390,height:540});
    await teacher.evaluate(() => {
        window.spoken = [];
        window.speechSynthesis.speak = utterance => {
            if (utterance.text.trim()) window.spoken.push(utterance.text);
        };
    });
    const readToggle = teacher.getByRole('button',{name:'Uppläsning',exact:true});
    assert.equal(await readToggle.getAttribute('aria-pressed'),'true');
    await readToggle.click();
    assert.equal(await readToggle.getAttribute('aria-pressed'),'false');
    assert.equal(await readToggle.locator('.ls-sound-off').isVisible(),true);
    const prompt = teacher.getByRole('heading',{name:'Sortera delarna.'});
    async function holdText(locator) {
        await locator.scrollIntoViewIfNeeded();
        const box = await locator.boundingBox();
        await teacher.mouse.move(box.x + 8, box.y + 8);
        await teacher.mouse.down();
        // Include the hold threshold and the voice initialization delay.
        await teacher.waitForTimeout(1450);
        await teacher.mouse.up();
    }
    await holdText(prompt);
    await holdText(teacher.getByRole('button',{name:'Hjulaxeln'}));
    assert.deepEqual(await teacher.evaluate(() => window.spoken),[]);
    await readToggle.click();
    assert.equal(await readToggle.getAttribute('aria-pressed'),'true');
    assert.equal(await readToggle.locator('.ls-sound-on').isVisible(),true);
    await teacher.screenshot({path:shot('larstig-read-toggle.png'),fullPage:false});
    await holdText(prompt);
    await holdText(teacher.getByRole('button',{name:'Hjulaxeln'}));
    await holdText(teacher.getByRole('heading',{name:'Stödpunkt',exact:true}));
    assert.deepEqual(await teacher.evaluate(() => window.spoken),['Sortera delarna.','Hjulaxeln','Stödpunkt']);
    assert.equal(await teacher.getByRole('button',{name:'Hjulaxeln'}).getAttribute('aria-pressed'),'false');
    // One object belongs outside every field, so an unfinished board is graded rather than counted.
    assert.equal(JSON.parse(await teacher.locator('#trail-question').textContent()).placeAll,false);
    // Authored line breaks in a question (numbered examples) stay visible.
    assert.equal(await teacher.locator('.ls-question-prompt').evaluate(node => getComputedStyle(node).whiteSpace),'pre-line');
    const check = teacher.getByRole('button',{name:'Kontrollera svaret'});
    await check.scrollIntoViewIfNeeded();
    const beforeAnswer = await teacher.evaluate(() => scrollY);
    await advance(teacher,'Kontrollera svaret');
    await teacher.getByText('1 av 2 rätt placerade.').waitFor();
    // Grönt och rött per föremål. Inget flyttas och facit finns inte i sidan
    // så länge ett försök återstår.
    assert.deepEqual(await teacher.evaluate(() => [...document.querySelectorAll('.sort-object')]
        .map(object => object.classList.contains('correct') ? 'correct' :
            object.classList.contains('wrong') ? 'wrong' : 'none').sort()),['correct','wrong']);
    assert.equal(await teacher.locator('.sort-object.revealed').count(),0);
    assert.ok(!(await teacher.locator('#trail-question').textContent()).includes('rightPlacements'),
        'The page carried the right placement while a retry was left.');
    assert.ok(beforeAnswer > 0);
    assert.equal(await teacher.evaluate(() => scrollY),beforeAnswer);
    assert.equal(await movie.evaluate(video => video === document.querySelector('.ls-film video')),true);
    await advance(teacher,'Försök igen');
    await teacher.getByRole('button',{name:'Hjulaxeln'}).press('Enter');
    await teacher.locator('[data-field=pivot]').press('Enter');
    await advance(teacher,'Kontrollera svaret');
    await teacher.getByText('2 av 2 rätt placerade.').waitFor();
    await advance(teacher);
    // Every object belongs in a field: an unfinished board is counted, not graded.
    assert.equal(JSON.parse(await teacher.locator('#trail-question').textContent()).placeAll,true);
    const sortStatus = teacher.locator('#trail-sort-status');
    assert.equal(await sortStatus.isVisible(),false);
    await teacher.getByRole('button',{name:'Kontrollera svaret'}).click();
    await sortStatus.getByText('2 föremål ligger kvar. Flytta dem till fälten.').waitFor();
    await teacher.getByRole('button',{name:'Axeln'}).press('Enter');
    await teacher.locator('[data-field=pivot]').press('Enter');
    await teacher.getByRole('button',{name:'Kontrollera svaret'}).click();
    await sortStatus.getByText('Ett föremål ligger kvar. Flytta det till ett fält.').waitFor();
    assert.equal(await teacher.locator('#trail-feedback').count(),0);
    await teacher.getByRole('button',{name:'Stenen'}).press('Enter');
    await teacher.locator('[data-field=load]').press('Enter');
    await advance(teacher,'Kontrollera svaret');
    await teacher.getByText('2 av 2 rätt placerade.').waitFor();
    await advance(teacher);
    const orderProjection = JSON.parse(await teacher.locator('#trail-question').textContent());
    assert.deepEqual(orderProjection.objects.map(object=>object.id),['end','start']);
    await teacher.getByRole('button',{name:'Sist',exact:true}).press('Enter');
    await teacher.getByLabel('Ordning',{exact:true}).press('Enter');
    await advance(teacher,'Kontrollera svaret');
    await teacher.getByText('1 av 2 i rätt ordning.').waitFor();
    await advance(teacher,'Försök igen');
    for (const name of ['Först','Sist']) {
        await teacher.getByRole('button',{name,exact:true}).press('Enter');
        await teacher.getByLabel('Ordning',{exact:true}).press('Enter');
    }
    await advance(teacher,'Kontrollera svaret');
    await teacher.getByText('2 av 2 i rätt ordning.').waitFor();
    await advance(teacher);
    const pictureProjection = JSON.parse(await teacher.locator('#trail-question').textContent());
    assert.equal(pictureProjection.choices.some(choice=>'correct' in choice),false);
    await advance(teacher,'Bild 2: Handtaget');
    await teacher.getByText('0 rätt valda, 1 fel valda och 1 missade.').waitFor();
    await advance(teacher,'Försök igen');
    await advance(teacher,'Bild 1: Stödpunkten');
    await teacher.getByText('1 rätt valda, 0 fel valda och 0 missade.').waitFor();
    await advance(teacher);
    // Två alternativ svarar på klicket, som förr.
    assert.equal(await teacher.locator('#trail-answer:not([hidden])').count(),0);
    await advance(teacher,'Katt');
    await teacher.getByText('Rätt svar',{exact:true}).waitFor();
    await advance(teacher);
    // Tre alternativ: klicket markerar bara, och Svara skickar svaret.
    const answerButton = teacher.getByRole('button',{name:'Svara',exact:true});
    await answerButton.waitFor();
    assert.equal(await answerButton.isDisabled(),true,'Svara was offered before anything was picked.');
    await teacher.getByRole('button',{name:'Den kortaste',exact:true}).click();
    assert.equal(await teacher.locator('#trail-feedback').count(),0,'The click graded the question by itself.');
    assert.equal(await answerButton.isDisabled(),false);
    await advance(teacher,'Svara');
    await teacher.getByText('Tänk efter',{exact:true}).waitFor();
    await advance(teacher,'Försök igen');
    await teacher.getByRole('button',{name:'Lika mycket',exact:true}).click();
    await advance(teacher,'Svara');
    assert.equal(await teacher.locator('#trail-choice .answer-correct-glow').count(),0,
        'The right answer was shown while a retry was left.');
    await advance(teacher,'Försök igen');
    await teacher.getByRole('button',{name:'Den kortaste',exact:true}).click();
    await advance(teacher,'Svara');
    // Sista försöket: nu visas rätt svar, och frågan tas med i slutrepetitionen.
    await teacher.locator('#trail-choice .answer-correct-glow').waitFor();
    assert.equal(await teacher.locator('#trail-choice .answer-correct-glow').textContent(),'Den längsta');
    await advance(teacher,'Fortsätt med frågan olöst');
    await advance(teacher,'Slutför');
    await teacher.getByText('Granskningen är registrerad.',{exact:false}).waitFor();
    await teacher.getByRole('link',{name:'Till utkastet',exact:true}).click();
    await teacher.getByRole('region',{name:'Redigera utkast'}).waitFor();
    assert.equal(await teacher.getByLabel('Lärstig som JSON').isVisible(),false);
    const editor = teacher.locator('#trail-fields');
    await teacher.getByRole('button',{name:'Inställningar',exact:true}).click();
    const plan = editor.getByRole('region',{name:'Lärstigens planering'});
    const goal = plan.getByLabel('Lektionsmål, ett per rad');
    await goal.fill('Följ kraften genom hävarmen.');
    assert.equal(await plan.getByLabel('Titel',{exact:true}).isVisible(),true);
    assert.equal(await plan.getByLabel('Målgrupp').isVisible(),true);
    // Användningen styr ordet för målen i redigeraren och sparas i inställningarna.
    const trailUse = plan.getByLabel(/^Användning/);
    assert.equal(await trailUse.inputValue(),'');
    await trailUse.selectOption('homework');
    assert.equal(JSON.parse(await teacher.evaluate(() => document.getElementById('document').value)).settings.use,'homework');
    await plan.getByLabel('Lärmål, ett per rad').waitFor();
    await trailUse.selectOption('');
    assert.equal(JSON.parse(await teacher.evaluate(() => document.getElementById('document').value)).settings.use,undefined);
    await plan.getByLabel('Lektionsmål, ett per rad').waitFor();

    // Läraren kan ändra uppläsningsspråket, och svenska gäller för en lärstig utan val.
    const spokenLanguage = plan.getByLabel('Uppläsningsspråk');
    assert.equal(await spokenLanguage.inputValue(),'sv');
    await spokenLanguage.selectOption('uk');
    assert.equal(JSON.parse(await teacher.evaluate(() => document.getElementById('document').value)).settings.language,'uk');
    await spokenLanguage.selectOption('sv');
    assert.equal(await plan.evaluate(node => node.nextElementSibling.classList.contains('trail-sidebar')),true);
    await editor.getByRole('group',{name:'Introduktion'}).getByLabel('Text',{exact:true}).fill('Läs det här först.');
    // Alla moment står framme samtidigt: momentlistan flyttar markeringen, den byter inte ut ytan.
    const active = editor.locator('.trail-module.is-active');
    await editor.getByRole('button',{name:'Längre kraftarm',exact:true}).click();
    assert.equal(await editor.getByRole('group',{name:'Introduktion'}).count(),1);
    assert.equal(await active.count(),1);
    assert.equal(await active.getByLabel('Momentets titel').inputValue(),'Längre kraftarm');
    await editor.getByRole('button',{name:'Förbered dig',exact:true}).click();
    assert.equal(await active.getByLabel('Momentets titel').inputValue(),'Förbered dig');
    assert.equal(await editor.getByRole('group',{name:'Introduktion'}).getByLabel('Text',{exact:true}).inputValue(),'Läs det här först.');
    await editor.getByRole('button',{name:'Längre kraftarm',exact:true}).click();
    await teacher.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    await teacher.getByRole('status').getByText('Spara utkastet för att förhandsgranska dina ändringar.').waitFor();
    await teacher.setViewportSize({width:1024,height:768});
    await teacher.screenshot({path:shot('larstig-teacher-ipad.png'),fullPage:false});
    await teacher.setViewportSize({width:390,height:540});
    await active.getByLabel('Fråga',{exact:true}).nth(0).fill('Hur får växten energi?');
    await active.getByLabel('Rätt svar',{exact:true}).first().fill('Från ljus');
    await active.getByLabel('Kategorinamn').first().fill('Axel');
    await active.getByRole('group',{name:'Position 1'}).getByRole('button',{name:'Flytta ned'}).click();
    const images = active.getByRole('group',{name:/Svarsalternativ/});
    await images.nth(1).getByLabel('Rätt alternativ').check();
    await images.nth(0).getByLabel('Rätt alternativ').uncheck();
    await editor.locator('.trail-sidebar .trail-add-menu > summary').click();
    await editor.getByRole('button',{name:'Moment: Läs',exact:true}).click();
    const added = active;
    await added.getByLabel('Momentets titel').fill('Extra övning');
    await added.getByLabel('Text',{exact:true}).fill('Läs en gång till.');
    await editor.locator('.trail-sidebar .trail-add-menu > summary').click();
    await editor.getByRole('button',{name:'Bildfråga',exact:true}).click();
    await added.getByLabel('Fråga',{exact:true}).fill('Vilken bild visar stödpunkten?');
    const addedPictures = added.getByRole('group',{name:/Svarsalternativ/});
    await addedPictures.nth(0).getByLabel('Välj bild').selectOption(image);
    await addedPictures.nth(0).getByLabel('Alternativtext').fill('Stödpunkt');
    await addedPictures.nth(1).getByLabel('Välj bild').selectOption(secondImage);
    await addedPictures.nth(1).getByLabel('Alternativtext').fill('Handtag');
    await editor.locator('.trail-sidebar .trail-add-menu > summary').click();
    await editor.getByRole('button',{name:'Bildfråga',exact:true}).click();
    teacher.once('dialog', dialog => dialog.accept());
    await added.getByRole('button',{name:'Ta bort fråga'}).last().click();
    await editor.locator('.trail-sidebar .trail-add-menu > summary').click();
    await editor.getByRole('button',{name:'Moment: Läs',exact:true}).click();
    const removable = active;
    await removable.getByLabel('Momentets titel').fill('Ta bort detta moment');
    teacher.once('dialog', dialog => dialog.accept());
    await removable.getByRole('button',{name:'Ta bort moment'}).click();
    await teacher.screenshot({path:shot('larstig-teacher-editor.png'),fullPage:false});
    await advance(teacher,'Spara utkast');
    const changed = (await call('larstig_get',{id:authored.id})).structuredContent.document;
    assert.equal(changed.moments[0].blocks[0].body,'Läs det här först.');
    assert.deepEqual(changed.learningGoals,['Följ kraften genom hävarmen.']);
    assert.equal(changed.moments[1].blocks[0].source.item.description,'Från ljus');
    assert.equal(changed.moments[1].blocks[2].source.item.fields[0].title,'Axel');
    assert.deepEqual(changed.moments[1].blocks[4].source.item.objects.map(o=>o.id),['end','start']);
    assert.deepEqual(changed.moments[1].blocks[5].source.item.choices.map(c=>c.correct),[false,true]);
    assert.equal(changed.moments.length,4);
    assert.equal(changed.moments[2].title,'Extra övning');
    assert.equal(changed.moments[2].blocks.length,2);
    assert.equal(changed.moments[2].blocks[1].source.item.choices[0].image.file,image);
    await teacher.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    await teacher.getByText('Läs det här först.').waitFor();
    await advance(teacher);
    await teacher.getByRole('heading',{name:'Hur får växten energi?'}).waitFor();
    assert.equal(await teacher.getByRole('button',{name:'Från ljus'}).count(),1);

    await teacher.goto(fixture.base+'/admin/larstig.php?new=1&library=1');
    const discard = teacher.getByRole('link',{name:'Kasta utkast'});
    teacher.once('dialog', dialog => dialog.dismiss());
    await discard.click();
    assert.equal(await teacher.getByRole('heading',{name:'Ny lärstig'}).isVisible(),true);
    teacher.once('dialog', dialog => dialog.accept());
    await discard.click();
    await teacher.waitForURL('**/admin/dashboard.php');

    const listDelete = {document:{...sample,title:'Radering från innehåll'},request_id:'delete-library'};
    const listed = (await call('larstig_create',listDelete)).structuredContent;
    await teacher.goto(fixture.base+'/admin/dashboard.php?kind=trail');
    await teacher.locator('#search-input').fill('Radering från innehåll');
    const listedRow = teacher.locator('[data-content="trail:'+listed.id+'"]');
    await listedRow.getByLabel('Fler åtgärder för Radering från innehåll').click();
    const deleteInLibrary = listedRow.getByRole('button',{name:'Radera lärstigen'});
    await deleteInLibrary.scrollIntoViewIfNeeded();
    await teacher.screenshot({path:shot('larstig-delete-library.png')});
    teacher.once('dialog', async dialog => {
        assert.match(dialog.message(),/Radera ”Radering från innehåll” permanent/);
        await dialog.dismiss();
    });
    await deleteInLibrary.click();
    assert.equal(await listedRow.isVisible(),true);
    teacher.once('dialog', dialog => dialog.accept());
    await advance(teacher,'Radera lärstigen');
    await teacher.getByRole('status').getByText('Lärstigen har raderats.').waitFor();
    assert.equal(new URL(teacher.url()).searchParams.get('q'),'Radering från innehåll');
    assert.equal(await listedRow.count(),0);
    assert.equal((await call('larstig_create',listDelete)).isError,true);

    const dedicated = (await call('larstig_create',{
        document:{...sample,title:'Radering från lärstigslistan'},request_id:'delete-list'
    })).structuredContent;
    await teacher.goto(fixture.base+'/admin/larstig.php?q=Radering');
    const deleteInList = teacher.locator('.trail-list-row').filter({
        has:teacher.getByRole('link',{name:'Radering från lärstigslistan',exact:true})
    }).getByRole('button',{name:'Radera lärstigen'});
    teacher.once('dialog', dialog => dialog.accept());
    await deleteInList.click();
    await teacher.getByRole('status').getByText('Lärstigen har raderats.').waitFor();
    assert.equal(new URL(teacher.url()).searchParams.get('q'),'Radering');
    assert.equal((await call('larstig_get',{id:dedicated.id})).isError,true);

    const editorDelete = (await call('larstig_create',{
        document:{...sample,title:'Radering från redigeraren'},request_id:'delete-editor'
    })).structuredContent;
    await teacher.goto(fixture.base+'/admin/larstig.php?id='+editorDelete.id);
    await preview(teacher);
    await advance(teacher,'Publicera granskad version');
    const editorDeleteForm = teacher.locator('[data-trail-delete-form]');
    const deleteCsrf = await editorDeleteForm.locator('[name=csrf_token]').inputValue();
    const deleteData = {action:'delete',confirmed:'1',csrf_token:deleteCsrf,revision:editorDelete.revision};
    assert.equal((await teacher.request.post(teacher.url(),{form:{...deleteData,confirmed:''}})).status(),400);
    assert.equal((await teacher.request.post(teacher.url(),{form:{...deleteData,csrf_token:''}})).status(),403);
    assert.equal((await teacher.request.post(teacher.url(),{form:{...deleteData,revision:'old'}})).status(),409);
    const otherTeacher = await browser.newPage();
    await loginTeacher(otherTeacher,'new-colleague','colleague-password');
    const otherCsrf = await otherTeacher.locator('input[name=csrf_token]').first().inputValue();
    assert.equal((await otherTeacher.request.post(teacher.url(),{form:{...deleteData,csrf_token:otherCsrf}})).status(),404);
    await otherTeacher.context().close();
    await teacher.reload();
    await teacher.getByRole('button',{name:'Radera lärstigen'}).scrollIntoViewIfNeeded();
    await teacher.screenshot({path:shot('larstig-delete-editor.png')});
    teacher.once('dialog', dialog => dialog.accept());
    await advance(teacher,'Radera lärstigen');
    await teacher.getByRole('status').getByText('Lärstigen har raderats.').waitFor();
    assert.equal((await call('larstig_get',{id:editorDelete.id})).isError,true);

    await teacher.goto(fixture.base+'/admin/larstig.php?id='+id);
    const pupilWork = rows();
    teacher.once('dialog', dialog => dialog.accept());
    await advance(teacher,'Radera lärstigen');
    await teacher.getByRole('alert').getByText(/elever har startat lärstigen/).waitFor();
    assert.deepEqual(rows(),pupilWork);
    assert.equal((await call('larstig_get',{id})).structuredContent.id,id);

    const purposePage = await browser.newPage({viewport:{width:1024,height:768}});
    await loginTeacher(purposePage, 'fixture', 'pw');
    await purposePage.goto(fixture.base+'/admin/larstig.php?new=1');
    const purposeDraft = structuredClone(sample);
    purposeDraft.title = 'Hävarmar i vardagen';
    await saveDraft(purposePage, purposeDraft);
    const addToPurpose = async name => {
        await purposePage.locator('.trail-sidebar .trail-add-menu > summary').click();
        await purposePage.getByRole('button',{name,exact:true}).click();
    };
    await addToPurpose('Sida: Varför lära sig det här?');
    // Alla moment står framme, så fälten söks inom den modul som är vald.
    const purposeModule = purposePage.locator('.trail-module.is-active');
    await purposeModule.getByLabel('Text',{exact:true}).fill(
        'Med en hävarm kan du lyfta något tungt med mindre kraft.\n\nTänk dig att du vill lyfta en sten. Med en lång bräda behöver du trycka mindre hårt än med en kort.');
    await addToPurpose('Bild');
    await purposeModule.getByLabel('Välj bild').selectOption(image);
    await purposeModule.getByLabel('Alternativtext',{exact:true}).last().fill('En bräda ligger på ett stöd.');
    await addToPurpose('Film');
    await purposeModule.getByLabel('Filmens titel').fill('Lyft en sten med en bräda');
    await purposeModule.getByLabel('Instruktion',{exact:true}).fill('Titta på var handen trycker på brädan.');
    await purposeModule.getByRole('textbox',{name:'Filmlänk',exact:true}).fill(driveFilm);
    // The module is named by the question; the heading the pupil reads answers it.
    await purposeModule.getByLabel(/^Rubrik eleven ser/).fill('Varför orkar du lyfta stenen med en planka?');
    await advance(purposePage, 'Spara utkast');
    const storedPurpose = JSON.parse(await purposePage.locator('#document').inputValue());
    assert.equal(storedPurpose.moments[0].title,'Varför orkar du lyfta stenen med en planka?');
    assert.deepEqual(storedPurpose.moments[0].blocks.map(block=>block.type),['text','image','video']);
    assert.equal(storedPurpose.moments[1].blocks[0].type,'introduction');

    await purposePage.context().route('https://drive.google.com/file/d/synthetic-film_1/**', route =>
        route.fulfill({contentType:'text/html',body:'<p>Syntetisk film</p>'}));
    await purposePage.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    const purposeCard = purposePage.locator('.ls-purpose-card');
    await purposeCard.getByRole('heading',{name:'Varför orkar du lyfta stenen med en planka?'}).waitFor();
    assert.equal(await purposeCard.getByRole('heading',{name:'Varför lära sig det här?'}).count(),0);
    assert.ok(await purposeCard.getByRole('img').evaluate(img=>img.complete && img.naturalWidth > 0));
    assert.match(await purposeCard.textContent(), /Med en hävarm kan du lyfta/);
    // Stegraden bär momentets egen titel; syftessidan har ingen vanlig titel och behåller typordet.
    assert.deepEqual(await purposePage.locator('.ls-step-name').allInnerTexts(),
        ['Syfte','Förbered dig','Längre kraftarm','Avsluta']);
    await purposePage.screenshot({path:shot('larstig-syfte-elev.png'),fullPage:true});
    await purposePage.setViewportSize({width:390,height:844});
    assert.ok(await purposeCard.evaluate(card=>card.scrollWidth <= card.clientWidth));
    await purposePage.screenshot({path:shot('larstig-syfte-mobil.png'),fullPage:true});
    await purposeCard.getByRole('button',{name:'Visa filmen'}).click();
    await purposePage.frameLocator('#trail-film-dialog iframe').getByText('Syntetisk film').waitFor();
    await purposePage.getByRole('button',{name:'Stäng'}).click();
    await advance(purposePage);
    await purposePage.getByRole('heading',{name:'Lektionsmål'}).waitFor();
    assert.equal(await purposePage.locator('.ls-film').count(),0);
    await purposePage.getByRole('link',{name:'Tillbaka'}).click();
    await purposeCard.waitFor();
    await purposePage.getByRole('link',{name:'Till utkastet',exact:true}).click();

    // A media-only page also advances in a single step and keeps the optional page removable.
    const filmOnly = storedPurpose.moments[0].blocks[2];
    storedPurpose.moments[0].blocks = [filmOnly];
    await saveDraft(purposePage, storedPurpose);
    await purposePage.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    await purposeCard.getByRole('button',{name:'Visa filmen'}).waitFor();
    await advance(purposePage);
    await purposePage.getByRole('heading',{name:'Lektionsmål'}).waitFor();
    await purposePage.getByRole('link',{name:'Till utkastet',exact:true}).click();
    await purposePage.locator('.trail-order').getByRole('button',{name:/^Varför lära sig det här\?/}).click();
    purposePage.once('dialog', dialog=>dialog.accept());
    await purposePage.getByRole('button',{name:'Ta bort syftessidan'}).click();
    assert.equal(JSON.parse(await purposePage.locator('#document').inputValue()).moments[0].label,'prepare');
    await purposePage.close();

    {
    const explicit = structuredClone(sample);
    const requestQuestion = explicit.moments[1].blocks[1];
    requestQuestion.supportMode = 'on_request';
    requestQuestion.correctFeedback = 'Det är lättare att vrida lasten när du håller längre från stödpunkten.';
    const inlineQuestion = {...requestQuestion,id:'q-inline',supportMode:'inline'};
    explicit.moments.splice(2,0,{id:'inline',label:'practice',title:'Med stöd på sidan',blocks:[inlineQuestion]});
    explicit.moments.at(-1).blocks[0].afterCompletion = 'Lämna pennan i lådan.';
    const invalid = structuredClone(explicit);
    delete invalid.moments[1].blocks[1].supportTextBlockId;
    assert.equal((await call('larstig_validate',{document:invalid})).isError,true);
    const explicitDraft = (await call('larstig_create',{document:explicit,request_id:'explicit-support'})).structuredContent;
    const supportPage = await browser.newPage({viewport:{width:1024,height:768}});
    await loginTeacher(supportPage,'fixture','pw');
    await supportPage.goto(fixture.base+'/admin/larstig.php?id='+explicitDraft.id);
    await supportPage.locator('[data-moment-id="read"]').click();
    const supportMode = supportPage.locator('#moment-read').getByLabel(/^Undervisningsstöd/);
    assert.equal(await supportMode.inputValue(),'on_request');
    await supportMode.selectOption('inline');
    await supportMode.selectOption('on_request');
    await advance(supportPage,'Spara utkast');
    const readBack = (await call('larstig_get',{id:explicitDraft.id})).structuredContent;
    assert.equal(readBack.document.moments[1].blocks[1].supportMode,'on_request');
    await supportPage.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    await advance(supportPage);
    const teaching = supportPage.getByText('Samma last kan lyftas med mindre kraft',{exact:false});
    assert.ok(await teaching.isVisible());
    await advance(supportPage);
    assert.equal(await teaching.isVisible(),false);
    await supportPage.getByRole('button',{name:'Visa stödtext',exact:true}).click();
    await teaching.waitFor({state:'visible'});
    await supportPage.getByRole('button',{name:'Tillbaka till frågan',exact:true}).click();
    assert.equal(await teaching.isVisible(),false);
    const actions = supportPage.locator('#trail-form .ls-nav');
    const beforeAnswer = await actions.boundingBox();
    await advance(supportPage,'Den längre');
    assert.equal((await actions.boundingBox()).y,beforeAnswer.y);
    const feedback = supportPage.locator('#trail-feedback');
    assert.ok((await feedback.boundingBox()).x > (await actions.boundingBox()).x);
    await supportPage.screenshot({path:shot('larstig-feedback-tablet.png')});
    await supportPage.setViewportSize({width:390,height:844});
    assert.ok((await feedback.boundingBox()).y > (await actions.boundingBox()).y);
    await supportPage.screenshot({path:shot('larstig-feedback-phone.png')});
    await advance(supportPage);
    assert.ok(await teaching.isVisible());
    assert.equal(await supportPage.getByRole('button',{name:'Visa stödtext',exact:true}).count(),0);
    await advance(supportPage,'Den längre');
    await advance(supportPage);
    assert.equal(await supportPage.getByText('Lämna pennan i lådan.',{exact:true}).count(),0);
    await advance(supportPage,'Slutför');
    assert.ok(await supportPage.getByText('Lämna pennan i lådan.',{exact:true}).isVisible());
    assert.equal(await supportPage.getByRole('button',{name:'Slutför',exact:true}).count(),0);
    await supportPage.close();

    // A question whose immediate retries are spent says it returns, when the end repetition is on.
    const returning = structuredClone(sample);
    returning.title = 'Omförsök slut';
    returning.settings = {requireCorrect:false,repeatWrongAtEnd:true,maxImmediateRetries:2};
    const returningDraft = (await call('larstig_create',{document:returning,request_id:'retries-spent'})).structuredContent;
    const retryPage = await browser.newPage({viewport:{width:1024,height:768}});
    await loginTeacher(retryPage,'fixture','pw');
    await retryPage.goto(fixture.base+'/admin/larstig.php?id='+returningDraft.id);
    await retryPage.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    await advance(retryPage);
    const spent = retryPage.getByText('Frågan kommer tillbaka i slutrepetitionen.',{exact:true});
    for (let wrong = 0; wrong < 2; wrong++) {
        await advance(retryPage,'Den kortare');
        assert.equal(await spent.count(),0);
        await advance(retryPage,'Försök igen');
    }
    await advance(retryPage,'Den kortare');
    assert.ok(await spent.isVisible());
    assert.equal(await retryPage.getByRole('button',{name:'Försök igen'}).count(),0);
    await retryPage.close();

    // The use is shown once, at the top of the first card, and it names the goals.
    const homework = structuredClone(sample);
    homework.title = 'Skymning som läxa';
    homework.settings = {...sample.settings, use:'homework'};
    const homeworkDraft = (await call('larstig_create',{document:homework,request_id:'homework-use'})).structuredContent;
    const usePage = await browser.newPage({viewport:{width:1024,height:768}});
    await loginTeacher(usePage,'fixture','pw');
    await usePage.goto(fixture.base+'/play/larstig.php?id='+homeworkDraft.id+'&preview=1');
    const useMark = usePage.locator('.ls-use');
    const firstCard = usePage.locator('.ls-goal-card');
    assert.equal(await useMark.textContent(),'Läxa');
    // The word sits inside the first card and the card itself carries the colour.
    assert.equal(await firstCard.getAttribute('data-use'),'homework');
    assert.equal(await useMark.evaluate(mark => mark.closest('.ls-goal-card') !== null),true);
    const homeworkPaint = await firstCard.evaluate(card => getComputedStyle(card).backgroundColor);
    assert.equal(homeworkPaint,'rgb(221, 215, 239)');
    await usePage.getByRole('heading',{name:'Lärmål',level:2}).waitFor();
    assert.equal(await usePage.getByRole('heading',{name:'Lektionsmål'}).count(),0);
    // In landscape the note sits beside the goals; in portrait it stays below them.
    const beside = async () => {
        const card = await usePage.locator('.ls-opening > .ls-goal-card').boundingBox();
        const note = await usePage.locator('.ls-opening-note').boundingBox();
        return {side: note.x >= card.x + card.width - 1, below: note.y >= card.y + card.height - 1};
    };
    await usePage.setViewportSize({width:1180,height:820});
    assert.deepEqual(await beside(),{side:true,below:false});
    await usePage.screenshot({path:shot('larstig-start-laxa-liggande.png')});
    await usePage.setViewportSize({width:820,height:1180});
    assert.deepEqual(await beside(),{side:false,below:true});
    await usePage.screenshot({path:shot('larstig-start-laxa-staende.png')});
    await usePage.setViewportSize({width:1024,height:768});
    await advance(usePage);
    assert.equal(await useMark.count(),0);
    // A trail without a use keeps the lesson wording and the untinted card.
    const plainDraft = (await call('larstig_create',{document:{...structuredClone(sample),title:'Skymning utan angiven användning'},
        request_id:'no-use'})).structuredContent;
    await usePage.goto(fixture.base+'/play/larstig.php?id='+plainDraft.id+'&preview=1&browse=0');
    assert.equal(await usePage.locator('.ls-use').count(),0);
    assert.equal(await usePage.locator('.ls-goal-card').getAttribute('data-use'),null);
    assert.notEqual(await usePage.locator('.ls-goal-card').evaluate(card => getComputedStyle(card).backgroundColor),homeworkPaint);
    await usePage.getByRole('heading',{name:'Lektionsmål',level:2}).waitFor();
    await usePage.screenshot({path:shot('larstig-start-lektion.png')});
    await usePage.goto(fixture.base+'/play/larstig.php?id='+homeworkDraft.id+'&preview=1&browse=0');
    await usePage.screenshot({path:shot('larstig-start-laxa.png')});
    // The five approved uses each paint the first card differently.
    const paints = new Set([homeworkPaint]);
    for (const use of ['lesson','extra','challenge','explore']) {
        const draft = (await call('larstig_create',{document:{...structuredClone(sample),title:'Skymning som '+use,
            settings:{...sample.settings,use}},request_id:'use-'+use})).structuredContent;
        await usePage.goto(fixture.base+'/play/larstig.php?id='+draft.id+'&preview=1&browse=0');
        assert.equal(await usePage.locator('.ls-goal-card').getAttribute('data-use'),use);
        const paint = await usePage.locator('.ls-goal-card').evaluate(card => getComputedStyle(card).backgroundColor);
        assert.equal(paints.has(paint),false,'use '+use+' repeats a colour');
        paints.add(paint);
    }
    const unnamed = structuredClone(sample);
    unnamed.title = 'Syftessida utan egen rubrik';
    unnamed.moments.unshift({id:'why',label:'purpose',title:'Syfte',
        blocks:[{id:'why_text',type:'text',body:'Hävarmen finns i sax, spade och gungbräda.'}]});
    const unnamedDraft = (await call('larstig_create',{document:unnamed,request_id:'purpose-default'})).structuredContent;
    await usePage.goto(fixture.base+'/play/larstig.php?id='+unnamedDraft.id+'&preview=1&browse=0');
    await usePage.locator('.ls-purpose-card').getByRole('heading',{name:'Varför lära sig det här?'}).waitFor();
    assert.equal((await call('larstig_validate',{document:{...homework,settings:{...homework.settings,use:'lektion'}}})).isError,true);
    await usePage.close();
    }

    const worker = `
        require "config.php";
        require "includes/larstig.php";
        $db=trailDb();
        $id=$argv[1];
        $elapsed=[];
        for ($i=0; $i<4; $i++) {
            $student=["id"=>"load_".$argv[2]."_".$i,"teacher_id"=>"t1"];
            $started=hrtime(true);
            $row=trailSession($db,$id,$student);
            $blocks=trailBlocks(json_decode($row["document"],true));
            $options=trailOptions($blocks[2]);
            $correct=array_search("Den längre",$options,true);
            // The text and its question share one page (D28), so the answer comes right after the opening.
            trailProgress($db,$id,$student,0,trailId(),"next","");
            $request=trailId();
            trailProgress($db,$id,$student,1,$request,"answer",$correct);
            trailProgress($db,$id,$student,1,$request,"answer",$correct);
            trailProgress($db,$id,$student,2,trailId(),"next","");
            trailProgress($db,$id,$student,3,trailId(),"next","");
            $elapsed[]=(hrtime(true)-$started)/1e6;
        }
        echo json_encode($elapsed);
    `;
    const run = promisify(execFile);
    const workers = await Promise.all(Array.from({length:8},(_,index) =>
        run('php',[...phpOptions,'-r',worker,id,String(index)],{
            cwd:fixture.dir, env:{...process.env,LARSTIG_DATA_DIR:dbDir}
        })));
    const times = workers.flatMap(result=>JSON.parse(result.stdout)).sort((a,b)=>a-b);
    const load = rows();
    const simulated = load.sessions.filter(row=>row.student.startsWith('load_'));
    assert.equal(simulated.length,32);
    assert.equal(simulated.every(row=>JSON.parse(row.state).finished),true);
    assert.equal(load.attempts.filter(row=>row.student.startsWith('load_')).length,32);
    console.log('SQLite: 32 synthetic pupils, 8 processes, 32 attempts, 32 identical replays. p95 transaction sequence '
        + times[Math.ceil(times.length*0.95)-1].toFixed(1)+' ms.');
    console.log('PASS: trail import, preview, publication, class assignment, version pinning, pupil results, ownership, persisted checklist, media, practical work, end repetition, archive, scoped MCP, snapshots and question types');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
}).finally(async () => {
    if (browser) await browser.close();
    fixture.stop();
    fs.rmSync(dbDir,{recursive:true,force:true});
});
