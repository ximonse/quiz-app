const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {startFixture, shot, launch} = require('./fixture');

const php = (args, options = {}) => execFileSync('php',args,{encoding:'utf8', ...options}).trim();
const phpOptions = php(['-r','echo extension_loaded("pdo_sqlite") ? "yes" : "no";']) === 'yes' ? [] :
    ['-d','extension_dir=' + path.join(path.dirname(php(['-r','echo PHP_BINARY;'])), 'ext'),'-d','extension=pdo_sqlite'];
const dbDir = fs.mkdtempSync(path.join(os.tmpdir(),'trail-hotspots-'));
const fixture = startFixture({phpOptions,env:{LARSTIG_DATA_DIR:dbDir}});
const lever = 'ai_' + '1'.repeat(32) + '.png';
const map = 'ai_' + '2'.repeat(32) + '.png';

const area = (id, x, y, shape = 'rectangle') => ({id,shape,x,y,width:200,height:280});
const question = (id, prompt, file, alt, areas, correctAreaId) => ({
    id,type:'question',source:{kind:'inline',quizType:'image_hotspot',item:{question:prompt,image:{file,alt},areas,correctAreaId}}
});
const leverage = question('lever','Tryck där stången vrider sig.',lever,
    'En stång med en last vid A, ett stöd under B och en nedåtriktad pil vid C.',
    [area('load',90,250),area('pivot',400,285,'ellipse'),area('hand',720,250)],'pivot');
leverage.supportTextBlockId = 'text';
leverage.incorrectFeedback = 'Titta efter den punkt som stången vilar mot.';
const draft = {schemaVersion:1,title:'Peka ut på bilden',audience:'Årskurs 6',learningGoals:['Hitta en stödpunkt och läsa av en karta.'],
    settings:{repeatWrongAtEnd:true},moments:[
        {id:'start',label:'prepare',title:'Förbered',blocks:[{id:'intro',type:'introduction',body:'Läs och peka ut ett område.'}]},
        {id:'read',label:'read',title:'Hävstång',blocks:[{id:'text',type:'text',body:'Stödpunkten är den punkt som stången vrider sig kring.'}]},
        {id:'map',label:'practice',title:'Karta',blocks:[question('map-question','Tryck vid Vätterns södra ände.',map,
            'En avlång sjö med norr uppåt. A ligger ovanför sjön, B till höger och C vid den nedre spetsen.',
            [area('north',330,50),area('east',675,390),area('south',390,680)],'south')]},
        {id:'end',label:'finish',title:'Färdig',blocks:[{id:'finish',type:'conclusion',summary:'Du har arbetat med två bilder.',nextAction:'Visa var du hittade stödpunkten.'}]}
    ]};

async function click(page, name) {
    await page.getByRole('button',{name,exact:true}).click();
}

async function draw(page, file, drawing) {
    await page.setContent('<svg xmlns="http://www.w3.org/2000/svg" width="640" height="330" viewBox="0 0 640 330">' + drawing + '</svg>');
    await page.locator('svg').screenshot({path:path.join(fixture.dir,'data','images',file)});
}

async function imagePoints(page, selector, points) {
    const image = page.locator(selector);
    await image.evaluate(img => img.decode());
    const box = await image.boundingBox();
    return points.map(([x,y]) => ({x:box.x+x*box.width,y:box.y+y*box.height}));
}

let browser;
(async () => {
    browser = await launch();
    const art = await browser.newPage();
    fs.mkdirSync(path.join(fixture.dir,'data','images'),{recursive:true});
    await draw(art,lever,'<rect width="640" height="330" fill="#faf6ee"/><path d="M75 143 H565" stroke="#996440" stroke-width="20"/><path d="M320 148l-48 84h96z" fill="#597383"/><rect x="95" y="81" width="65" height="54" rx="4" fill="#534d47"/><path d="M500 94v35m-13-13 13 13 13-13" fill="none" stroke="#534d47" stroke-width="6"/>');
    await draw(art,map,'<rect width="640" height="330" fill="#e1ead5"/><path d="M294 79q-44 25-43 56t22 53l31 54 18 2 7-35-5-45 38-42 6-37-22-12-24 13z" fill="#82bed7" stroke="#5389a5" stroke-width="2"/><path d="M40 305v-44m-8 9 8-9 8 9" fill="none" stroke="#394a40" stroke-width="2"/><text x="34" y="257" fill="#394a40">N</text>');
    await art.close();
    fs.writeFileSync(path.join(fixture.dir,'data','ai-images.json'),JSON.stringify({
        [lever]:{teacher_id:'t1',created:1},[map]:{teacher_id:'t1',created:2}
    }));
    const pupil = {id:'one',name:'Testeleven',code:'Blå Ek Vind',teacher_id:'t1',class_id:'class',active:true,
        pin_hash:php(['-r','echo password_hash("4321",PASSWORD_DEFAULT);']),version:1};
    fs.writeFileSync(path.join(fixture.dir,'data','classroom.json'),JSON.stringify({
        students:{one:pupil},classes:{class:{id:'class',name:'Testklass',teacher_id:'t1'}}
    }));
    const invalid = structuredClone(draft);
    const mapItem = invalid.moments[2].blocks[0].source.item;
    mapItem.areas[1].x = mapItem.areas[0].x;
    mapItem.areas[1].y = mapItem.areas[0].y;
    assert.match(php(['-r','require "config.php"; require "includes/larstig-import.php"; try { trailImport(stream_get_contents(STDIN),"t1"); } catch (QuizAiError $e) { echo $e->getMessage(); }'],
        {cwd:fixture.dir,input:JSON.stringify(invalid)}), /Flytta eller minska/);
    const validate = doc => php(['-r','require "config.php"; require "includes/larstig-import.php"; try { trailImport(stream_get_contents(STDIN),"t1"); echo "valid"; } catch (QuizAiError $e) { echo $e->getMessage(); }'],
        {cwd:fixture.dir,input:JSON.stringify(doc)});
    const shapes = structuredClone(draft);
    const shapeItem = shapes.moments[2].blocks[0].source.item;
    shapeItem.areas = [
        {...area('first',100,100),shape:'polygon',points:[[0,0],[1000,0],[0,1000]]},
        {...area('second',100,100),shape:'polygon',points:[[1000,0],[1000,1000],[0,1000]]}
    ];
    shapeItem.correctAreaId = 'second';
    assert.equal(validate(shapes),'valid');
    shapeItem.areas[1].x = 90;
    assert.match(validate(shapes),/Flytta eller minska/);
    shapeItem.areas[1].points = [[0,0],[1000,1000],[0,1000],[1000,0]];
    assert.match(validate(shapes),/korsar sig själv/);
    await fixture.ready();

    const teacher = await browser.newPage({hasTouch:true,isMobile:true,viewport:{width:1280,height:900}});
    await teacher.goto(fixture.base + '/index.php');
    await teacher.fill('input[name=username]','fixture');
    await teacher.fill('input[name=password]','pw');
    await click(teacher,'Logga in som lärare');
    await teacher.goto(fixture.base + '/admin/larstig.php?new=1');
    const raw = teacher.locator('#trail-json');
    if (!await raw.evaluate(details => details.open)) await raw.locator('summary').click();
    await teacher.getByLabel('Lärstig som JSON').fill(JSON.stringify(draft));
    await click(teacher,'Spara utkast');
    await teacher.getByRole('link',{name:'Förhandsgranska utkast'}).waitFor();
    await click(teacher,'Hävstång');
    await teacher.locator('.trail-sidebar .trail-add-menu > summary').click();
    await click(teacher,'Peka ut på bilden');
    // Alla moment står framme; fälten söks i den modul som är vald.
    const active = teacher.locator('.trail-module.is-active');
    await active.getByLabel('Fråga',{exact:true}).fill(leverage.source.item.question);
    await active.getByLabel('Välj bild').selectOption(lever);
    await active.getByLabel('Alternativtext').fill(leverage.source.item.image.alt);
    await active.getByLabel(/^Undervisningsstöd/).selectOption('inline');
    await active.getByLabel(/^Stödtext/).selectOption('text');
    await active.getByLabel('Återkoppling vid felsvar').fill(leverage.incorrectFeedback);
    await click(active,'Lägg till rektangel');
    await click(active,'Lägg till rektangel');
    await click(active,'Rita område');
    await teacher.keyboard.press('Escape');
    assert.equal(await active.locator('.trail-hotspot-board[data-drawing]').count(),0);
    await click(active,'Rita område');
    const editorImage = active.locator('.trail-hotspot-board img');
    await editorImage.scrollIntoViewIfNeeded();
    const leverPoints = await imagePoints(teacher,'.trail-module.is-active .trail-hotspot-board img',[[.72,.24],[.79,.24],[.79,.29],[.86,.29],[.86,.51],[.72,.51],[.72,.24]]);
    await teacher.mouse.move(leverPoints[0].x,leverPoints[0].y);
    await teacher.mouse.down();
    for (const point of leverPoints.slice(1)) await teacher.mouse.move(point.x,point.y,{steps:4});
    await teacher.mouse.up();
    const editorData = JSON.parse(await teacher.locator('#document').inputValue());
    const areas = editorData.moments[1].blocks[1].source.item.areas;
    assert.equal(areas.length,3);
    assert.equal(areas[2].shape,'polygon');
    assert.ok(Math.abs(areas[2].x-720) < 5);
    await active.getByLabel('Område att redigera').selectOption(areas[0].id);
    await active.getByLabel('Form').selectOption('ellipse');
    await active.getByLabel('Område att redigera').selectOption(areas[1].id);
    await active.getByLabel('Form').selectOption('ellipse');
    await active.getByLabel('Från vänster (%)').fill('40');
    await active.getByLabel('Uppifrån (%)').fill('31');
    await active.getByLabel('Rätt område').selectOption(areas[1].id);
    await teacher.screenshot({path:shot('larstig-pekytor-larare.png'),fullPage:true});
    await teacher.setViewportSize({width:1024,height:768});
    await click(teacher,'Karta');
    await active.getByLabel('Område att redigera').selectOption('south');
    await click(active,'Rita om valt område');
    await editorImage.scrollIntoViewIfNeeded();
    const mapPoints = await imagePoints(teacher,'.trail-module.is-active .trail-hotspot-board img',[[.39,.68],[.49,.68],[.49,.82],[.59,.82],[.59,.96],[.39,.96],[.39,.68]]);
    const cdp = await teacher.context().newCDPSession(teacher);
    await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[mapPoints[0]]});
    for (const point of mapPoints.slice(1)) {
        await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[point]});
    }
    await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
    const updatedMap = JSON.parse(await teacher.locator('#document').inputValue()).moments[2].blocks[0].source.item;
    assert.equal(updatedMap.correctAreaId,'south');
    assert.equal(updatedMap.areas[2].shape,'polygon');
    await teacher.screenshot({path:shot('larstig-fri-form-larare.png'),fullPage:true});

    await teacher.setViewportSize({width:390,height:760});
    const guideLine = active.locator('.trail-hotspot-guide polyline');
    const activeMap = async () => JSON.parse(await teacher.locator('#document').inputValue()).moments[2].blocks[0].source.item;
    const tapMap = async points => {
        await editorImage.scrollIntoViewIfNeeded();
        for (const point of await imagePoints(teacher,'.trail-module.is-active .trail-hotspot-board img',points)) {
            await teacher.touchscreen.tap(point.x,point.y);
        }
    };
    const saveArea = active.getByRole('button',{name:'Spara område',exact:true});
    await click(active,'Sätt ut punkter');
    await active.locator('.trail-hotspot-board[data-drawing="points"]').waitFor();
    assert.equal(await saveArea.isDisabled(),true);
    await tapMap([[.08,.32]]);
    const firstPoint = await guideLine.getAttribute('points');
    assert.match(firstPoint,/^\d+,\d+$/);
    const [swipeStart] = await imagePoints(teacher,'.trail-module.is-active .trail-hotspot-board img',[[.5,.75]]);
    const beforeSwipe = await teacher.evaluate(() => window.scrollY);
    await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[swipeStart]});
    for (const distance of [20,45,75,105]) {
        await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x:swipeStart.x,y:swipeStart.y-distance}]});
    }
    await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
    await teacher.waitForFunction(scroll => window.scrollY > scroll + 30,beforeSwipe);
    assert.equal(await guideLine.getAttribute('points'),firstPoint);
    await tapMap([[.27,.32],[.22,.55],[.08,.53]]);
    assert.equal((await guideLine.getAttribute('points')).split(' ').length,4);
    await click(active,'Ångra sista punkten');
    assert.equal((await guideLine.getAttribute('points')).split(' ').length,3);
    await tapMap([[.08,.54]]);
    assert.equal((await activeMap()).areas.length,3);
    await teacher.screenshot({path:shot('larstig-punkter-mobil.png')});
    await saveArea.click();
    const withNewArea = await activeMap();
    assert.equal(withNewArea.areas.length,4);
    assert.equal(withNewArea.areas[3].shape,'polygon');
    assert.equal(withNewArea.areas[3].points.length,4);
    assert.equal(withNewArea.correctAreaId,'south');

    await active.getByLabel('Område att redigera').selectOption('south');
    await click(active,'Rita om med punkter');
    await tapMap([[.39,.68],[.49,.68],[.49,.82],[.59,.82],[.59,.96],[.39,.96]]);
    await saveArea.click();
    const redrawnMap = await activeMap();
    assert.equal(redrawnMap.correctAreaId,'south');
    assert.equal(redrawnMap.areas.length,4);
    assert.equal(redrawnMap.areas[2].id,'south');
    assert.equal(redrawnMap.areas[2].points.length,6);
    await teacher.setViewportSize({width:1024,height:768});
    await click(teacher,'Spara utkast');
    await teacher.getByRole('link',{name:'Förhandsgranska utkast'}).click();
    await click(teacher,'Nästa');
    await teacher.getByText('Stödpunkten är den punkt som stången vrider sig kring.',{exact:true}).waitFor();
    const answer = teacher.getByRole('button',{name:'Svara',exact:true});
    assert.equal(await answer.isDisabled(),true);
    const projection = JSON.parse(await teacher.locator('#trail-question').textContent());
    assert.ok(!Object.hasOwn(projection,'correctAreaId'));
    await teacher.getByRole('radio',{name:'Område A'}).focus();
    await teacher.keyboard.press('Space');
    await teacher.keyboard.press('ArrowRight');
    assert.equal(await teacher.getByRole('radio',{name:'Område B'}).isChecked(),true);
    await answer.click();
    await teacher.getByText('Rätt svar',{exact:true}).waitFor();
    await click(teacher,'Nästa');
    let [inside] = await imagePoints(teacher,'#trail-hotspots img',[[.44,.76]]);
    await teacher.mouse.click(inside.x,inside.y);
    await click(teacher,'Svara');
    await teacher.getByText('Rätt svar',{exact:true}).waitFor();
    await click(teacher,'Nästa');
    await click(teacher,'Slutför');
    // 6.2: from the finished review straight to publishing and the share dialog.
    const id = new URL(teacher.url()).searchParams.get('id');
    await teacher.getByText('Lärstigen är inte publicerad än.',{exact:false}).waitFor();
    await click(teacher,'Publicera och dela');
    // Publiceringen landar på stigens egen sida med kvittot och rutan (D31).
    await teacher.getByRole('heading',{name:'Publicerad: version 1'}).waitFor();
    await teacher.locator('#share-dialog').waitFor();
    assert.equal(await teacher.locator('#share-content').inputValue(),'trail:'+id);

    const player = await browser.newPage({hasTouch:true,isMobile:true,viewport:{width:1024,height:768}});
    await player.goto(fixture.base + '/play/larstig.php?id=' + id);
    await player.getByLabel('Dina tre ord').fill(pupil.code);
    await player.getByLabel('PIN, fyra siffror').fill('4321');
    await click(player,'Logga in som elev');
    await click(player,'Nästa');
    const target = letter => player.locator('label[data-speak="Område ' + letter + '"]');
    for (const viewport of [{width:1024,height:768},{width:768,height:1024},{width:390,height:844}]) {
        await player.setViewportSize(viewport);
        const image = player.locator('#trail-hotspots img');
        await image.evaluate(img => img.decode());
        const imageBox = await image.boundingBox();
        const targetBox = await target('B').boundingBox();
        assert.ok(Math.abs((targetBox.x - imageBox.x)/imageBox.width - 0.4) < 0.01);
        assert.ok(targetBox.width >= 44 && targetBox.height >= 44);
        await target('B').tap();
        assert.equal(await player.getByRole('radio',{name:'Område B'}).isChecked(),true);
    }
    await player.screenshot({path:shot('larstig-pekytor-elev.png'),fullPage:true});
    await target('A').tap();
    await click(player,'Svara');
    await player.getByText(leverage.incorrectFeedback,{exact:true}).waitFor();
    await player.reload();
    assert.equal(await player.getByRole('radio',{name:'Område A'}).isChecked(),true);
    await click(player,'Försök igen');
    await player.getByRole('radio',{name:'Område A',disabled:false}).waitFor();
    await target('B').tap();
    await click(player,'Svara');
    await player.getByText('Rätt svar',{exact:true}).waitFor();
    await click(player,'Nästa');
    await target('A').tap();
    await click(player,'Svara');
    await player.getByText('Titta på bilden igen och jämför områdena.',{exact:true}).waitFor();
    // D28: continuing unsolved is offered only after the third wrong answer.
    for (let wrong = 1; wrong < 3; wrong++) {
        assert.equal(await player.getByRole('button',{name:'Fortsätt med frågan olöst'}).count(),0);
        await click(player,'Försök igen');
        await player.getByRole('radio',{name:'Område A',disabled:false}).waitFor();
        await target('A').tap();
        await click(player,'Svara');
        await player.locator('#trail-feedback[data-state=retry]').waitFor();
    }
    await click(player,'Fortsätt med frågan olöst');
    await player.getByRole('heading',{name:'Tryck vid Vätterns södra ände.'}).waitFor();
    const [outside,insideTouch] = await imagePoints(player,'#trail-hotspots img',[[.55,.73],[.44,.76]]);
    await player.touchscreen.tap(outside.x,outside.y);
    assert.equal(await player.getByRole('radio',{name:'Område C'}).isChecked(),false);
    await player.touchscreen.tap(insideTouch.x,insideTouch.y);
    assert.equal(await player.getByRole('radio',{name:'Område C'}).isChecked(),true);
    await click(player,'Svara');
    await player.getByText('Rätt svar',{exact:true}).waitFor();
    await player.screenshot({path:shot('larstig-pekytor-karta.png'),fullPage:true});
    await click(player,'Nästa');
    await click(player,'Slutför');
    console.log('PASS: hotspot freehand and point drawing, touch scrolling, polygon validation and hit testing, preview, grading and repetition');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
}).finally(async () => {
    await browser?.close();
    fixture.stop();
    fs.rmSync(dbDir,{recursive:true,force:true});
});
