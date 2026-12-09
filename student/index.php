<?php
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/classroom.php';
require_once __DIR__.'/../includes/quiz-tags.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$error=''; $qr=is_string($_GET['qr'] ?? null) ? $_GET['qr'] : '';
$quizId=$_GET['quiz'] ?? '';
$trailId = $_GET['trail'] ?? '';
$trailId = is_string($trailId) && preg_match('/^[a-f0-9]{32}$/D',$trailId) ? $trailId : '';
$quiz=null;
if ($quizId!=='') {
    require_once __DIR__.'/../ai/publication.php';
    $quiz=is_string($quizId) ? readJSON(QUIZZES_FILE)[$quizId] ?? null : null;
    if (!$quiz || (!isset($quiz['items']) && !preg_match('/^[a-f0-9]+$/D',$quizId)) || !aiPublished($quiz) || ($quiz['active'] ?? true)===false) {
        http_response_code(404);
        exit('Quizet är inte tillgängligt. Kontakta din lärare.');
    }
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    requireValidCsrf();
    if (($_POST['action'] ?? '')==='logout') {
        unset($_SESSION['pupil']); session_regenerate_id(true);
        header('Location: ./'.($quiz ? '?quiz='.rawurlencode($quizId) : ($trailId!=='' ? '?trail='.$trailId : '')), true, 303);
        exit;
    }
    if (classroomLogin((string)($_POST['code'] ?? ''),(string)($_POST['qr'] ?? ''),(string)($_POST['pin'] ?? ''))) {
        if (!$quiz && $trailId==='') { header('Location: ./'); exit; }
    } else {
        $error='Inloggningen gick inte. Kontrollera kod och PIN. Efter flera fel: vänta 15 minuter eller be läraren om hjälp.';
    }
}
$data=classroomRead(); $student=classroomStudent($data);
$showHome = $student && !(($quiz || $trailId!=='') && $error!=='');
if ($trailId!=='' && $student && $error==='') {
    header('Location: ../play/larstig.php?id='.$trailId,true,303);
    exit;
}
if ($quiz && $student && $error==='') {
    $destination=isset($quiz['items']) ? '../play/'.quizTypeRoute($quiz['type'] ?? null)['player'].'?id='.rawurlencode($quizId).'&from=qr' : '../q/'.rawurlencode($quizId).'.html?from=qr';
    header('Location: '.$destination, true, 303);
    exit;
}
?>
<!doctype html>
<html lang="sv"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $showHome ? 'Mina uppgifter' : 'Elevinloggning · Quiz App' ?></title>
<link rel="stylesheet" href="../assets/larstig.css?v=<?= filemtime(__DIR__.'/../assets/larstig.css') ?>">
<?php if (!$showHome): ?><link rel="stylesheet" href="../assets/login.css?v=<?= filemtime(__DIR__.'/../assets/login.css') ?>"><?php endif; ?>
</head>
<body class="<?= $showHome ? 'larstig pupil-home-page' : 'larstig login-page' ?>"><main class="<?= $showHome ? 'ls-shell pupil-home' : 'ls-shell login-shell' ?>">
<?php if (!$showHome): ?>
<header class="ls-header login-brand"><p>Quiz App</p></header>
<?php $isPupilLogin = true; require __DIR__.'/../includes/login-tabs.php'; ?>
<section class="ls-card login-panel" aria-labelledby="login-heading">
    <h1 id="login-heading">Elevinloggning</h1>
    <?php if ($quiz): ?><p>Logga in för att öppna <strong><?= classroomEscape($quiz['title']) ?></strong>.</p>
    <?php elseif ($trailId !== ''): ?><p>Logga in för att öppna lärstigen.</p><?php endif; ?>
    <?php if ($error): ?><p class="login-error" role="alert"><?= classroomEscape($error) ?></p><?php endif; ?>
    <?php if ($qr): ?><p>QR-koden är skannad. Skriv din PIN.</p><?php endif; ?>
    <form method="post" class="login-form">
        <?= csrfField() ?>
        <input type="hidden" name="qr" value="<?= classroomEscape($qr) ?>">
        <?php if (!$qr): ?>
            <label class="login-field" for="code">Dina tre ord
                <input id="code" name="code" placeholder="Blå Björk Hagel" autocomplete="username" autocapitalize="none" required>
            </label>
        <?php endif; ?>
        <label class="login-field" for="pin">PIN, fyra siffror
            <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="current-password" required <?= $qr ? 'autofocus' : '' ?>>
        </label>
        <div class="ls-nav login-actions">
            <button type="submit" class="ls-button ls-button--primary login-submit">Logga in som elev</button>
        </div>
    </form>
</section>
<?php else: ?>
<header class="ls-header"><div><p class="ls-muted">Hej <?= classroomEscape($student['name']) ?></p><h1>Mina uppgifter</h1></div><form method="post"><?= csrfField() ?><button name="action" value="logout" class="ls-button">Logga ut / byt elev</button></form></header>
<?php
$dueCount=count(repetitionPlayableCards($student['id'],$student['teacher_id']));
if ($dueCount): ?>
<section class="ls-card repetition-panel">
<h2>Lite repetition idag</h2>
<p><?= $dueCount===1 ? 'Ett bra tillfälle att öva på en fråga du haft svårt för.' : 'Ett bra tillfälle att öva på '.$dueCount.' frågor du haft svårt för.' ?></p>
<a class="ls-button ls-button--primary" href="../play/review.php">Öva lite</a>
</section>
<?php endif; ?>
<?php
// Default order works without JavaScript: unfinished first, newest first within each group.
// Tidigare uppgifter: en avslutad utdelning eller ett arkiverat innehåll ligger
// kvar och går att öppna, men inte bland dagens uppgifter. En tidsspärr som
// gått ut räknas inte hit — den ligger kvar i listan som förut.
$cards=[]; $past=[]; $all=[];
$seenTrails=[];
foreach ($data['assignments'] ?? [] as $id=>$a) {
    if (!classroomAllowed($data,$student,$a) || !($content=classroomContent($a,$student['id']))) continue;
    $state=$a['kind']==='trail' ? classroomTrailPupilState($content) : classroomPupilState(classroomAttempts($data,$id,$student['id']),$a['kind']);
    $tags=quizTagLabels((string)($content['tags'] ?? ''));
    $card=['id'=>$id,'a'=>$a,'s'=>$state,'type'=>['quiz'=>'Quiz','cards'=>'Flashcards','deck'=>'Flashcards','material'=>'PDF','trail'=>'Lärstig'][$a['kind']],
              'subject'=>trim((string)($content['subject'] ?? '')),'created'=>(string)($a['created'] ?? ''),
              'tags'=>$tags,'tagkey'=>array_key_first($tags) ?? '',
              'past'=>!empty($a['ended']) || !empty($content['archived'])];
    if ($a['kind']==='trail') {
        // Samma lärstig kan vara utdelad både till klassen och till eleven.
        // Visa den en gång, och hellre som pågående än som tidigare.
        $seen=$seenTrails[$a['content_id']] ?? null;
        if ($seen!==null) {
            if ($card['past'] || !$all[$seen]['past']) continue;
            unset($all[$seen]);
        }
        $seenTrails[$a['content_id']]=$id;
    }
    $all[$id]=$card;
}
foreach ($all as $card) { if ($card['past']) $past[]=$card; else $cards[]=$card; }
$order=fn($x,$y)=>[!$x['s']['todo'],$y['created']]<=>[!$y['s']['todo'],$x['created']];
usort($cards,$order); usort($past,$order);
$cloud=[];
foreach ($cards as $c) {
    foreach ($c['tags'] as $key=>$tag) {
        if (!isset($cloud[$key])) $cloud[$key]=['label'=>$tag,'count'=>0];
        $cloud[$key]['count']++;
    }
}
// Vanligast först, lika vanliga i bokstavsordning.
uasort($cloud,fn($x,$y)=>[$y['count'],$x['label']]<=>[$x['count'],$y['label']]);
?>
<?php if ($cards): ?><div class="ls-card sort-bar">
<label for="sort">Sortera</label><select id="sort"><option value="todo">Ogjorda först</option><option value="new">Nyaste först</option><option value="subject">Ämne</option><option value="tags">Etiketter</option><option value="type">Typ</option></select>
<span class="pupil-search" id="search-box" hidden><label for="search">Sök</label><input id="search" type="search" placeholder="Namn, ämne, etikett" autocomplete="off" autocapitalize="none"></span>
</div>
<?php if ($cloud): ?><div class="tag-cloud" id="tag-cloud" hidden><span class="tag-cloud-label">Etiketter</span>
<?php foreach ($cloud as $key=>$entry): ?><button type="button" class="tag-pick" data-tag="<?= classroomEscape($key) ?>" data-label="<?= classroomEscape($entry['label']) ?>" aria-pressed="false"><?= classroomEscape($entry['label']) ?> <span class="tag-count"><?= (int)$entry['count'] ?></span></button><?php endforeach; ?>
</div><?php endif; ?>
<?php endif; ?>
<ul class="assignment-list" id="assignments">
<?php foreach ($cards as $c): $a=$c['a']; $s=$c['s']; ?>
<li class="ls-card assignment <?= $s['state'] ?>" data-done="<?= $s['todo']?0:1 ?>" data-created="<?= classroomEscape($c['created']) ?>" data-subject="<?= classroomEscape($c['subject']) ?>" data-type="<?= classroomEscape($c['type']) ?>" data-title="<?= classroomEscape($a['title']) ?>" data-tagkey="<?= classroomEscape($c['tagkey']) ?>" data-tags="<?= classroomEscape(implode(",",array_keys($c['tags']))) ?>">
<div class="assignment-text"><p class="assignment-meta"><?= $c['type'] ?><?= $c['subject']!=='' ? ' · '.classroomEscape($c['subject']) : '' ?><?php foreach ($c['tags'] as $tag): ?> <span class="tag"><?= classroomEscape($tag) ?></span><?php endforeach; ?></p><h2><?= classroomEscape($a['title']) ?></h2><p class="status"><?= $s['label'] ?></p></div>
<a class="ls-button <?= $s['todo'] ? 'ls-button--primary ' : '' ?>assignment-action" href="open.php?assignment=<?= urlencode($c['id']) ?>"><?= $s['action'] ?></a></li>
<?php endforeach; ?></ul>
<?php if ($cards): ?><p class="no-match" id="no-match" role="status" hidden>Inget matchar <strong id="no-match-text"></strong>. Ändra sökningen eller etiketten.</p><?php endif; ?>
<?php if (!$cards && !$past): ?><section class="ls-card"><h2>Här kommer dina uppgifter</h2><p>Din lärare har inte delat ut något till dig ännu.</p></section>
<?php elseif (!$cards): ?><section class="ls-card"><h2>Inget att göra just nu</h2><p>Dina uppgifter ligger under Tidigare uppgifter här nedanför.</p></section><?php endif; ?>
<?php if ($past): ?>
<details class="ls-card past-work"<?= $cards?'':' open' ?>><summary><h2>Tidigare uppgifter</h2></summary>
<p class="ls-muted">Avslutade och arkiverade uppgifter. Du kan öppna dem igen när du vill.</p>
<ul class="assignment-list past-list">
<?php foreach ($past as $c): $a=$c['a']; $s=$c['s']; ?>
<li class="ls-card assignment <?= $s['state'] ?>">
<div class="assignment-text"><p class="assignment-meta"><?= $c['type'] ?><?= $c['subject']!=='' ? ' · '.classroomEscape($c['subject']) : '' ?><?php foreach ($c['tags'] as $tag): ?> <span class="tag"><?= classroomEscape($tag) ?></span><?php endforeach; ?></p><h3><?= classroomEscape($a['title']) ?></h3><p class="status"><?= $s['label'] ?></p></div>
<a class="ls-button assignment-action" href="open.php?assignment=<?= urlencode($c['id']) ?>">Öppna</a></li>
<?php endforeach; ?></ul></details>
<?php endif; ?>
<script>
(() => {
    const select = document.getElementById('sort'), grid = document.getElementById('assignments');
    if (!select) return;
    const sv = (x, y) => x.localeCompare(y, 'sv');
    const newest = (x, y) => sv(y.dataset.created, x.dataset.created);
    const orders = {
        todo: (x, y) => x.dataset.done - y.dataset.done || newest(x, y),
        new: newest,
        // Cards without a subject go last.
        subject: (x, y) => (!x.dataset.subject - !y.dataset.subject) || sv(x.dataset.subject, y.dataset.subject) || x.dataset.done - y.dataset.done || sv(x.dataset.title, y.dataset.title),
        // Kort utan etikett hamnar sist, som kort utan ämne.
        tags: (x, y) => (!x.dataset.tagkey - !y.dataset.tagkey) || sv(x.dataset.tagkey, y.dataset.tagkey) || x.dataset.done - y.dataset.done || sv(x.dataset.title, y.dataset.title),
        type: (x, y) => sv(x.dataset.type, y.dataset.type) || x.dataset.done - y.dataset.done || newest(x, y)
    };
    // Sökningen döljer kort, sorteringen ordnar dem. De ska fungera samtidigt.
    const box = document.getElementById('search-box'), search = document.getElementById('search');
    const empty = document.getElementById('no-match'), emptyText = document.getElementById('no-match-text');
    const low = value => (value || '').toLocaleLowerCase('sv');
    const cloud = document.getElementById('tag-cloud');
    let picked = null;
    function filter() {
        const needle = low(search.value.trim());
        let shown = 0;
        for (const card of grid.children) {
            // Etiketten matchas hel, inte som delsträng: "prov" ska inte
            // plocka fram "provlektion". Sökordet matchar fritt.
            const tags = card.dataset.tags.split(',');
            // Allt som står läsbart på kortet ska gå att söka på, även typen.
            const hay = low([card.dataset.tags, card.dataset.subject, card.dataset.title, card.dataset.type].join('\n'));
            const hit = (!needle || hay.includes(needle)) && (!picked || tags.includes(picked.dataset.tag));
            card.hidden = !hit;
            if (hit) shown++;
        }
        const words = [picked && ('etiketten ' + picked.dataset.label), search.value.trim()].filter(Boolean);
        emptyText.textContent = words.join(' och ');
        empty.hidden = shown > 0 || !words.length;
    }
    function apply() { grid.append(...[...grid.children].sort(orders[select.value] || orders.todo)); filter(); }
    try { const saved = localStorage.getItem('pupil-assignment-sort'); if (orders[saved]) select.value = saved; } catch (e) {}
    select.addEventListener('change', () => { try { localStorage.setItem('pupil-assignment-sort', select.value); } catch (e) {} apply(); });
    // Sökningen sparas inte: ett glömt filter som döljer uppgifter vore värre
    // än att skriva om ordet.
    box.hidden = false;
    search.addEventListener('input', filter);
    if (cloud) {
        cloud.hidden = false;
        for (const chip of cloud.querySelectorAll('.tag-pick')) {
            chip.addEventListener('click', () => {
                // En etikett i taget: samma klick igen släpper den.
                picked = picked === chip ? null : chip;
                for (const other of cloud.querySelectorAll('.tag-pick'))
                    other.setAttribute('aria-pressed', String(other === picked));
                filter();
            });
        }
    }
    apply();
})();
</script>
<?php endif; ?></main></body></html>
