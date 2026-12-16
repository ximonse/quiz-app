
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const {startFixture,shot,launch}=require('./fixture');

const dbDir=fs.mkdtempSync(path.join(os.tmpdir(),'trail-visual-'));
const php=(args,options={})=>execFileSync('php',args,{encoding:'utf8',...options});
const phpOptions=php(['-r','echo in_array("sqlite",PDO::getAvailableDrivers(),true) ? "yes" : "no";'])==='yes' ? [] :
    ['-d','extension_dir='+path.join(path.dirname(php(['-r','echo PHP_BINARY;']).trim()),'ext'),'-d','extension=pdo_sqlite'];
const fixture=startFixture({phpOptions,env:{LARSTIG_DATA_DIR:dbDir}});
const classroomFile=path.join(fixture.dir,'data','classroom.json');
const readClassroom=()=>JSON.parse(fs.readFileSync(classroomFile,'utf8'));
const draft={
    schemaVersion:1,title:'Vattnets väg',audience:'Årskurs 6',learningGoals:['Beskriv ett vattendrag.'],
    moments:[
        {id:'intro',label:'prepare',title:'Börja',blocks:[{id:'opening',type:'introduction',body:'Tänk på vatten.'}]},
        {id:'river',label:'read',title:'Floden',blocks:[{id:'read-river',type:'text',body:'Vattnet rinner mot havet.'}]},
        {id:'sea',label:'practice',title:'Havet',blocks:[{id:'read-sea',type:'text',body:'Havet tar emot vattnet.'}]},
        {id:'finish',label:'finish',title:'Avsluta',blocks:[{id:'closing',type:'conclusion',summary:'Du följde vattnet.',nextAction:'Berätta för en kamrat.'}]}
    ]
};
async function submit(page,name,scope=page) {
    await Promise.all([page.waitForNavigation(), scope.getByRole('button',{name,exact:true}).click()]);
}
async function pupil(browser,code,url) {
    const page=await browser.newPage({viewport:{width:390,height:844},hasTouch:true});
    page.setDefaultTimeout(7500);
    await page.goto(url);
    await page.getByLabel('Dina tre ord').fill(code);
    await page.getByLabel('PIN, fyra siffror').fill('4321');
    await submit(page,'Logga in som elev');
    return page;
}

(async()=>{
    const hash=php(['-r','echo password_hash("4321",PASSWORD_DEFAULT);']);
    const pupilRow=(id,teacher_id,name,code,class_id)=>({id,teacher_id,name,code,class_id,pin_hash:hash,active:true,version:1});
    fs.writeFileSync(classroomFile,JSON.stringify({
        classes:{c1:{id:'c1',teacher_id:'t1',name:'6A'},c2:{id:'c2',teacher_id:'other',name:'7A'}},
        students:{p1:pupilRow('p1','t1','Alex Lind','blå ek vind','c1'),p2:pupilRow('p2','t1','Kim Berg','röd bok is','c1'),
            p3:pupilRow('p3','other','Skyddad Elev','gron gran sol','c2'),
            p4:{...pupilRow('p4','t1','Inaktiv Elev','gul asp rot','c1'),active:false}},groups:{},assignments:{},attempts:{}
    }));
    const quizFile=path.join(fixture.dir,'data','quizzes.json');
    const quizzes=JSON.parse(fs.readFileSync(quizFile,'utf8'));
    quizzes.visual_draft={...quizzes.q_fact,id:'visual_draft',title:'Nytt vattenquiz',publication:'draft'};
    fs.writeFileSync(quizFile,JSON.stringify(quizzes));
    await fixture.ready();
    const browser=await launch();
    try {
        const page=await browser.newPage({viewport:{width:1024,height:768}});
        page.setDefaultTimeout(7500);
        const errors=[];
        page.on('pageerror',error=>errors.push(error.message));
        await page.goto(fixture.base+'/index.php');
        await page.fill('input[name=username]','fixture');
        await page.fill('input[name=password]','pw');
        await submit(page,'Logga in som lärare');
        const quiz=page.locator('[data-content="quiz:visual_draft"]');
        await quiz.getByRole('link',{name:'Publicera',exact:true}).click();
        await submit(page,'Publicera quizet och välj mottagare');
        const quizShare=page.getByRole('dialog',{name:'Nytt vattenquiz'});
        await quizShare.waitFor();
        await quizShare.getByRole('button',{name:'Enskilda elever'}).click();
        assert.equal(await quizShare.getByRole('checkbox').count(),2);
        const quizCsrf=await quizShare.locator('input[name=csrf_token]').inputValue();
        for (const [target,message] of [['students:p3','Objektet hittades inte.'],['students:p4','Välj en aktiv elev.']]) {
            const form=new FormData();
            for (const [key,value] of Object.entries({csrf_token:quizCsrf,action:'assign',content:'quiz:visual_draft'})) form.set(key,value);
            form.append('targets[]','students:p1');
            form.append('targets[]',target);
            const rejected=await page.request.post(fixture.base+'/admin/dashboard.php',{multipart:form});
            assert.ok((await rejected.text()).includes(message));
            assert.equal(Object.keys(readClassroom().assignments).length,0);
        }
        await quizShare.getByRole('searchbox').fill('Alex');
        await quizShare.getByRole('checkbox',{name:/Alex Lind/}).check();
        await page.screenshot({path:shot('visual-quiz-share-ipad.png')});
        await submit(page,'Dela',quizShare);
        const [quizAssignment]=Object.values(readClassroom().assignments);
        assert.equal(quizAssignment.target_type,'students');
        assert.equal(quizAssignment.target_id,'p1');
        assert.equal(quizAssignment.content_id,'visual_draft');
        const quizFollowup=await quiz.getByRole('link',{name:'Följ upp Elev Alex Lind'}).getAttribute('href');
        assert.equal(quizFollowup,'followup.php?assignment='+quizAssignment.id);
        // Rutan öppnar med den som redan har quizet förkryssad: utan ändring
        // finns inget att göra, ett urkryssat kryss avslutar utdelningen och
        // samma kryss igen återupptar den utan att lägga en dubblett.
        await quiz.getByRole('button',{name:'Dela igen',exact:true}).click();
        const alreadyAssigned=quizShare.getByRole('checkbox',{name:/Alex Lind.*Utdelad/});
        assert.equal(await alreadyAssigned.isChecked(),true);
        assert.equal(await quizShare.getByRole('button',{name:'Dela',exact:true}).isDisabled(),true);
        await alreadyAssigned.uncheck();
        await submit(page,'Avsluta',quizShare);
        assert.deepEqual(Object.keys(readClassroom().assignments),[quizAssignment.id]);
        assert.ok(readClassroom().assignments[quizAssignment.id].ended,'Unticking did not end the assignment.');
        await quiz.getByRole('button',{name:'Dela igen',exact:true}).click();
        await quizShare.getByRole('searchbox').fill('Alex');
        await quizShare.getByRole('checkbox',{name:/Alex Lind.*Avslutad/}).check();
        await submit(page,'Dela',quizShare);
        assert.deepEqual(Object.keys(readClassroom().assignments),[quizAssignment.id]);
        assert.ok(!readClassroom().assignments[quizAssignment.id].ended,'Ticking it again left the assignment ended.');

        await page.goto(fixture.base+'/admin/larstig.php?new=1');
        const raw=page.locator('#trail-json');
        if (!await raw.evaluate(details=>details.open)) await raw.locator('summary').click();
        await page.getByLabel('Lärstig som JSON').fill(JSON.stringify(draft));
        await submit(page,'Spara utkast');
        const id=new URL(page.url()).searchParams.get('id');
        assert.match(id,/^[a-f0-9]{32}$/);
        assert.equal(await page.locator('.trail-grip').count(),2);
        await page.getByRole('button',{name:'Floden',exact:true}).click();
        const active=page.locator('.trail-module.is-active');
        await active.getByLabel('Typ av moment').selectOption('do');
        assert.equal(await active.getByLabel('Text',{exact:true}).inputValue(),'Vattnet rinner mot havet.');
        await page.getByRole('button',{name:'Flytta Floden'}).press('ArrowDown');
        assert.deepEqual(await page.locator('.trail-sidebar li').evaluateAll(rows=>rows.map(row=>row.dataset.kind)),['intro','practice','do','finish']);
        await active.getByRole('button',{name:'Byt momentikon'}).click();
        const icons=page.getByRole('dialog',{name:'Välj momentikon'});
        await icons.getByRole('button',{name:'Hantel',exact:true}).click();
        await icons.getByRole('button',{name:'Använd ikon',exact:true}).click();
        let data=JSON.parse(await page.getByLabel('Lärstig som JSON').inputValue());
        assert.deepEqual(data.moments[2].icon,{name:'train'});
        const generated=await page.evaluate(()=>{
            const canvas=document.createElement('canvas');
            canvas.width=96; canvas.height=48;
            const paint=canvas.getContext('2d');
            paint.fillStyle='#ff0000'; paint.fillRect(0,0,48,48);
            paint.fillStyle='#00ff00'; paint.fillRect(48,0,48,48);
            return canvas.toDataURL('image/png').split(',')[1];
        });
        await active.getByRole('button',{name:'Byt momentikon'}).click();
        await icons.getByRole('button',{name:'Ladda upp egen'}).click();
        await icons.getByLabel('Ladda upp en ikon').setInputFiles({name:'egen.png',mimeType:'image/png',buffer:Buffer.from(generated,'base64')});
        const crop=icons.locator('canvas');
        await crop.waitFor();
        const box=await crop.boundingBox();
        assert.equal(box.width,box.height);
        const beforeCrop=await crop.evaluate(canvas=>canvas.toDataURL());
        await page.mouse.move(box.x+35,box.y+55);
        await page.mouse.down();
        await page.mouse.move(box.x+90,box.y+55,{steps:5});
        await page.mouse.up();
        assert.notEqual(await crop.evaluate(canvas=>canvas.toDataURL()),beforeCrop);
        await page.screenshot({path:shot('visual-icon-crop-ipad.png')});
        await icons.getByRole('button',{name:'Använd ikon',exact:true}).click();
        data=JSON.parse(await page.getByLabel('Lärstig som JSON').inputValue());
        assert.match(data.moments[2].icon.png,/^data:image\/png;base64,/);
        await page.locator('.trail-sidebar .trail-add-menu > summary').click();
        await page.getByRole('button',{name:'Checklista',exact:true}).click();
        await page.getByRole('group',{name:'Checklista'}).getByLabel('Text',{exact:true}).fill('Papper');
        page.once('dialog',dialog=>dialog.accept());
        await page.getByRole('group',{name:'Checklista'}).getByRole('button',{name:'Ta bort block'}).click();
        await submit(page,'Spara utkast');
        assert.equal(await page.locator('[data-moment-id="river"] img').count(),1);
        await page.screenshot({path:shot('visual-moment-ipad.png')});

        await page.goto(fixture.base+'/admin/dashboard.php?kind=trail');
        const row=page.locator('[data-content="trail:'+id+'"]');
        await row.getByRole('link',{name:'Publicera',exact:true}).click();
        await page.getByRole('link',{name:'Förhandsgranska utkast'}).click();
        assert.equal(await page.locator('.ls-step-icon img').count(),1);
        await page.getByRole('link',{name:'Avsluta',exact:true}).click();
        await submit(page,'Slutför');
        await page.getByRole('link',{name:'Till utkastet',exact:true}).click();
        await submit(page,'Publicera och välj mottagare');
        // Delningen sker på stigens egen sida; läraren kastas inte till Innehåll.
        assert.match(page.url(),/admin\/larstig\.php/);
        const share=page.getByRole('dialog',{name:'Vattnets väg'});
        await share.waitFor();
        await share.getByRole('button',{name:'Enskilda elever'}).click();
        await share.getByRole('searchbox').fill('Alex');
        assert.equal(await share.locator('.library-targets label:visible').count(),1);
        assert.equal(await share.getByText('Skyddad Elev').count(),0);
        await share.getByRole('checkbox',{name:/Alex Lind/}).check();
        await page.screenshot({path:shot('visual-share-ipad.png')});
        await submit(page,'Dela',share);
        const controls=page.locator('#share-dialog');
        const csrf=await controls.locator('input[name=csrf_token]').inputValue();
        const forbidden=await page.request.post(fixture.base+'/admin/dashboard.php',{
            multipart:{csrf_token:csrf,action:'assign',content:'trail:'+id,'targets[]':'students:p3'}
        });
        assert.ok((await forbidden.text()).includes('Objektet hittades inte.'));
        const records=Object.values(readClassroom().assignments).filter(assignment=>assignment.kind==='trail');
        assert.equal(records.length,1);
        assert.equal(records[0].target_type,'students');
        assert.equal(records[0].target_id,'p1');
        assert.equal(records[0].content_id,id);

        await page.goto(fixture.base+'/admin/dashboard.php?kind=trail');
        await row.getByRole('button',{name:'Statistik',exact:true}).click();
        const stats=page.getByRole('dialog',{name:'Statistik – Vattnets väg'});
        const progress=await stats.getByRole('link',{name:'Följ upp Elev Alex Lind'}).getAttribute('href');
        assert.match(progress,/^followup.php\?assignment=/);
        const classView=await page.request.get(fixture.base+'/admin/class.php?id=c1&assignment='+records[0].id);
        assert.ok((await classView.text()).includes('utdelad till enskild elev'));
        await stats.getByRole('button',{name:'Stäng'}).click();
        await page.context().grantPermissions(['clipboard-read','clipboard-write']);
        const qrButton= row.getByRole('button',{name:'QR-kod',exact:true});
        await qrButton.hover();
        assert.equal(await qrButton.locator('xpath=..').locator('.action-tooltip').evaluate(node=>getComputedStyle(node).visibility),'visible');
        await qrButton.click();
        const qr=page.getByRole('dialog',{name:'Vattnets väg'});
        const qrUrl=await qr.getByRole('link',{name:'Elevlänk'}).getAttribute('href');
        assert.equal(qrUrl,fixture.base+'/student/?trail='+id);
        assert.match(await qr.getByRole('img').getAttribute('src'),/^data:image\/png;base64,/);
        await qr.getByRole('button',{name:'Kopiera QR-koden som bild'}).click();
        await qr.getByText('QR-koden är kopierad.').waitFor();
        assert.equal(await page.evaluate(async()=> (await navigator.clipboard.read()).some(item=>item.types.includes('image/png'))),true);
        await page.screenshot({path:shot('visual-qr-ipad.png')});

        const alex=await pupil(browser,'Blå Ek Vind',qrUrl);
        assert.match(alex.url(),/play\/larstig\.php\?id=/);
        await alex.getByRole('link',{name:'Hem',exact:true}).click();
        await alex.getByRole('heading',{name:'Vattnets väg'}).waitFor();
        const assignedQuiz=alex.locator('#assignments li').filter({has:alex.getByRole('heading',{name:'Nytt vattenquiz',exact:true})});
        const startQuiz=await assignedQuiz.locator('a.assignment-action').getAttribute('href');
        assert.equal(startQuiz,'open.php?assignment='+quizAssignment.id);
        await assignedQuiz.locator('a.assignment-title-link').click();
        await alex.waitForURL(/\/play\/quiz\.php/);
        const [activity]=await Promise.all([
            alex.waitForResponse(response=>new URL(response.url()).pathname==='/api/classroom-activity.php'),
            alex.getByRole('button',{name:'Växter gör socker av ljus',exact:true}).click()
        ]);
        assert.equal(activity.status(),200);
        await alex.getByText('Resultatet är sparat.',{exact:true}).waitFor();
        await alex.goto(fixture.base+'/student/');
        assert.match(await assignedQuiz.locator('.status').textContent(),/^Klart/);
        await alex.screenshot({path:shot('visual-pupil-home-mobile.png')});
        await qr.getByRole('button',{name:'Stäng'}).click();
        await page.screenshot({path:shot('visual-library-ipad.png')});
        const kim=await pupil(browser,'Röd Bok Is',fixture.base+'/student/');
        assert.equal(await kim.getByRole('heading',{name:'Vattnets väg'}).count(),0);
        assert.equal(await kim.getByRole('heading',{name:'Nytt vattenquiz',exact:true}).count(),0);
        const unavailable=await kim.request.get(fixture.base+'/student/'+startQuiz);
        assert.equal(unavailable.status(),403);
        await page.setViewportSize({width:390,height:844});
        await row.getByRole('button',{name:'Dela igen',exact:true}).click();
        await page.getByRole('dialog',{name:'Vattnets väg'}).getByRole('button',{name:'Enskilda elever'}).click();
        // Alex har den redan och är förkryssad; rutan räknar nytt och pågående var för sig.
        assert.equal(await controls.getByRole('checkbox',{name:/Alex Lind/}).isChecked(),true);
        await controls.getByRole('button',{name:'Klasser'}).click();
        await controls.getByRole('checkbox',{name:/6A/}).check();
        assert.equal(await controls.locator('#share-count').textContent(),'1 ny · 1 igång');
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth),true);
        await submit(page,'Dela',controls);
        assert.equal(Object.keys(readClassroom().assignments).length,3);
        await alex.reload();
        assert.equal(await alex.getByRole('heading',{name:'Vattnets väg'}).count(),1);
        await kim.reload();
        assert.equal(await kim.getByRole('heading',{name:'Vattnets väg'}).count(),1);
        assert.deepEqual(errors,[]);
        console.log('PASS: visual library, quiz/trail publication, individual sharing, crop and reorder, PNG clipboard and pupil login');
    } finally { await browser.close(); }
})().catch(err=>{console.error(err);process.exitCode=1;}).finally(()=>{
    fixture.stop();
    setTimeout(()=>fs.rmSync(dbDir,{recursive:true,force:true}),350);
});
