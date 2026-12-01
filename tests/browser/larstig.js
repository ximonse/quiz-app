const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {startFixture, shot, launch} = require('./fixture');

const dbDir = fs.mkdtempSync(path.join(os.tmpdir(), 'trail-data-'));
const php = (args, options = {}) => execFileSync('php', args, {encoding: 'utf8', ...options}).trim();
const phpOptions = php(['-r', 'echo in_array("sqlite", PDO::getAvailableDrivers(), true) ? "yes" : "no";']) === 'yes'
    ? [] : ['-d', 'extension_dir=' + path.join(path.dirname(php(['-r', 'echo PHP_BINARY;'])), 'ext'), '-d', 'extension=pdo_sqlite'];
assert.equal(php([...phpOptions, '-r', 'echo in_array("sqlite", PDO::getAvailableDrivers(), true) ? "yes" : "no";']), 'yes');
const fixture = startFixture({phpOptions, env: {LARSTIG_DATA_DIR: dbDir}});
const sample = {
    schemaVersion: 1, title: 'En enkel hävarm', audience: 'Årskurs 6', learningGoals: ['Förklara vad kraftarmen gör.'],
    settings: {requireCorrect: true},
    moments: [
        {id: 'intro', label: 'prepare', title: 'Förbered dig', blocks: [{id: 'hello', type: 'introduction', body: 'Börja med att läsa.'}]},
        {id: 'read', label: 'read', title: 'Längre kraftarm', blocks: [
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
async function advance(page, name = 'Nästa') {
    await Promise.all([page.waitForNavigation(), page.getByRole('button', {name, exact: true}).click()]);
}
async function login(page, code, id) {
    await page.goto(fixture.base + '/play/larstig.php?id=' + id);
    await page.getByLabel('Dina tre ord').fill(code);
    await page.getByLabel('PIN, fyra siffror').fill('4321');
    await Promise.all([page.waitForNavigation(), page.getByRole('button', {name: 'Logga in'}).click()]);
}
async function saveDraft(page, document) {
    await page.getByLabel('Lärstig som JSON').fill(JSON.stringify(document));
    await advance(page, 'Spara utkast');
}
async function preview(page) {
    await page.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    await advance(page);
    await advance(page);
    await advance(page, 'Den längre');
    await advance(page);
    await advance(page, 'Slutför');
    await page.getByText('Förhandsgranskningen är genomförd.', {exact: false}).waitFor();
    await page.getByRole('link',{name:'Till utkastet'}).click();
}
(async () => {
    const pinHash = php(['-r', 'echo password_hash("4321",PASSWORD_DEFAULT);']);
    const students = {};
    for (const [id, code, teacher] of [['one','Blå Ek Vind','t1'],['two','Röd Ek Vind','t1'],['other','Gul Ek Vind','t2']]) {
        students[id] = {id, name: id, code, teacher_id: teacher, class_id: 'class', active: true, pin_hash: pinHash};
    }
    fs.writeFileSync(path.join(fixture.dir,'data/classroom.json'), JSON.stringify({students}));
    await fixture.ready();
    browser = await launch();
    const teacher = await browser.newPage();
    await teacher.goto(fixture.base + '/index.php');
    await teacher.fill('input[name=username]', 'fixture');
    await teacher.fill('input[name=password]', 'pw');
    await advance(teacher, 'Logga in');
    await teacher.goto(fixture.base + '/admin/larstig.php');
    await saveDraft(teacher, {...sample,schemaVersion:9});
    await teacher.getByRole('alert').getByText('Använd schemaVersion 1.').waitFor();
    await saveDraft(teacher, sample);
    const id = new URL(teacher.url()).searchParams.get('id');
    assert.match(id, /^[a-f0-9]{32}$/);
    await advance(teacher, 'Publicera granskad version');
    await teacher.getByRole('alert').waitFor();
    await preview(teacher);
    assert.deepEqual(rows(), {sessions: [], attempts: []});
    await advance(teacher, 'Publicera granskad version');
    await teacher.getByRole('link',{name:'Elevlänk'}).waitFor();

    const first = await browser.newPage({viewport: {width: 390, height: 844}});
    await login(first, 'Blå Ek Vind', id);
    await advance(first);
    await advance(first);
    await first.getByRole('button',{name:'Den kortare'}).waitFor();
    assert.equal(await first.locator('#trail-question').textContent().then(JSON.parse).then(x => 'correctId' in x), false);
    await first.getByText('Visa undervisningstexten igen').click();
    await first.getByText(sample.moments[1].blocks[0].body).waitFor();
    await first.screenshot({path:shot('larstig-first-question.png'),fullPage:true});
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

    await saveDraft(teacher, {...sample,title:'Hävarm – ny version'});
    await preview(teacher);
    assert.equal(rows().attempts.length, 1);
    await advance(teacher, 'Publicera granskad version');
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
    await advance(resumed, 'Slutför');
    await resumed.getByRole('heading',{name:'Färdig'}).waitFor();
    const saved = rows();
    assert.equal(saved.attempts.length, 3);
    assert.deepEqual(saved.attempts.map(row => row.number), [1,2,3]);
    assert.notEqual(saved.sessions[0].version, saved.sessions[1].version);
    assert.equal(JSON.parse(saved.sessions[0].state).results.question, 'unresolved');
    assert.equal(JSON.parse(saved.sessions[1].state).position, 0);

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
    console.log('PASS: trail import, preview, publication, version pinning, two pupils, retries, conflict and ownership');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
}).finally(async () => {
    if (browser) await browser.close();
    fixture.stop();
    fs.rmSync(dbDir,{recursive:true,force:true});
});
