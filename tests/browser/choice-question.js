const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {startFixture, shot, launch} = require('./fixture');

const fixture = startFixture();
let browser;

async function verifyQuiz(page, preview) {
    const suffix = preview ? '&preview=1' : '';
    await page.goto(fixture.base + '/play/quiz.php?id=q_fact&name=Robot' + suffix);
    const wrong = page.getByRole('button', {name: 'Djur andas', exact: true});
    const right = page.getByRole('button', {name: 'Växter gör socker av ljus', exact: true});
    await wrong.waitFor();
    assert.equal(await right.getAttribute('data-speak-lang'), 'sv');
    const choices = page.locator('#root button').filter({hasText: /Växter gör socker av ljus|Djur andas|Svampar bryter ner|Sten vittrar/});
    const initialOrder = await choices.allTextContents();
    assert.equal(initialOrder.length, 4);
    await wrong.focus();
    assert.equal(await wrong.evaluate(button => button === document.activeElement), true);
    await page.keyboard.press('Enter');
    await page.locator('.answer-wrong').waitFor();
    assert.deepEqual(await choices.allTextContents(), initialOrder);
    assert.equal(await wrong.isDisabled(), true);
    assert.equal(await right.evaluate(button => button.classList.contains('answer-correct-glow')), true);
    if (!preview) await page.screenshot({path: shot('shared-choice-quiz.png')});
    await right.click();
    await page.getByRole('heading', {name: 'Bra jobbat!'}).waitFor();
    if (!preview) await page.getByText('Resultatet är sparat.', {exact: true}).waitFor();
}

(async () => {
    await fixture.ready();
    browser = await launch();
    const page = await browser.newPage({viewport: {width: 390, height: 844}});
    const file = path.join(fixture.dir, 'data/quizzes.json');
    const results = () => JSON.parse(fs.readFileSync(file, 'utf8')).q_fact.results;
    await verifyQuiz(page, false);
    assert.equal(results().length, 1);
    assert.equal(results()[0].score, 1);
    assert.equal(results()[0].total, 2);
    assert.equal(results()[0].errors[0].given, 'Djur andas');

    await page.goto(fixture.base + '/index.php');
    await page.fill('input[name=username]', 'fixture');
    await page.fill('input[name=password]', 'pw');
    await Promise.all([page.waitForNavigation(), page.locator('form button').click()]);
    let previewWrites = 0;
    await page.route('**/api/save-result.php', route => {
        previewWrites++;
        return route.abort();
    });
    await verifyQuiz(page, true);
    assert.equal(previewWrites, 0);
    assert.equal(results().length, 1);

    // Independent host supplies opaque IDs, its own prompt and outcome, and no quiz engine.
    fs.writeFileSync(path.join(fixture.dir, 'choice-host.html'), `<!doctype html>
<html lang="sv"><meta charset="utf-8"><title>Choice fixture</title><div id="root"></div>
<script src="/assets/vendor/react-18.3.1.min.js"></script>
<script src="/assets/vendor/react-dom-18.3.1.min.js"></script>
<script src="/engine/choice-question.js"></script>
<script>
const h = React.createElement;
function Host() {
    const [feedback, setFeedback] = React.useState(null);
    return h(React.Fragment, null,
        h(ChoiceQuestion, {
            options: [{id: 'short', label: 'Kort'}, {id: 'long', label: 'Lång'}],
            feedback,
            onAnswer: id => setFeedback({selectedId: id, correct: id === 'long'})
        }, h('h1', null, 'Vilken kraftarm kräver mindre kraft?')),
        h('p', {role: 'status'}, feedback ? (feedback.correct ? 'Gå vidare' : 'Jämför avstånden') : ''),
        feedback && !feedback.correct && h('button', {onClick: () => setFeedback(null)}, 'Försök igen')
    );
}
ReactDOM.createRoot(document.getElementById('root')).render(h(Host));
</script></html>`);
    await page.goto(fixture.base + '/choice-host.html');
    const short = page.getByRole('button', {name: 'Kort', exact: true});
    const long = page.getByRole('button', {name: 'Lång', exact: true});
    await short.waitFor();
    await page.keyboard.press('Tab');
    assert.equal(await short.evaluate(button => button === document.activeElement), true);
    await page.keyboard.press('Space');
    assert.equal(await page.getByRole('status').textContent(), 'Jämför avstånden');
    assert.equal(await long.isDisabled(), true);
    assert.equal(await page.locator('.answer-correct-glow').count(), 0);
    await page.getByRole('button', {name: 'Försök igen'}).click();
    await long.click();
    assert.equal(await page.getByRole('status').textContent(), 'Gå vidare');
    assert.equal(await page.locator('.answer-correct-pulse').textContent(), 'Lång');
    console.log('PASS: shared choice in Quiz, teacher preview and independent host');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
}).finally(async () => {
    if (browser) await browser.close();
    fixture.stop();
});
