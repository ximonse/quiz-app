<?php
// Synthetic storage only; the real config.local.php and data are never loaded.
$root=dirname(__DIR__); $fixture=sys_get_temp_dir().'/quiz-security-'.bin2hex(random_bytes(8));
mkdir($fixture.'/data/images',0755,true); mkdir($fixture.'/includes',0755,true);
copy($root.'/config.php',$fixture.'/config.php');
copy($root.'/includes/login-limits.php',$fixture.'/includes/login-limits.php');
register_shutdown_function(function () use ($fixture) {
    $entries=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
    rmdir($fixture);
});
putenv('SUPER_ADMIN_PASSWORD');
require $fixture.'/config.php';
require $fixture.'/includes/login-limits.php';
$checks=0;
function check($value,$message) { global $checks; if (!$value) throw new RuntimeException($message); $checks++; }

// Image deletion accepts only the app's own image names, never a path.
writeJSON(QUIZZES_FILE,['keep'=>true]);
file_put_contents(IMAGE_DIR.'img_0123abcd.png','x');
foreach (['../quizzes.json','..\\quizzes.json','../../config.php','img_0123abcd.png/../../quizzes.json','',null,['img_0123abcd.png'],'img_0123abcd.php'] as $bad)
    check(deleteImage($bad)===false,'Unsafe image name accepted: '.json_encode($bad));
check(is_file(QUIZZES_FILE) && is_file($fixture.'/config.php'),'Image deletion removed a file outside the image folder.');
check(deleteImage('img_0123abcd.png')===true && !is_file(IMAGE_DIR.'img_0123abcd.png'),'Valid image was not deleted.');
check(deleteImage('img_0123abcd.png')===false,'Missing image reported as deleted.');

// The placeholder super admin password never works.
check(SUPER_ADMIN_PASSWORD==='CHANGE_ME' && !superAdminPasswordMatches('CHANGE_ME') && !superAdminPasswordMatches(''),'Placeholder super admin password accepted.');

// Time locks: both input forms mean the same Swedish local time.
check(quizTimeLockValue('2026-12-09T08:00')==='2026-12-09 08:00' && quizTimeLockValue('2026-12-09 08:00')==='2026-12-09 08:00','Time lock forms differ.');
foreach (['2026-12-09','2026-13-01 08:00','2026-12-09 8:00','2026-12-09T08:00:00','x',null,42] as $bad)
    check(quizTimeLockValue($bad)===null,'Invalid time lock accepted: '.json_encode($bad));
check(quizTimeLockInput('2026-12-09 08:00')==='2026-12-09T08:00' && quizTimeLockInput(null)==='','Form value is not datetime-local.');
foreach (['2026-12-09T08:00','2026-12-09 08:00'] as $opens) {
    check(quizTimeLockState(['opens'=>$opens,'closes'=>null],'2026-12-09 07:59')==='not_yet','Opened too early: '.$opens);
    check(quizTimeLockState(['opens'=>$opens,'closes'=>null],'2026-12-09 08:00')==='open','Did not open on time: '.$opens);
}
foreach (['2026-12-09T14:00','2026-12-09 14:00'] as $closes) {
    check(quizTimeLockState(['opens'=>null,'closes'=>$closes],'2026-12-09 14:00')==='open','Closed too early: '.$closes);
    check(quizTimeLockState(['opens'=>null,'closes'=>$closes],'2026-12-09 14:01')==='training_only','Did not close on time: '.$closes);
}
check(quizTimeLockState(null)==='open' && quizTimeLockState(['opens'=>'junk'])==='open','Missing or unreadable lock blocked the quiz.');
check(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/D',quizTimeLockNow())===1,'Clock is not in the stored format.');

// Teacher login limit: 8 failures per account, then blocked; success clears it.
$fail=fn()=>null; $ok=fn()=>['teacher_id'=>'t1'];
for ($i=0;$i<LOGIN_LIMIT_ACCOUNT;$i++) check(loginWithLimit('anna',true,$fail,$blocked)===null && !$blocked,'Blocked before the limit.');
$called=false;
check(loginWithLimit('anna',true,function () use (&$called) { $called=true; return ['teacher_id'=>'t1']; },$blocked)===null && $blocked && !$called,'Correct password bypassed the limit.');
check(loginWithLimit('bertil',true,$ok,$blocked)===['teacher_id'=>'t1'] && !$blocked,'Another account was blocked.');
$rows=readJSON(LOGIN_LIMITS_FILE);
foreach ($rows as $key=>$row) $rows[$key]['until']=time()-1;
writeJSON(LOGIN_LIMITS_FILE,$rows);
check(loginWithLimit('anna',true,$ok,$blocked)===['teacher_id'=>'t1'] && !$blocked,'Expired limit still blocks.');
for ($i=0;$i<3;$i++) loginWithLimit('cecilia',true,$fail);
loginWithLimit('cecilia',true,$ok);
check(!isset(readJSON(LOGIN_LIMITS_FILE)[hash('sha256','teacher-account:cecilia')]),'Successful login kept the failures.');
check(!str_contains(file_get_contents(LOGIN_LIMITS_FILE),'cecilia'),'Login limits store the username in clear text.');
// Unknown names also count per address, so guessing across names stops too.
for ($i=0;$i<LOGIN_LIMIT_IP;$i++) loginWithLimit('unknown'.$i,false,$fail);
check(loginWithLimit('unknown-next',false,$fail,$blocked)===null && $blocked,'Guessing unknown names is not limited.');
check(loginWithLimit('bertil',true,$ok,$blocked)===['teacher_id'=>'t1'],'Address limit locked out a known account.');
echo "PASS: $checks security checks\n";
