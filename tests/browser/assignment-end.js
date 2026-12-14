// Avsluta och återuppta flera utdelningar i klassvyn, och kontrollera att de
// hamnar under Tidigare uppgifter hos eleven. Kör mot den syntetiska
// klassfixturen från tests/classroom-http.test.py --serve.
const fs=require('fs'),path=require('path'),{spawn}=require('child_process');
const {shot,launch}=require('./fixture');
const repo=path.resolve(__dirname,'../..');
let checks=0;
const check=(c,m)=>{ if(!c) throw new Error(m); checks++; };

function startFixture() {
  return new Promise((resolve,reject)=>{
    const proc=spawn('python',[path.join(repo,'tests/classroom-http.test.py'),'--serve'],{cwd:repo});
    let out='';
    proc.stdout.on('data',d=>{ out+=d; const m=out.match(/^\{.*"url".*\}$/m); if (m) resolve({proc,info:JSON.parse(m[0])}); });
    proc.stderr.on('data',d=>process.stderr.write(d));
    proc.on('exit',code=>reject(new Error('fixture exited '+code+': '+out)));
  });
}

(async()=>{
  const {proc,info}=await startFixture();
  const base=info.url, fixture=info.fixture;
  const state=()=>JSON.parse(fs.readFileSync(path.join(fixture,'data/classroom.json'),'utf-8'));
  const browser=await launch();
  try {
    const teacher=await (await browser.newContext()).newPage();
    teacher.setDefaultTimeout(10000);
    let lastDialog='';
    teacher.on('dialog',d=>{ lastDialog=d.message(); d.accept(); });
    await teacher.goto(base+'/index.php');
    await teacher.fill('input[name=username]','fixture'); await teacher.fill('input[name=password]','fixture-pass');
    await Promise.all([teacher.waitForNavigation(), teacher.locator('form button, form input[type=submit]').first().click()]);

    const robin=Object.values(state().students).find(s=>s.name==='Robin Demo');
    const classId=robin.class_id;
    await teacher.goto(base+'/admin/class.php?id='+encodeURIComponent(classId));
    const picks=teacher.locator('#bulk-assignments').first();
    const boxes=teacher.locator('input.apick');
    const total=await boxes.count();
    check(total>=2,'the class view listed fewer than two assignments');

    // Nothing picked: the form says so instead of writing.
    await teacher.getByRole('button',{name:'Avsluta valda',exact:true}).click();
    await teacher.waitForTimeout(300);
    check(/Markera minst en utdelning/.test(lastDialog),'An empty pick did not warn the teacher: '+lastDialog);
    check(Object.values(state().assignments).every(a=>!a.ended),'An empty pick ended something anyway');

    // Utdelat och resultat har samma toppruta, över hela listan.
    await teacher.goto(base+'/admin/classes.php#panel-overview');
    const overview=teacher.locator('#pick-all-assignments');
    await overview.check();
    const marked=await teacher.locator('input.apick:checked').count();
    check(marked===await teacher.locator('input.apick').count() && marked>0,'The overview select all missed rows');
    await teacher.goto(base+'/admin/class.php?id='+encodeURIComponent(classId));

    // Select all, then end every assignment the class can see in one action.
    await teacher.locator('#pick-all-assignments').check();
    check(await boxes.nth(0).isChecked() && await boxes.nth(total-1).isChecked(),'Select all missed a row');
    await teacher.screenshot({path:shot('assignment-end-picks.png'),fullPage:true});
    await Promise.all([teacher.waitForNavigation(), teacher.getByRole('button',{name:'Avsluta valda',exact:true}).click()]);
    const notice=await teacher.locator('.notice').first().innerText();
    check(/utdelning(ar)? är avslutad/.test(notice),'No receipt after ending: '+notice);
    check((await teacher.locator('body').innerText()).includes('Avslutad'),'The class list did not mark the rows as ended');
    const ended=Object.values(state().assignments).filter(a=>a.ended).length;
    check(ended>=total,'Not every picked assignment was ended');

    // The pupil keeps them, under Tidigare uppgifter.
    const pupil=await (await browser.newContext()).newPage();
    pupil.setDefaultTimeout(10000);
    await pupil.goto(base+'/student/');
    await pupil.fill('input[name=code]',robin.code); await pupil.fill('input[name=pin]',info.student_pin);
    await Promise.all([pupil.waitForNavigation(), pupil.locator('button[type=submit]').first().click()]);
    const past=pupil.locator('details.past-work');
    await past.waitFor();
    check(await pupil.locator('#assignments li:not([hidden])').count()===0,'An ended assignment stayed in the pupil list');
    // Nothing left to do today, so the section starts open and says so.
    check((await pupil.locator('body').innerText()).includes('Inget att göra just nu'),'The pupil got no word about the empty list');
    check(await past.locator('.past-list li').first().isVisible(),'Tidigare uppgifter was not open when the list was empty');
    await pupil.screenshot({path:shot('assignment-end-pupil.png'),fullPage:true});
    // Every shelved assignment still opens. Fetched rather than clicked: one of
    // them is a PDF, and a download aborts the navigation instead of finishing it.
    const links=await past.locator('.past-list a.assignment-action').evaluateAll(as=>as.map(a=>a.getAttribute('href')));
    check(links.length>0,'Tidigare uppgifter held no openable assignment');
    for (const href of links) {
      const answer=await pupil.request.get(base+'/student/'+href);
      check(answer.ok(),'An ended assignment would not open: '+href+' gave '+answer.status());
    }

    // Resume one and it returns to the list.
    await teacher.goto(base+'/admin/class.php?id='+encodeURIComponent(classId));
    await teacher.locator('input.apick').first().check();
    await Promise.all([teacher.waitForNavigation(), teacher.getByRole('button',{name:'Återuppta valda',exact:true}).click()]);
    check(/igång igen/.test(await teacher.locator('.notice').first().innerText()),'No receipt after resuming');
    await pupil.goto(base+'/student/');
    check(await pupil.locator('#assignments li:not([hidden])').count()===1,'The resumed assignment did not come back');
    // With something current in the list, Tidigare starts collapsed below it.
    const shelf=pupil.locator('details.past-work');
    check(!await shelf.locator('.past-list').first().isVisible(),'Tidigare uppgifter was not collapsed');
    await shelf.locator('summary').click();
    check(await shelf.locator('.past-list li').first().isVisible(),'Tidigare uppgifter did not open');
    await pupil.screenshot({path:shot('assignment-end-pupil-mixed.png'),fullPage:true});

    // Samma åtgärd från Uppföljning, på den öppnade utdelningen.
    const current=Object.entries(state().assignments).find(([,a])=>!a.ended)[0];
    await teacher.goto(base+'/admin/followup.php?assignment='+encodeURIComponent(current));
    const endOne=teacher.getByRole('button',{name:'Avsluta utdelningen',exact:true});
    check(await endOne.isVisible(),'Uppföljningen erbjöd inget avslut');
    await teacher.screenshot({path:shot('assignment-end-followup.png'),fullPage:true});
    await Promise.all([teacher.waitForNavigation(), endOne.click()]);
    check(/Avsluta utdelningen\? Eleverna hittar den under Tidigare/.test(lastDialog),'The follow-up view did not warn before ending: '+lastDialog);
    check(/utdelning är avslutad/.test(await teacher.locator('.notice').first().innerText()),'No receipt in the follow-up view');
    check(state().assignments[current].ended,'The follow-up view did not end the assignment');
    check((await teacher.locator('.workflow-heading').first().innerText()).includes('Avslutad'),'The follow-up heading did not say Avslutad');
    // Och tillbaka igen, från samma plats.
    await Promise.all([teacher.waitForNavigation(), teacher.getByRole('button',{name:'Återuppta utdelningen',exact:true}).click()]);
    check(!state().assignments[current].ended,'The follow-up view did not resume the assignment');

    console.log(`PASS: ${checks} assignment end checks`);
  } catch(e) { console.error('FAIL:',e.stack||e.message); process.exitCode=1; }
  finally {
    await browser.close();
    // The fixture's python process owns the PHP server; stop the whole tree.
    try { require('child_process').execFileSync('taskkill',['/PID',String(proc.pid),'/T','/F'],{stdio:'ignore'}); } catch { proc.kill(); }
    if (path.basename(fixture).startsWith('quiz-classroom-') && path.resolve(path.dirname(fixture))===path.resolve(require('os').tmpdir()))
      setTimeout(()=>{ try { fs.rmSync(fixture,{recursive:true,force:true}); } catch {} },400);
    setTimeout(()=>process.exit(),800);
  }
})();
