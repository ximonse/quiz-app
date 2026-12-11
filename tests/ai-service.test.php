<?php
// Entirely synthetic temp storage: never load the real config.local.php or data.
$root=dirname(__DIR__); $fixture=sys_get_temp_dir().'/quiz-ai-test-'.bin2hex(random_bytes(8));
mkdir($fixture.'/data',0755,true); mkdir($fixture.'/ai',0755,true); mkdir($fixture.'/includes',0755,true);
copy($root.'/config.php',$fixture.'/config.php');
foreach (glob($root.'/ai/*.php') as $file) copy($file,$fixture.'/ai/'.basename($file));
// ai/classroom-service.php reaches into includes/, so the sandbox needs those too.
// DATA_DIR stays $fixture/data because config.php is loaded from the fixture.
foreach (glob($root.'/includes/*.php') as $file) copy($file,$fixture.'/includes/'.basename($file));
register_shutdown_function(function () use ($fixture) {
    $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
    rmdir($fixture);
});
require $fixture.'/config.php'; require $fixture.'/ai/tools.php';
$passed=0;
function check($condition,string $message): void { global $passed; if (!$condition) throw new RuntimeException($message); $passed++; }
function rejects(callable $operation,int $status): void {
    try { $operation(); } catch (QuizAiError $e) { check($e->status===$status,'Wrong rejection status: '.$e->getMessage()); return; }
    throw new RuntimeException('Expected rejection.');
}
$actor=['teacher_id'=>'teacher-a','name'=>'Test','write'=>true];
$readonly=array_replace($actor,['write'=>false]); $other=array_replace($actor,['teacher_id'=>'teacher-b']);
writeJSON(TEACHERS_FILE,['teacher-a'=>['active'=>true,'name'=>'Test'],'teacher-b'=>['active'=>true,'name'=>'Other']]);
writeJSON(QUIZZES_FILE,[]);
require_once $fixture.'/ai/analytics-tools.php';
$analytics=['teacher_id'=>'teacher-a','scope'=>'analytics','write'=>false];
$analyticsKey=aiIssueToken('teacher-a','Analytics test',true,'analytics');
check(aiRead(aiTokenFile())[$analyticsKey['id']]['write']===false,'Analytics key allowed writing.');
check(analyticsCall($analytics,'analytics_quizzes',[])===['quizzes'=>[]],'Unexpected quiz list.');
rejects(fn()=>analyticsCall(array_replace($analytics,['scope'=>'teacher']),'analytics_quizzes',[]),403);
rejects(fn()=>analyticsCall(array_replace($analytics,['write'=>true]),'analytics_quizzes',[]),403);
rejects(fn()=>analyticsCall($analytics,'teacher_quiz_results',['id'=>'test']),404);
rejects(fn()=>analyticsCall($analytics,'analytics_quizzes',['student_id'=>'test']),400);
foreach(analyticsTools() as $tool) check($tool['annotations']['readOnlyHint']===true,'Analytics tool not read-only.');

$quiz=['title'=>'Ramp och hävstång','type'=>'fact','items'=>[
    ['concept'=>'Vilken maskin är en ramp?','description'=>'Lutande plan','wrong_options'=>['Hjul','Skruv','Hävstång']],
    ['concept'=>'Vad använder en gungbräda?','description'=>'Hävstång','wrong_options'=>['Hjul','Skruv','Lutande plan']]
]];
$args=['quiz'=>$quiz,'approved'=>true,'request_id'=>'create-test-0001'];
check(!in_array('approved',aiTools()[3]['inputSchema']['required'],true),'AI creation still requires Markdown approval.');
rejects(fn()=>aiCall($readonly,'quiz_create',$args),403);
$preview=aiCall($actor,'quiz_preview',['quiz'=>$quiz]);
check(!$preview['saved'] && count(aiRead(QUIZZES_FILE))===0,'Preview saved data.');
$tagQuiz=array_replace($quiz,['tags'=>"Årskurs 5; Enkla maskiner\n#NO#Teknik, årskurs 5"]);
$tagPreview=aiCall($actor,'quiz_preview',['quiz'=>$tagQuiz]);
check($tagPreview['quiz']['tags']==='Årskurs 5,Enkla maskiner,#NO,#Teknik','Quiz tags lost separators, phrases or case-insensitive deduplication.');
$created=aiCall($actor,'quiz_create',$args);
check($created['student_url']===null && $created['publication']==='draft' && str_contains($created['review_url'],'/admin/review.php?id=q_'),'New quiz was published instead of saved for review.');
rejects(fn()=>aiStudentQuiz(aiRead(QUIZZES_FILE)[$created['id']]),403);
check(str_contains($created['markdown'],'Rätt svar: Lutande plan'),'Missing answer in Markdown.');
$repeat=aiCall($actor,'quiz_create',$args);
check($created['id']===$repeat['id'] && count(aiRead(QUIZZES_FILE))===1,'Retry duplicated quiz.');
$changed=$quiz; $changed['title']='Changed';
rejects(fn()=>aiCall($actor,'quiz_create',array_replace($args,['quiz'=>$changed])),409);
check(aiCall($other,'quiz_search',[])['total_count']===0,'Cross-account search leak.');
rejects(fn()=>aiCall($other,'quiz_get',['id'=>$created['id']]),404);
aiUpdate(QUIZZES_FILE,function (&$quizzes) use ($created) { $quizzes[$created['id']]['results'][]=['student_name'=>'Synthetic student']; $quizzes[$created['id']]['extra']='preserve'; });
$fetched=aiCall($actor,'quiz_get',['id'=>$created['id']]);
check(!str_contains(json_encode($fetched),'Synthetic student') && !isset($fetched['quiz']['results']),'Results leaked.');
check($fetched['revision']===$created['revision'],'Student results changed content revision.');
$edit=$fetched['quiz']; $edit['title']='Godkänt nytt namn';
$update=['id'=>$created['id'],'revision'=>$fetched['revision'],'quiz'=>$edit,'approved'=>true,'request_id'=>'update-test-0001'];
$saved=aiCall($actor,'quiz_update',$update);
check(aiRead(QUIZZES_FILE)[$created['id']]['extra']==='preserve' && count(aiRead(QUIZZES_FILE)[$created['id']]['results'])===1,'Update lost data.');
check(aiCall($actor,'quiz_update',$update)['id']===$created['id'],'Update retry failed.');
$update['request_id']='update-test-0002'; rejects(fn()=>aiCall($actor,'quiz_update',$update),409);
rejects(fn()=>aiCall($other,'quiz_update',array_replace($update,['revision'=>$saved['revision']])),404);
$bad=$quiz; $bad['items'][0]['wrong_options'][0]='Lutande plan'; rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$bad]),400);
$bad=$quiz; $bad['teacher_id']='teacher-b'; rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$bad]),400);
$bad=$quiz; $bad['items'][0]['image']=['file'=>'../../config.local.php','alt'=>'test']; rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$bad]),400);
// 1x1 valid PNG tests raster handling without requiring GD.
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jD6sAAAAASUVORK5CYII=');
$uploaded=aiCall($actor,'quiz_upload_image',['base64'=>base64_encode($png)]);
check(aiImageName($uploaded['image']) && is_file(IMAGE_DIR.$uploaded['image']),'Image was not stored.');
$illustrated=$quiz; $illustrated['items'][0]['image']=['file'=>$uploaded['image'],'alt'=>'En ramp'];
$imagePreview=aiCall($actor,'quiz_preview',['quiz'=>$illustrated]);
check(str_contains($imagePreview['markdown'],'![En ramp]('),'Image missing from draft.');
rejects(fn()=>aiCall($other,'quiz_preview',['quiz'=>$illustrated]),400);
rejects(fn()=>aiCall($actor,'quiz_upload_image',['base64'=>base64_encode('<?php echo 1; ?>')]),400);
rejects(fn()=>aiCall($actor,'quiz_upload_image',['base64'=>'!invalid']),400);
rejects(fn()=>aiCall($readonly,'quiz_upload_image',['base64'=>base64_encode($png)]),403);
// Legacy quizzes keep old URLs and settings; API edits do not migrate them.
$legacy=['id'=>'aabbccdd','title'=>'Gammalt quiz','type'=>'fact','teacher_id'=>'teacher-a','answer_mode'=>'hybrid',
    'questions'=>[['question'=>'Vad är en ramp?','answer'=>'Lutande plan','options'=>['Lutande plan','Hjul','Skruv','Hävstång']]], 'legacy_extra'=>true];
aiUpdate(QUIZZES_FILE,function (&$quizzes) use ($legacy) { $quizzes[$legacy['id']]=$legacy; });
$old=aiCall($actor,'quiz_get',['id'=>$legacy['id']]); $old['quiz']['title']='Ändrat gammalt quiz';
$oldSaved=aiCall($actor,'quiz_update',['id'=>$legacy['id'],'revision'=>$old['revision'],'quiz'=>$old['quiz'],'approved'=>true,'request_id'=>'legacy-update-01']);
check($oldSaved['publication']==='pending' && aiRead(QUIZZES_FILE)[$legacy['id']]['title']==='Gammalt quiz','Legacy edits changed the published version.');
$oldPublished=aiPublishQuiz($legacy['id'],'teacher-a',$oldSaved['revision']);
check(str_ends_with($oldPublished['student_url'],'/q/aabbccdd.html'),'Legacy link changed.');
check(aiRead(QUIZZES_FILE)[$legacy['id']]['answer_mode']==='hybrid' && !isset(aiRead(QUIZZES_FILE)[$legacy['id']]['items']),'Legacy storage changed.');
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$issued=aiIssueToken('teacher-a','Test key',true); $_SERVER['HTTP_AUTHORIZATION']='Bearer '.$issued['secret'];
check(aiAuthenticate()['teacher_id']==='teacher-a','Authentication failed.');
check(!str_contains(file_get_contents(aiTokenFile()),$issued['secret']),'Plaintext token stored.');
$_SERVER['HTTP_ORIGIN']='https://evil.example'; rejects(fn()=>aiAuthenticate(),403); unset($_SERVER['HTTP_ORIGIN']);
aiUpdate(aiTokenFile(),function (&$tokens) use ($issued) { $tokens[$issued['id']]['revoked']=true; });
rejects(fn()=>aiAuthenticate(),401);
$_SERVER['HTTP_AUTHORIZATION']='Bearer unknown'; rejects(fn()=>aiAuthenticate(),401);
$before=file_get_contents(QUIZZES_FILE); file_put_contents(QUIZZES_FILE,'{broken');
rejects(fn()=>aiCall($actor,'quiz_create',array_replace($args,['request_id'=>'corrupt-data-test'])),503);
check(file_get_contents(QUIZZES_FILE)==='{broken','Corrupt storage overwritten.');
file_put_contents(QUIZZES_FILE,$before);
check(aiCall($actor,'quiz_search',['query'=>'Godkänt','limit'=>1])['total_count']===1,'Search filter failed.');

$draft=aiCall($actor,'quiz_get',['id'=>$created['id']]);
rejects(fn()=>aiPublishQuiz($created['id'],'teacher-b',$draft['revision']),404);
$published=aiPublishQuiz($created['id'],'teacher-a',$draft['revision']);
check($published['publication']==='published' && $published['student_url']!==null,'Publication failed.');
$edit=$published['quiz']; $edit['title']='Nya frågor under granskning';
$pending=aiCall($actor,'quiz_update',['id'=>$created['id'],'revision'=>$published['revision'],'quiz'=>$edit,'request_id'=>'pending-edit-001']);
check($pending['publication']==='pending' && $pending['student_url']===null,'Published edit was not staged.');
check(aiStudentQuiz(aiRead(QUIZZES_FILE)[$created['id']])['title']==='Godkänt nytt namn','Student saw unreviewed changes.');
check(aiCall($actor,'quiz_get',['id'=>$created['id']])['quiz']['title']==='Nya frågor under granskning','Teacher cannot read pending changes.');
rejects(fn()=>aiPublishQuiz($created['id'],'teacher-a',$published['revision']),409);
$republished=aiPublishQuiz($created['id'],'teacher-a',$pending['revision']);
check(aiStudentQuiz(aiRead(QUIZZES_FILE)[$created['id']])['title']==='Nya frågor under granskning','Published edits were not visible.');
check(count(aiRead(QUIZZES_FILE)[$created['id']]['results'])===1,'Publishing lost student results.');
rejects(fn()=>aiCall($actor,'quiz_publish',['id'=>$created['id']]),400);
// MCP publication is explicit, owner-scoped, revision-safe and retry-safe.
check(!in_array('quiz_publish',array_column(aiTools(false),'name'),true),'Read-only token advertises publication.');
$target=aiCall($actor,'quiz_create',['quiz'=>$quiz,'request_id'=>'publish-target-01']);
$publishArgs=['id'=>$target['id'],'revision'=>$target['revision'],'approved'=>true,'request_id'=>'publish-request-01'];
rejects(fn()=>aiCall($readonly,'quiz_publish',$publishArgs),403);
rejects(fn()=>aiCall($other,'quiz_publish',$publishArgs),404);
foreach ([false,1,'true',null] as $approval) rejects(fn()=>aiCall($actor,'quiz_publish',array_replace($publishArgs,['approved'=>$approval])),403);
rejects(fn()=>aiCall($actor,'quiz_publish',array_replace($publishArgs,['revision'=>'bad'])),400);
rejects(fn()=>aiCall($actor,'quiz_publish',array_replace($publishArgs,['request_id'=>'bad'])),400);
$beforePublish=aiRead(QUIZZES_FILE)[$target['id']];
rejects(fn()=>aiCall($actor,'quiz_publish',array_replace($publishArgs,['revision'=>str_repeat('0',64)])),409);
check(aiRead(QUIZZES_FILE)[$target['id']]===$beforePublish,'Rejected publication mutated data.');
aiUpdate(QUIZZES_FILE,function (&$quizzes) use ($target) {
    $quizzes[$target['id']]['results']=[['student_name'=>'Private publish result']];
    $quizzes[$target['id']]['custom_field']='keep';
});
$toolPublished=aiCall($actor,'quiz_publish',$publishArgs);
check($toolPublished['publication']==='published' && $toolPublished['student_url']!==null,'MCP publication did not return student link.');
check(!str_contains(json_encode($toolPublished),'Private publish result'),'MCP publication leaked student data.');
$storedPublished=aiRead(QUIZZES_FILE)[$target['id']];
check(count($storedPublished['results'])===1 && $storedPublished['custom_field']==='keep','MCP publication lost unrelated data.');
$publishRetry=aiCall($actor,'quiz_publish',$publishArgs);
check($publishRetry['revision']===$toolPublished['revision'] && aiRead(QUIZZES_FILE)[$target['id']]===$storedPublished,'Publication retry changed data.');
rejects(fn()=>aiCall($actor,'quiz_publish',array_replace($publishArgs,['revision'=>$toolPublished['revision']])),409);
rejects(fn()=>aiCall($actor,'quiz_publish',array_replace($publishArgs,['id'=>$created['id']])),409);
$laterDoc=$toolPublished['quiz']; $laterDoc['title']='Not approved later edit';
$later=aiCall($actor,'quiz_update',['id'=>$target['id'],'revision'=>$toolPublished['revision'],'quiz'=>$laterDoc,'request_id'=>'publish-later-edit']);
$laterStored=aiRead(QUIZZES_FILE)[$target['id']];
check(aiCall($actor,'quiz_publish',$publishArgs)['publication']==='pending' && aiRead(QUIZZES_FILE)[$target['id']]===$laterStored,'Retry published later unapproved changes.');
rejects(fn()=>aiCall($actor,'quiz_publish',array_replace($publishArgs,['request_id'=>'publish-stale-request'])),409);
$laterPublished=aiCall($actor,'quiz_publish',['id'=>$target['id'],'revision'=>$later['revision'],'approved'=>true,'request_id'=>'publish-later-request']);
check($laterPublished['quiz']['title']===$laterDoc['title'] && !isset(aiRead(QUIZZES_FILE)[$target['id']]['pending_document']),'MCP failed to publish pending edits.');
$legacyRead=aiCall($actor,'quiz_get',['id'=>$legacy['id']]);
$legacyToolPublished=aiCall($actor,'quiz_publish',['id'=>$legacy['id'],'revision'=>$legacyRead['revision'],'approved'=>true,'request_id'=>'publish-legacy-request']);
check(str_ends_with($legacyToolPublished['student_url'],'/q/aabbccdd.html') && !isset(aiRead(QUIZZES_FILE)[$legacy['id']]['items']),'MCP publication changed legacy format or URL.');
$secondImage=aiStoreImage($png,'teacher-a');
$pictureQuiz=['title'=>'Bildval','type'=>'image_choice','items'=>[['question'=>'Vilken visar en ramp?',
    'choices'=>[['id'=>'a','image'=>['file'=>$uploaded['image'],'alt'=>'Bild A','crop'=>['x'=>70,'y'=>25,'zoom'=>150]],'correct'=>true],
                ['id'=>'b','image'=>['file'=>$secondImage['image'],'alt'=>'Bild B'],'correct'=>false]]]]];
$picture=aiCall($actor,'quiz_create',['quiz'=>$pictureQuiz,'request_id'=>'image-quiz-0001']);
check($picture['publication']==='draft' && str_contains($picture['markdown'],'Bild 1 — **Rätt**'),'Image quiz creation/Markdown failed.');
check(aiCall($actor,'quiz_get',['id'=>$picture['id']])['quiz']['items'][0]['choices'][0]['image']['crop']===['x'=>70,'y'=>25,'zoom'=>150],
    'Image crop was not preserved.');
$invalidCrop=$pictureQuiz; $invalidCrop['items'][0]['choices'][0]['image']['crop']['zoom']=301;
rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$invalidCrop]),400);

rejects(fn()=>aiStudentQuiz(aiRead(QUIZZES_FILE)[$picture['id']],true),403);
$_SESSION['teacher_id']='teacher-a';
check(aiStudentQuiz(aiRead(QUIZZES_FILE)[$picture['id']],true)['type']==='image_choice','Owner cannot preview draft.');
unset($_SESSION['teacher_id']);
$invalid=$pictureQuiz; $invalid['items'][0]['choices'][0]['correct']=false;
rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$invalid]),400);
$invalid=$pictureQuiz; $invalid['items'][0]['choices']=array_fill(0,7,$invalid['items'][0]['choices'][0]);
rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$invalid]),400);
$invalid=$pictureQuiz; $invalid['items'][0]['choices'][1]['id']='a';
rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$invalid]),400);
rejects(fn()=>aiCall($other,'quiz_preview',['quiz'=>$pictureQuiz]),400);
$picturePublished=aiCall($actor,'quiz_publish',['id'=>$picture['id'],'revision'=>$picture['revision'],'approved'=>true,'request_id'=>'publish-image-request']);
check($picturePublished['publication']==='published' && aiStudentQuiz(aiRead(QUIZZES_FILE)[$picture['id']])['type']==='image_choice','MCP image quiz publication failed.');

$sortQuiz=['title'=>'Rikena','type'=>'sort','settings'=>['generate_flashcards'=>true],'items'=>[['question'=>'Vilket rike tillhör?','flashcard_prompt'=>'Vilket rike tillhör',
    'fields'=>[['id'=>'svamp','title'=>'Svampar','text'=>'Bryter ner'],['id'=>'vaxt','title'=>'','image'=>['file'=>$secondImage['image'],'alt'=>'Växter']]],
    'objects'=>[['id'=>'champinjon','text'=>'Champinjon','field'=>'svamp'],['id'=>'ek','image'=>['file'=>$uploaded['image'],'alt'=>'Ek'],'field'=>'vaxt'],['id'=>'sten','text'=>'Sten','field'=>null]]]]];
$sort=aiCall($actor,'quiz_create',['quiz'=>$sortQuiz,'request_id'=>'sort-quiz-0001']);
check($sort['publication']==='draft' && str_ends_with($sort['edit_url'],'/admin/sort-edit.php?id='.$sort['id']),'Sort quiz creation/edit URL failed.');
check(str_contains($sort['markdown'],'### Svampar — Bryter ner') && str_contains($sort['markdown'],'- Champinjon') && str_contains($sort['markdown'],"Hör inte till något fält\n\n- Sten"),'Sort Markdown failed.');
$sortRead=aiCall($actor,'quiz_get',['id'=>$sort['id']]);
check($sortRead['quiz']['items'][0]['objects'][2]['field']===null && $sortRead['quiz']['items'][0]['fields'][1]['image']['alt']==='Växter' && $sortRead['quiz']['settings']['generate_flashcards']===true,'Sort document was not preserved.');
$edited=$sortRead['quiz']; $edited['items'][0]['objects'][0]['text']='Kantarell';
$sortUpdated=aiCall($actor,'quiz_update',['id'=>$sort['id'],'revision'=>$sortRead['revision'],'quiz'=>$edited,'request_id'=>'sort-update-0001']);
check($sortUpdated['quiz']['items'][0]['objects'][0]['id']==='champinjon' && $sortUpdated['quiz']['items'][0]['objects'][0]['text']==='Kantarell','Sort update lost stable IDs.');
foreach ([
    fn(&$q)=>$q['items'][0]['objects'][0]['field']='djur',
    fn(&$q)=>$q['items'][0]['objects'][1]['id']='champinjon',
    fn(&$q)=>$q['items'][0]['objects'][0]['id']='svamp',
    fn(&$q)=>$q['items'][0]['fields']=array_fill(0,6,$q['items'][0]['fields'][0]),
    fn(&$q)=>$q['items'][0]['objects']=array_slice($q['items'][0]['objects'],0,1),
    fn(&$q)=>$q['items'][0]['objects'][0]['text']='',
    fn(&$q)=>$q['items'][0]['fields'][0]['title']='',
    fn(&$q)=>$q['items'][0]['objects'][0]['correct']=true,
] as $break) {
    $invalid=$sortQuiz; $break($invalid);
    check($invalid!==$sortQuiz,"Broken sort fixture did not change.");
    rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$invalid]),400);
}
$invalid=$sortQuiz; foreach ($invalid['items'][0]['objects'] as &$o) $o['field']=null; unset($o);
rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$invalid]),400);
$invalid=$sortQuiz; $invalid['items'][0]['objects']=array_map(fn($n)=>['id'=>"o$n",'text'=>"O$n",'field'=>'svamp'],range(1,13));
rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$invalid]),400);
$invalid=$sortQuiz; $invalid['settings']['reverse_enabled']=true;
rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$invalid]),400);
rejects(fn()=>aiCall($other,'quiz_preview',['quiz'=>$sortQuiz]),400);
$sortPublished=aiCall($actor,'quiz_publish',['id'=>$sort['id'],'revision'=>$sortUpdated['revision'],'approved'=>true,'request_id'=>'publish-sort-request']);
check($sortPublished['publication']==='published' && str_ends_with($sortPublished['student_url'],'/play/index.php?id='.$sort['id']) && aiStudentQuiz(aiRead(QUIZZES_FILE)[$sort['id']])['type']==='sort','MCP sort quiz publication failed.');
check(quizTypeRoute('sort')['player']==='sort-quiz.php' && quizTypeRoute('fact')['editor']==='edit.php' && quizTypeRoute(null)['label']==='faktaquiz','Type routes failed.');

$orderQuiz=['title'=>'Livets utveckling','type'=>'order','items'=>[['question'=>'Ordna från först till sist','orientation'=>'horizontal','labels'=>['start'=>'Först','end'=>'Sist'],
    'objects'=>[['id'=>'bakterier','text'=>'Bakterier'],['id'=>'fiskar','image'=>['file'=>$uploaded['image'],'alt'=>'Fiskar']],['id'=>'manniskor','text'=>'Människor']]]]];
$order=aiCall($actor,'quiz_create',['quiz'=>$orderQuiz,'request_id'=>'order-quiz-0001']);
check(str_ends_with($order['edit_url'],'/admin/order-edit.php?id='.$order['id']) && str_contains($order['markdown'],"Vågrät linje · Först → Sist\n\n1. Bakterier\n2. Fiskar\n3. Människor"),'Order quiz creation/Markdown failed.');
$orderRead=aiCall($actor,'quiz_get',['id'=>$order['id']]);
check($orderRead['quiz']['items'][0]['labels']===['start'=>'Först','middle'=>'','end'=>'Sist'] && $orderRead['quiz']['items'][0]['objects'][1]['image']['alt']==='Fiskar','Order document was not preserved.');
foreach ([
    fn(&$q)=>$q['items'][0]['orientation']='diagonal',
    fn(&$q)=>$q['items'][0]['labels']['top']='x',
    fn(&$q)=>$q['items'][0]['objects'][1]['id']='bakterier',
    fn(&$q)=>$q['items'][0]['objects']=array_slice($q['items'][0]['objects'],0,1),
    fn(&$q)=>$q['items'][0]['objects']=array_map(fn($n)=>['id'=>"o$n",'text'=>"O$n"],range(1,9)),
    fn(&$q)=>$q['items'][0]['objects'][0]['field']='x',
    fn(&$q)=>$q['items'][0]['objects'][0]['text']='',
    fn(&$q)=>$q['settings']=['generate_flashcards'=>true],
] as $break) {
    $invalid=$orderQuiz; $break($invalid);
    check($invalid!==$orderQuiz,"Broken order fixture did not change.");
    rejects(fn()=>aiCall($actor,'quiz_preview',['quiz'=>$invalid]),400);
}
$orderPublished=aiCall($actor,'quiz_publish',['id'=>$order['id'],'revision'=>$orderRead['revision'],'approved'=>true,'request_id'=>'publish-order-request']);
check($orderPublished['publication']==='published' && aiStudentQuiz(aiRead(QUIZZES_FILE)[$order['id']])['type']==='order','MCP order quiz publication failed.');
check(quizTypeRoute('order')['editor']==='order-edit.php','Order route failed.');

// Drift guard: the settings contract and the description the AI reads are generated
// from the same arrays in ai/settings.php. Adding a setting or an allowed value
// without it reaching the tool description is the silent failure this catches —
// the AI then guesses and gets "Unknown settings" or "Invalid ..." back.
$schema=null;
foreach (aiTools() as $tool) if ($tool['name']==='quiz_create') $schema=((array)$tool['inputSchema']['properties'])['quiz']['description'];
check(is_string($schema) && $schema!=='','quiz_create advertises no quiz schema.');
$sample=['title'=>'Driftkoll','type'=>'fact','items'=>[['concept'=>'Ett plus ett?','description'=>'Två','wrong_options'=>['Tre','Fyra']]]];
foreach (aiSettingDefaults() as $key=>$default) {
    check(str_contains($schema,$key),"Setting $key is missing from the quiz_create description.");
    foreach (aiSettingChoices()[$key] ?? [] as $value) {
        check(str_contains($schema,$value),"Allowed value $value for $key is missing from the quiz_create description.");
        $candidate=$sample; $candidate['settings']=[$key=>$value];
        $accepted=aiValidateDocument($candidate,'teacher-a');
        check($accepted['settings'][$key]===$value,"Documented value $value for $key was not accepted.");
    }
    foreach (aiSettingIntegers()[$key] ?? [] as $bound) {
        $candidate=$sample; $candidate['settings']=[$key=>$bound];
        check(aiValidateDocument($candidate,'teacher-a')['settings'][$key]===$bound,"Documented bound $bound for $key was rejected.");
    }
}
check(aiValidateDocument($sample,'teacher-a')['settings']===aiSettingDefaults(),'Defaults differ from the documented contract.');
foreach (aiTypeRules() as $type=>$rule) check(str_contains($schema,$type),"Type rule for $type is undocumented.");

// Classroom reach: quiz_classes lists only your own classes and groups and names no
// pupil; quiz_assign hands out published content once and cannot be undone, so the
// retry receipt and every refusal matter more here than anywhere else in the API.
writeJSON(CLASSROOM_FILE,[
    'classes'=>['c_own'=>['teacher_id'=>'teacher-a','name'=>'Slojd 6-3'],
                'c_other'=>['teacher_id'=>'teacher-b','name'=>'Annan klass']],
    'groups'=>['g_own'=>['teacher_id'=>'teacher-a','name'=>'Halvklass','students'=>['s1']],
               'g_other'=>['teacher_id'=>'teacher-b','name'=>'Annan grupp','students'=>[]]],
    'students'=>[
        's1'=>['id'=>'s1','teacher_id'=>'teacher-a','class_id'=>'c_own','name'=>'Elev Ett','active'=>true,'code'=>'HEMLIG1'],
        's2'=>['id'=>'s2','teacher_id'=>'teacher-a','class_id'=>'c_own','name'=>'Elev Tva','active'=>true,'code'=>'HEMLIG2'],
        's3'=>['id'=>'s3','teacher_id'=>'teacher-a','class_id'=>'c_own','name'=>'Slutad','active'=>false,'code'=>'HEMLIG3'],
        's4'=>['id'=>'s4','teacher_id'=>'teacher-b','class_id'=>'c_other','name'=>'Annans elev','active'=>true,'code'=>'HEMLIG4']],
    'assignments'=>[]]);

$listed=aiCall($actor,'quiz_classes',[]);
check(count($listed['classes'])===1 && $listed['classes'][0]['id']==='c_own','quiz_classes leaked or dropped a class.');
check($listed['classes'][0]['pupils']===2,'quiz_classes counted inactive or foreign pupils.');
check(count($listed['groups'])===1 && $listed['groups'][0]['id']==='g_own','quiz_classes leaked or dropped a group.');
$asText=json_encode($listed);
foreach (['Elev Ett','Elev Tva','HEMLIG1','s1'] as $secret) check(!str_contains($asText,$secret),"quiz_classes exposed $secret.");
check(aiCall($readonly,'quiz_classes',[])['classes'][0]['id']==='c_own','A read-only actor may list classes.');

// A published quiz reaches the two active pupils in the class.
$assigned=aiCall($actor,'quiz_assign',['target_type'=>'classes','target_id'=>'c_own','kind'=>'quiz',
    'content_id'=>$published['id'],'request_id'=>'assign-first-001']);
check($assigned['recipients']===2 && $assigned['repeated']===false,'quiz_assign reached the wrong pupils.');
check($assigned['target_name']==='Slojd 6-3' && $assigned['kind']==='quiz','quiz_assign reported the wrong target.');
check((classroomRead()['assignments'][$assigned['assignment_id']]['source'] ?? '')==='ai','An AI assignment is not marked as made by an AI.');

// The same request_id is a retry, never a second assignment in the pupils' lists.
$again=aiCall($actor,'quiz_assign',['target_type'=>'classes','target_id'=>'c_own','kind'=>'quiz',
    'content_id'=>$published['id'],'request_id'=>'assign-first-001']);
check($again['repeated']===true && $again['assignment_id']===$assigned['assignment_id'],'A repeated request_id made a duplicate.');
check(count(classroomRead()['assignments'])===1,'A retry grew the assignment list.');

// Refusals: unpublished content, another teacher's class, a read-only actor and a bad request_id.
$draftOnly=aiCall($actor,'quiz_create',['quiz'=>$quiz,'request_id'=>'assign-draft-001']);
rejects(fn()=>aiCall($actor,'quiz_assign',['target_type'=>'classes','target_id'=>'c_own','kind'=>'quiz',
    'content_id'=>$draftOnly['id'],'request_id'=>'assign-unpublished-1']),400);
rejects(fn()=>aiCall($actor,'quiz_assign',['target_type'=>'classes','target_id'=>'c_other','kind'=>'quiz',
    'content_id'=>$published['id'],'request_id'=>'assign-foreign-001']),400);
rejects(fn()=>aiCall($actor,'quiz_assign',['target_type'=>'groups','target_id'=>'g_other','kind'=>'quiz',
    'content_id'=>$published['id'],'request_id'=>'assign-foreigngrp-1']),400);
rejects(fn()=>aiCall($readonly,'quiz_assign',['target_type'=>'classes','target_id'=>'c_own','kind'=>'quiz',
    'content_id'=>$published['id'],'request_id'=>'assign-readonly-01']),403);
rejects(fn()=>aiCall($actor,'quiz_assign',['target_type'=>'classes','target_id'=>'c_own','kind'=>'quiz',
    'content_id'=>$published['id'],'request_id'=>'kort']),400);
rejects(fn()=>aiCall($actor,'quiz_assign',['target_type'=>'skolor','target_id'=>'c_own','kind'=>'quiz',
    'content_id'=>$published['id'],'request_id'=>'assign-badtarget-1']),400);
check(count(classroomRead()['assignments'])===1,'A refused assignment still reached the pupils.');

// The irreversible write is flagged to the client, and the read-only tool is not.
$annotated=[];
foreach (aiTools() as $tool) $annotated[$tool['name']]=$tool['annotations'];
check($annotated['quiz_assign']['destructiveHint']===true,'quiz_assign is not flagged as destructive.');
check($annotated['quiz_classes']['readOnlyHint']===true,'quiz_classes is not flagged as read-only.');
$names=array_column(aiTools(false),'name');
check(!in_array('quiz_assign',$names,true) && in_array('quiz_classes',$names,true),'A read-only connection is offered the wrong classroom tools.');

// Tag-only updates preserve pending edits and legacy content and are safe to retry.
$tagBase=aiCall($actor,'quiz_get',['id'=>$legacy['id']]);
$tagBase['quiz']['title']='Pågående titeländring';
$tagBase['quiz']['tags']='År 6, Teknik';
$tagDraft=aiCall($actor,'quiz_update',['id'=>$legacy['id'],'revision'=>$tagBase['revision'],
    'quiz'=>$tagBase['quiz'],'request_id'=>'tag-draft-setup']);
$tagArgs=['id'=>$legacy['id'],'revision'=>$tagDraft['revision'],'request_id'=>'tag-update-001',
    'add'=>['teknik','Enkla maskiner'],'remove'=>['år 6']];
rejects(fn()=>aiCall($readonly,'quiz_update_tags',$tagArgs),403);
rejects(fn()=>aiCall($other,'quiz_update_tags',$tagArgs),404);
check(!in_array('quiz_update_tags',$names,true),'A read-only connection can discover the tag write tool.');
$tagged=aiCall($actor,'quiz_update_tags',$tagArgs);
$afterTags=aiCall($actor,'quiz_get',['id'=>$legacy['id']]);
check($tagged['tags']==='Teknik, Enkla maskiner' && $tagged['publication']==='pending','Unexpected tags or publication state.');
check($afterTags['quiz']===array_replace($tagDraft['quiz'],['tags'=>$tagged['tags']]),'Tag update changed other fields.');
check(empty(aiRead(QUIZZES_FILE)[$legacy['id']]['tags']),'Tag update changed the published quiz.');
check(aiCall($actor,'quiz_update_tags',$tagArgs)===$tagged,'Tag retry changed the review version.');
rejects(fn()=>aiCall($actor,'quiz_update_tags',array_replace($tagArgs,['add'=>['Other']])),409);
rejects(fn()=>aiCall($actor,'quiz_update_tags',array_replace($tagArgs,['request_id'=>'tag-update-002'])),409);
rejects(fn()=>aiCall($actor,'quiz_update_tags',array_replace($tagArgs,['add'=>['A,B']])),400);
$oldTagArgs=['quiz'=>array_replace($quiz,['tags'=>"År 6; Teknik\nteknik"]),'request_id'=>'old-tag-request'];
$oldTagDraft=aiCall($actor,'quiz_create',$oldTagArgs);
$oldTagDocument=array_replace($oldTagDraft['quiz'],['tags'=>$oldTagArgs['quiz']['tags']]);
aiUpdate(QUIZZES_FILE,function (&$quizzes) use ($oldTagDraft,$oldTagDocument) {
    $item=&$quizzes[$oldTagDraft['id']];
    $item['tags']=$oldTagDocument['tags'];
    $item['ai_requests']['old-tag-request']['hash']=hash('sha256',json_encode($oldTagDocument,JSON_THROW_ON_ERROR));
});
check(aiCall($actor,'quiz_create',$oldTagArgs)['id']===$oldTagDraft['id'],'Tag normalization broke a prior create retry.');
$oldTagDraft=aiCall($actor,'quiz_get',['id'=>$oldTagDraft['id']]);
$updatedOldTags=aiCall($actor,'quiz_update_tags',['id'=>$oldTagDraft['id'],'revision'=>$oldTagDraft['revision'],
    'remove'=>['TEKNIK'],'add'=>['Enkla maskiner'],'request_id'=>'old-tag-edit']);
check($updatedOldTags['tags']==='År 6, Enkla maskiner','Tag tool and library disagree about legacy separators or duplicate tags.');

require $fixture.'/ai/larstig-tools.php';
$trailNames=array_column(trailAiTools(false),'name');
check(!in_array('larstig_upload_image',$trailNames,true),'A read-only Lärstig connection can discover image uploads.');
rejects(fn()=>trailAiCall($readonly,'larstig_upload_image',['base64'=>base64_encode($png)]),404);
rejects(fn()=>trailAiCall($actor,'larstig_upload_image',['base64'=>'!invalid']),400);
$trailImage=trailAiCall($actor,'larstig_upload_image',['base64'=>base64_encode($png)]);
$trailAsset=['file'=>$trailImage['image'],'alt'=>'En ramp'];
check(aiValidateImage($trailAsset,$actor['teacher_id'])===$trailAsset,'Lärstig upload did not retain image ownership.');
rejects(fn()=>aiValidateImage($trailAsset,$other['teacher_id']),400);

require $fixture.'/ai/teacher-tools.php';
$teacherActor=$actor+['scope'=>'teacher'];
$teacherReader=$readonly+['scope'=>'teacher'];
$teacherCall=static fn($name,$args)=>teacherAiCall($teacherActor,$name,$args);
$roster=$teacherCall('classroom_roster',['target_type'=>'classes','target_id'=>'c_own']);
check(array_column($roster['rows'],'id')===['s1','s2'] && !str_contains(json_encode($roster),'HEMLIG'),'Roster exposed credentials or returned the wrong pupils.');
rejects(fn()=>teacherAiCall($actor+['scope'=>'quiz'],'classroom_roster',['target_type'=>'classes','target_id'=>'c_own']),403);
rejects(fn()=>$teacherCall('classroom_roster',['target_type'=>'classes','target_id'=>'c_other']),404);
$createClass=['action'=>'class_create','name'=>'Synthetic MCP class','request_id'=>'teacher-class-0001'];
rejects(fn()=>teacherAiCall($teacherReader,'classroom_manage',$createClass),404);
$newClass=$teacherCall('classroom_manage',$createClass);
check($teacherCall('classroom_manage',$createClass)===$newClass,'Retried class creation made a duplicate.');
rejects(fn()=>$teacherCall('classroom_manage',array_replace($createClass,['name'=>'Other class'])),409);
$newRoster=$teacherCall('classroom_roster',['target_type'=>'classes','target_id'=>$newClass['id']]);
$remove=['action'=>'class_remove','id'=>$newClass['id'],'revision'=>$newRoster['target']['revision'],
    'approved'=>false,'request_id'=>'teacher-class-0002'];
rejects(fn()=>$teacherCall('classroom_manage',$remove),403);
$remove['approved']=true;
$removed=$teacherCall('classroom_manage',$remove);
check($teacherCall('classroom_manage',$remove)===$removed && !isset(classroomRead()['classes'][$newClass['id']]),'Class removal retry or ownership failed.');
$group=$teacherCall('classroom_manage',['action'=>'group_create','name'=>'New group','members'=>['s1'],'request_id'=>'teacher-group-1']);
$groupRoster=$teacherCall('classroom_roster',['target_type'=>'groups','target_id'=>$group['id']]);
check(array_column($groupRoster['rows'],'id')===['s1'],'Group creation did not save its pupils.');
$teacherCall('classroom_manage',['action'=>'group_remove','id'=>$group['id'],'revision'=>$groupRoster['target']['revision'],
    'request_id'=>'teacher-group-2','approved'=>true]);
check(!isset(classroomRead()['groups'][$group['id']]),'Group removal failed.');
$times=$teacherCall('classroom_followup',['assignment_id'=>$assigned['assignment_id']]);
check(count($times['rows'])===2,'Follow-up did not use the assignment recipients.');
$result=$teacherCall('teacher_quiz_results',['id'=>$fetched['id'],'source'=>'saved_results']);
check($result['total_count']===1 && strlen($result['result_revision'])===64,'Quiz results were not scoped or versioned.');
rejects(fn()=>teacherAiCall($other+['scope'=>'teacher'],'teacher_quiz_results',['id'=>$fetched['id']]),404);
$pdf=['target_type'=>'classes','target_id'=>'c_own','title'=>'Syntetiskt material',
    'base64'=>base64_encode("%PDF-1.4\n%%EOF"),'approved'=>true,'request_id'=>'teacher-material-1'];
$material=$teacherCall('classroom_assign_pdf',$pdf);
check($material['assignment']['kind']==='material' && $material['recipients']===2 &&
    count(glob(DATA_DIR.'materials/*.pdf'))===1,'PDF assignment was not saved.');
$pdfReplay=$teacherCall('classroom_assign_pdf',$pdf);
check($pdfReplay['repeated'] && $pdfReplay['assignment']['id']===$material['assignment']['id'] &&
    count(glob(DATA_DIR.'materials/*.pdf'))===1,'PDF retry left duplicate files or assignments.');
rejects(fn()=>$teacherCall('classroom_assign_pdf',array_replace($pdf,['title'=>'Conflict'])),409);
$deckArgs=['action'=>'create','deck'=>['title'=>'Synthetic deck','cards'=>[['front'=>'Question','back'=>'Answer']]],
    'request_id'=>'teacher-deck-1'];
$deck=$teacherCall('teacher_deck_manage',$deckArgs);
check(!$deck['active'] && $teacherCall('teacher_deck_manage',$deckArgs)===$deck,'A deck was published eagerly or duplicated.');
$activate=['action'=>'activate','id'=>$deck['id'],'revision'=>$deck['revision'],'approved'=>false,'request_id'=>'teacher-deck-2'];
rejects(fn()=>$teacherCall('teacher_deck_manage',$activate),403);
$activeDeck=$teacherCall('teacher_deck_manage',array_replace($activate,['approved'=>true]));
check(!empty($activeDeck['student_url']),'Publishing a deck did not return its student link.');
rejects(fn()=>teacherAiCall($other+['scope'=>'teacher'],'teacher_deck_get',['id'=>$deck['id']]),404);
$removeDeck=['action'=>'delete','id'=>$deck['id'],'revision'=>$activeDeck['revision'],'approved'=>true,
    'request_id'=>'teacher-deck-3'];
aiUpdate(STATS_FILE,function (&$stats) use ($deck) { $stats[$deck['id']]=['total_attempts'=>1,'attempts'=>[['completed'=>true]]]; });
check($teacherCall('teacher_deck_results',['id'=>$deck['id']])['total_count']===1,'Deck statistics were not returned.');
$removedDeck=$teacherCall('teacher_deck_manage',$removeDeck);
check($removedDeck['deleted'] && $teacherCall('teacher_deck_manage',$removeDeck)===$removedDeck &&
    !isset(aiRead(STATS_FILE)[$deck['id']]),'Deck deletion did not remove statistics or could not be retried.');
$clearQuiz=['id'=>$fetched['id'],'action'=>'clear_results','approved'=>true,'result_revision'=>$result['result_revision']];
$cleared=$teacherCall('teacher_quiz_remove',$clearQuiz);
check($cleared['saved_results_removed']===1 && empty(aiRead(QUIZZES_FILE)[$fetched['id']]['results']),'Clearing results missed the confirmed quiz.');
rejects(fn()=>$teacherCall('teacher_quiz_remove',$clearQuiz),409);
$cardRequest=$teacherCall('classroom_prepare_login_cards',['action'=>'create_pupils','class_id'=>'c_own',
    'names'=>['Synthetic handoff pupil'],'request_id'=>'teacher-card-add']);
parse_str(parse_url($cardRequest['review_url'],PHP_URL_QUERY),$cardQuery);
check(!isset($_SESSION['classroom_cards']),'Preparing a request issued login credentials.');
classroomCompleteCardRequest('teacher-a',$cardQuery['card_request']);
$cardPupil=$_SESSION['classroom_cards']['cards'][0]['id'];
$resetBody=['action'=>'reset_login','student_ids'=>[$cardPupil],'request_id'=>'teacher-card-reset'];
$resetRequest=$teacherCall('classroom_prepare_login_cards',$resetBody);
parse_str(parse_url($resetRequest['review_url'],PHP_URL_QUERY),$resetQuery);
check(classroomRead()['students'][$cardPupil]['version']===1,'Preparing reset revoked the original login.');
classroomCompleteCardRequest('teacher-a',$resetQuery['card_request']);
check(classroomRead()['students'][$cardPupil]['version']===2 &&
    $teacherCall('classroom_prepare_login_cards',$resetBody)['completed'],'Reset handoff did not update the pupil or remember completion.');

$analyticsOther=array_replace($analytics,['teacher_id'=>'teacher-b']);
$report=fn($id)=>analyticsCall($analytics,'analytics_assignment_progress',['assignment_id'=>$id]);
$students=[]; $attempts=[]; $modern=[]; $legacy=[];
for ($i=0;$i<15;$i++) {
    $sid='private-pupil-'.$i;
    $students[$sid]=['id'=>$sid,'teacher_id'=>'teacher-a','class_id'=>'analytics-class','active'=>true,'name'=>'Private pupil '.$i];
    if ($i<10) {
        $attempts[]=['assignment_id'=>'quiz-a','student_id'=>$sid,'teacher_id'=>'teacher-a','completed'=>$i<5];
        $errors=$i<5 ? [['item_index'=>0,'given'=>'private-answer'],['item_index'=>'0']] : [];
        if ($i===0) $errors=array_merge($errors,[['item_index'=>1],['item_index'=>-1],['item_index'=>[]]]);
        $modern[]=['student_id'=>$sid,'errors'=>$errors];
        $legacy[]=['student_id'=>$sid,'question_errors'=>$i<5 ? [0=>3,1=>0] : []];
    }
}
$students['outsider']=['id'=>'outsider','teacher_id'=>'teacher-b','class_id'=>'other-class','active'=>true];
$students['not-a-recipient']=['id'=>'not-a-recipient','teacher_id'=>'teacher-a','class_id'=>'another-class','active'=>true];
$modern[]=['student_id'=>'outsider','errors'=>[['item_index'=>0]]];
$modern[]=['student_id'=>null,'student_name'=>'Private pupil 0','errors'=>[['item_index'=>0]]];
$modern[]=['student_id'=>'private-pupil-10','errors'=>'malformed'];
$legacy[]=['student_id'=>'outsider','question_errors'=>[0=>400]];
$legacy[]=['student_id'=>null,'question_errors'=>[0=>400]];
writeJSON(QUIZZES_FILE,[
    'modern'=>['teacher_id'=>'teacher-a','title'=>'Modern','items'=>[],'results'=>$modern],
    'legacy'=>['teacher_id'=>'teacher-a','title'=>'Legacy','questions'=>[]],
    'foreign'=>['teacher_id'=>'teacher-b','title'=>'Other account'],
]);
writeJSON(STATS_FILE,['legacy'=>['attempts'=>$legacy],'modern'=>['attempts'=>$legacy]]);
$class=['id'=>'analytics-class','teacher_id'=>'teacher-a','name'=>'Private class'];
$quizAssignment=['id'=>'quiz-a','teacher_id'=>'teacher-a','kind'=>'quiz','content_id'=>'modern','title'=>'Modern quiz',
    'target_type'=>'classes','target_id'=>'analytics-class'];
$smallAssignment=array_replace($quizAssignment,['id'=>'quiz-small','content_id'=>'legacy']);
$foreignAssignment=array_replace($quizAssignment,['id'=>'foreign-a','teacher_id'=>'teacher-b','content_id'=>'foreign']);
$classroom=['classes'=>['analytics-class'=>$class],'students'=>$students,'attempts'=>$attempts,
    'assignments'=>['quiz-a'=>$quizAssignment,'quiz-small'=>$smallAssignment,'foreign-a'=>$foreignAssignment]];
$classroom['attempts'][]=array_replace($attempts[0],['student_id'=>'outsider']);
$classroom['attempts'][]=array_replace($attempts[0],['teacher_id'=>'teacher-b']);
$classroom['attempts'][]=array_replace($attempts[0],['assignment_id'=>'foreign-a']);
for ($i=0;$i<10;$i++) {
    // Ten attempts in each cell, but the incomplete attempts all belong to one pupil.
    $classroom['attempts'][]=array_replace($attempts[$i],['assignment_id'=>'quiz-small','completed'=>true]);
    $classroom['attempts'][]=array_replace($attempts[0],['assignment_id'=>'quiz-small','student_id'=>'private-pupil-10','completed'=>false]);
}
writeJSON(CLASSROOM_FILE,$classroom);
foreach (['analytics_quiz_results','analytics_question_stats'] as $name) {
    rejects(fn()=>analyticsCall($analytics,$name,['id'=>'foreign']),404);
    rejects(fn()=>analyticsCall($analyticsOther,$name,['id'=>'modern']),404);
    rejects(fn()=>analyticsCall($analytics,$name,['id'=>'modern','student_id'=>'private-pupil-0']),400);
}
rejects(fn()=>$report('foreign-a'),404);
rejects(fn()=>analyticsCall($analyticsOther,'analytics_assignment_progress',['assignment_id'=>'quiz-a']),404);
check(array_column(analyticsCall($analytics,'analytics_quizzes',[])['quizzes'],'id')===['modern','legacy'],'Quiz analytics listed another account.');
$assignments=analyticsCall($analytics,'analytics_assignments',[])['assignments'];
check(array_column($assignments,'id')===['quiz-a','quiz-small'] && !str_contains(json_encode($assignments),'analytics-class'),'Assignment discovery exposed foreign assignments or class identifiers.');
$quizProgress=analyticsCall($analytics,'analytics_quiz_results',['id'=>'modern']);
check($quizProgress===$report('quiz-a') && $quizProgress['completed_records']===5 && $quizProgress['incomplete_records']===5 &&
    $quizProgress['recorded_attempts']===10 && $quizProgress['distinct_recorded_pupils']===10,'Classroom record counts or ownership filters are wrong.');
$small=$report('quiz-small');
check($small['suppressed']===false && $small['distinct_recorded_pupils']===11 && $small['recorded_attempts']===20 &&
    $small['completed_records']===10 && $small['incomplete_records']===10 && $small['unknown_completion_records']===0,
    'A cell carried by one pupil was withheld from the owning teacher.');
$expected=[
    'modern'=>['saved_results',[['question_index'=>0,'recorded_errors'=>10,'pupils_with_recorded_errors'=>5],
        ['question_index'=>1,'recorded_errors'=>1,'pupils_with_recorded_errors'=>1]]],
    'legacy'=>['legacy_statistics',[['question_index'=>0,'recorded_errors'=>15,'pupils_with_recorded_errors'=>5]]],
];
foreach ($expected as $id=>[$source,$questions]) {
    $stats=analyticsCall($analytics,'analytics_question_stats',['id'=>$id]);
    check($stats['source']===$source && $stats['questions']===$questions,
        'Question statistics merged stores, included foreign or malformed data, or withheld a single-pupil row.');
    check(!str_contains(json_encode($stats),'private-'),'Question statistics exposed a raw pupil field.');
}

$trailDirectory=$fixture.'/data/larstig-private';
mkdir($trailDirectory);
file_put_contents($trailDirectory.'/.htaccess',"Require all denied\n");
putenv('LARSTIG_DATA_DIR='.$trailDirectory);
require_once $fixture.'/includes/larstig.php';
rejects(fn()=>trailDb(readOnly:true),503);
check(!is_file($trailDirectory.'/larstig.sqlite3'),'Read-only lookup created a SQLite file.');
if (in_array('sqlite',PDO::getAvailableDrivers(),true)) {
    $db=trailDb();
    $document=['title'=>'Synthetic trail','moments'=>[['blocks'=>[['id'=>'intro','type'=>'text'],['id'=>'end','type'=>'closing']]]]];
    $trail=trailSaveDraft($db,'teacher-a',null,'',$document);
    trailPublish($db,'teacher-a',$trail,trailGet($db,$trail,'teacher-a')['draft_revision'],true);
    $classroom['assignments']['trail-a']=array_replace($quizAssignment,['id'=>'trail-a','kind'=>'trail','content_id'=>$trail]);
    $otherTrail=trailSaveDraft($db,'teacher-b',null,'',$document);
    $classroom['assignments']['foreign-trail']=array_replace($classroom['assignments']['trail-a'],['id'=>'foreign-trail','content_id'=>$otherTrail]);
    writeJSON(CLASSROOM_FILE,$classroom);
    for ($i=0;$i<10;$i++) {
        $student=$students['private-pupil-'.$i];
        trailSession($db,$trail,$student);
        if ($i>=5) continue;
        trailProgress($db,$trail,$student,0,'next-from-start','next','');
        trailProgress($db,$trail,$student,1,'finish-trail','next','');
    }
    trailSession($db,$trail,$students['not-a-recipient']);
    $before=hash_file('sha256',$trailDirectory.'/larstig.sqlite3');
    $progress=$report('trail-a');
    check($progress['source']==='learning_trail_sessions' && $progress['current_recipients']===15 &&
        $progress['completed_pupils']===5 && $progress['in_progress_pupils']===5 && $progress['not_started_pupils']===5,
        'Trail progression was not based on saved sessions for current recipients.');
    check(!str_contains(json_encode($progress),'private-') && hash_file('sha256',$trailDirectory.'/larstig.sqlite3')===$before,
        'Trail analytics exposed pupil data or changed SQLite.');
    rejects(fn()=>$report('foreign-trail'),404);
    trailHide($db,'teacher-a',$trail,true);
    check($report('trail-a')===$progress,'Archiving discarded saved progression from assignment analytics.');
    $classroom['students']['private-pupil-0']['active']=false;
    writeJSON(CLASSROOM_FILE,$classroom);
    $narrowed=$report('trail-a');
    check($narrowed['suppressed']===false && $narrowed['current_recipients']===14 && $narrowed['completed_pupils']===4 &&
        $narrowed['in_progress_pupils']===5 && $narrowed['not_started_pupils']===5,
        'Trail progression was withheld or miscounted after a recipient was deactivated.');
    unset($db);
} else {
    echo "SKIP: Lärstig analytics checks require PDO SQLite.\n";
}

// Ett verktyg utan argument måste skickas som {} i JSON. En tom PHP-array blir [],
// och klienten avvisar då hela verktygslistan, inte bara det verktyget.
foreach ([aiTools(true),teacherAiTools(true),trailAiTools(true),analyticsTools()] as $catalog) {
    foreach ($catalog as $tool) {
        check(str_contains(json_encode($tool['inputSchema']),'"properties":{'),
            'Tool '.$tool['name'].' sends its arguments as a JSON list, which clients reject.');
    }
}

echo "PASS: $passed service checks, including publication, draft isolation, ownership, retries, conflicts, image choices, sort and order quizzes, the settings drift guard, classroom listing and assignment, legacy edits and analytics.\n";
