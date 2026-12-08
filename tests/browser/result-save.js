// Real HTTP writes followed by lost responses must remain one result after retry.
const fs=require('node:fs'), path=require('node:path');
const {startFixture,shot,launch}=require('./fixture');
const fx=startFixture(); let browser;
(async()=>{
    await fx.ready(); browser=await launch(); const page=await browser.newPage();
    fs.writeFileSync(path.join(fx.dir,'save-check.html'),`<!doctype html><html lang="sv"><head><meta charset="utf-8"><link rel="stylesheet" href="assets/classroom.css"><script src="engine/result-save.js"></script></head><body class="classroom"><main><h1>Syntetisk sparningskontroll</h1><button id="save">Spara resultat</button></main><script>
    document.getElementById('save').onclick=()=>QuizSave.send('api/save-result.php',{quiz_id:'q_sort',student_name:'Robot',student_id:null,score:1,total:1,errors:[]});
    </script></body></html>`);
    let checks=0;
    function check(value,message){if(!value)throw new Error(message);checks++;}
    const results=()=>JSON.parse(fs.readFileSync(path.join(fx.dir,'data/quizzes.json'),'utf8')).q_sort.results;
    for(const failure of ['lost-response','server','session']) {
        await page.goto(fx.base+'/save-check.html'); let calls=0; const bodies=[];
        await page.route('**/api/save-result.php',async route=>{
            bodies.push(route.request().postData());
            if(++calls===1){
                if(failure==='lost-response'){await route.fetch();await route.abort();}
                else await route.fulfill({status:failure==='session'?401:503,contentType:'application/json',body:'{"error":"Synthetic failure"}'});
            } else await route.continue();
        });
        const before=results().length;
        await page.click('#save');
        await page.getByText('Resultatet är inte sparat.',{exact:false}).waitFor();
        if(failure==='lost-response')check(results().length===before+1,'Lost response did not commit upstream');
        await page.screenshot({path:shot('save-'+failure+'.png'),fullPage:true});
        await page.getByRole('button',{name:'Försök spara igen'}).click();
        await page.getByText('Resultatet är sparat.',{exact:true}).waitFor();
        check(results().length===before+1,'Retry duplicated result: '+failure);
        check(bodies.length===2 && bodies[0]===bodies[1],'Retry changed request identity');
        await page.unroute('**/api/save-result.php');
    }
    await page.screenshot({path:shot('save-confirmed.png'),fullPage:true});
    await page.goto(fx.base+'/index.php');
    await page.fill('input[name=username]','fixture'); await page.fill('input[name=password]','pw');
    await Promise.all([page.waitForNavigation(),page.locator('form button').click()]);
    await page.getByRole('heading',{name:'Innehåll',exact:true}).waitFor();
    await page.screenshot({path:shot('dashboard-current.png'),fullPage:true});
    check(await page.locator('link[href="../assets/vendor/tailwind-3.4.19.css"]').count()===1,'Dashboard did not use local CSS');

    const quizFile=path.join(fx.dir,'data/quizzes.json');
    const quizzes=JSON.parse(fs.readFileSync(quizFile,'utf8'));
    const pupils=[
        {id:'alva',name:'Alva',score:2,total:2,errors:2,timestamp:'2026-12-01T10:00:00Z',time_seconds:125},
        {id:'asa',name:'Åsa',score:10,total:20,errors:10,timestamp:'2026-12-02T10:00:00Z',time_seconds:65},
        {id:'osten',name:'Östen',score:1,total:4,errors:1,time_seconds:75}
    ];
    quizzes.q_fact.results=pupils.map(p=>({student_name:p.name,student_id:p.id,score:p.score,total:p.total,timestamp:p.timestamp}));
    fs.writeFileSync(quizFile,JSON.stringify(quizzes));
    fs.writeFileSync(path.join(fx.dir,'data/classroom.json'),JSON.stringify({
        classes:{test:{id:'test',teacher_id:'t1',name:'Testklass'}},
        students:Object.fromEntries(pupils.map(p=>[p.id,{id:p.id,name:p.name,teacher_id:'t1',class_id:'test'}]))
    }));
    fs.writeFileSync(path.join(fx.dir,'data/stats.json'),JSON.stringify({q_fact:{
        total_attempts:3,completed:3,avg_time_seconds:88,avg_errors:4,
        attempts:pupils.map(p=>({student_name:p.name,errors:p.errors,time_seconds:p.time_seconds,timestamp:p.timestamp,completed:true}))
    }}));
    const readNames=table=>table.locator('tbody tr td:first-child').allTextContents().then(cells=>cells.map(c=>c.trim()).join('|'));
    await page.goto(fx.base+'/admin/stats.php?id=q_fact&class=test');
    const perPupil=page.locator('.quiz-result-table').first();
    const recent=page.locator('.quiz-result-table').last();
    const name=perPupil.getByRole('button',{name:'Elev',exact:true});
    await name.press('Enter');
    check(await readNames(perPupil)==='Alva|Åsa|Östen','Pupil names are not sorted in Swedish alphabetical order');
    await name.press('Space');
    check(await readNames(perPupil)==='Östen|Åsa|Alva','Pupil name sort did not reverse');
    await perPupil.getByRole('button',{name:'Senaste resultat',exact:true}).click();
    check(await readNames(perPupil)==='Alva|Åsa|Östen','Scores should sort by proportion correct');
    const timestamp=recent.getByRole('button',{name:'Tidpunkt',exact:true});
    await timestamp.click();
    check(await readNames(recent)==='Åsa|Alva|Östen','Most recent results should sort first, with unknown dates last');
    await timestamp.click();
    check(await readNames(recent)==='Alva|Åsa|Östen','Oldest results should sort first, with unknown dates last');
    check(await readNames(perPupil)==='Alva|Åsa|Östen','Sorting recent results affected another table');
    await page.screenshot({path:shot('quiz-result-column-sort.png'),fullPage:true});

    await page.goto(fx.base+'/stats.php?quiz_id=q_fact');
    await page.locator('#tab-attempts').click();
    const attempts=page.locator('#attempts-table');
    const errors=attempts.getByRole('button',{name:'Antal fel',exact:true});
    await errors.click();
    check(await readNames(attempts)==='Åsa|Alva|Östen','Attempts should sort by numeric error count');
    check(await page.locator('#sort-attempts').inputValue()==='errors-desc','Sort menu did not reflect the clicked heading');
    await page.locator('#sort-attempts').selectOption('time-asc');
    check(await readNames(attempts)==='Åsa|Östen|Alva','Sort menu should order durations by seconds');
    check(await attempts.getByRole('button',{name:'Tid',exact:true}).locator('..').getAttribute('aria-sort')==='ascending','The active heading did not reflect the sort menu');
    await browser.close(); console.log(`PASS: ${checks} result retry and sorting browser checks`);
})().catch(error=>{console.error('FAIL:',error);process.exitCode=1;}).finally(async()=>{if(browser)await browser.close();fx.stop();});
