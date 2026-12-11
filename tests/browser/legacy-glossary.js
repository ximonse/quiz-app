const fs = require('node:fs');
const path = require('node:path');
const {startFixture, launch} = require('./fixture');

(async () => {
    const fixture = startFixture();
    let browser;
    try {
        const fixtureQuizzes = path.join(fixture.dir, 'data', 'quizzes.json');
        const quizzes = JSON.parse(fs.readFileSync(fixtureQuizzes, 'utf8'));
        quizzes.abc123 = {
            id: 'abc123', title: 'Syntetiskt hybridtest', type: 'glossary',
            teacher_id: 't1', publication: 'published', language: 'en', spelling_mode: 'easy',
            answer_mode: 'hybrid', quiz_mode: 'test',
            questions: [{word: 'cat', answer: 'katt', sentence: 'A cat sits.', options: ['katt', 'hund']}]
        };
        fs.writeFileSync(fixtureQuizzes, JSON.stringify(quizzes));
        await fixture.ready();
        browser = await launch();
        for (const [choice, expectedScore] of [['katt', '2 / 2'], ['hund', '1 / 2']]) {
            const page = await browser.newPage();
            // The test server has no Apache rewrite. Supply the original legacy URL to the router.
            await page.goto(fixture.base + '/q/index.php?legacy=/q/abc123.html');
            await page.getByPlaceholder('Ange ditt namn').fill('Test');
            await page.getByRole('button', {name:'Starta quiz'}).click();
            await page.getByText('Fas 1 av 2 · 0 / 1 besvarade').waitFor();
            await page.getByRole('button', {name:choice, exact:true}).click();
            await page.getByText('Fas 2 av 2 · 0 / 1 besvarade').waitFor();
            await page.getByPlaceholder('Skriv ditt svar här...').fill('katt');
            await page.getByRole('button', {name:'Svara', exact:true}).click();
            await page.getByRole('heading', {name:'LYSANDE Test!'}).waitFor();
            await page.getByText(expectedScore, {exact:true}).waitFor();
            await page.close();
        }
        console.log('PASS: legacy glossary hybrid tests reach written answers after right and wrong choices.');
    } finally {
        if (browser) await browser.close();
        fixture.stop();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
