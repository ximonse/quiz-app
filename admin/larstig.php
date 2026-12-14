<?php
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/larstig-warnings.php';
require_once __DIR__.'/../includes/teacher-studio.php';
require_once __DIR__.'/../includes/larstig-import.php';
require_once __DIR__.'/../includes/classroom-admin.php';
require_once __DIR__.'/../includes/teacher-library-actions.php';

if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }
header('Cache-Control: no-store');
$teacher = getCurrentTeacherID();
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;
$listParams = array_filter(array_intersect_key($_GET, array_flip(['q', 'status', 'sort', 'library', 'kind', 'tag'])), 'is_string');
$fromLibrary = ($listParams['library'] ?? '') === '1';
$shareAfterPublish = ($_GET['share'] ?? '') === '1';
$backParams = $listParams;
unset($backParams['library']);
$listQuery = $backParams ? '?'.http_build_query($backParams) : '';
$backUrl = ($fromLibrary ? 'dashboard.php' : 'larstig.php').$listQuery;
$creatingDraft = $id === null && (($_GET['new'] ?? null) === '1' || $_SERVER['REQUEST_METHOD'] === 'POST');
$error = '';
$notice = $id === null ? ($_SESSION['trail_list_notice'] ?? []) : [];
if ($id === null) unset($_SESSION['trail_list_notice']);
$deletingFromList = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? null) === 'delete' &&
    ($_POST['from_list'] ?? null) === '1';
$row = null;
$input = $creatingDraft ? json_encode([
    'schemaVersion'=>1, 'title'=>'', 'audience'=>'', 'learningGoals'=>[], 'moments'=>[
        ['id'=>'opening','label'=>'prepare','title'=>'Introduktion','blocks'=>[['id'=>'intro','type'=>'introduction','body'=>'']]],
        ['id'=>'closing','label'=>'finish','title'=>'Avslutning','blocks'=>[['id'=>'end','type'=>'conclusion','summary'=>'','nextAction'=>'']]],
    ],
],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) : '';
$assignmentReceipt = $_SESSION['trail_assignment'][$id] ?? null;
unset($_SESSION['trail_assignment'][$id]);
$publishReceipt = $_SESSION['trail_published'][$id] ?? null;
unset($_SESSION['trail_published'][$id]);
try {
    $db = trailDb();
    if ($id !== null) {
        $row = trailGet($db,$id,$teacher);
        $input = trailDraftJson($row['draft']);
        $ownedImages = array_keys(array_filter(aiRead(DATA_DIR.'ai-images.json'),
            static fn($image) => ($image['teacher_id'] ?? null) === $teacher));
        $ownedImages = array_values(array_filter($ownedImages,
            static fn($file) => aiImageName($file) && is_file(IMAGE_DIR.$file)));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requireValidCsrf();
        $revision = is_string($_POST['revision'] ?? null) ? $_POST['revision'] : '';
        $action = $_POST['action'] ?? null;
        if ($action === 'delete' && $id !== null) {
            if (($_POST['confirmed'] ?? null) !== '1') throw new QuizAiError('Bekräfta att lärstigen ska raderas.',400);
            trailDelete($db,$teacher,$id,$revision);
            $message = 'Lärstigen har raderats.';
            if ($fromLibrary) $_SESSION['dashboard_message'] = $message;
            else $_SESSION['trail_list_notice'] = ['status'=>$message];
            header('Location: '.$backUrl,true,303);
            exit;
        } elseif ($action === 'publish' && $id !== null) {
            // Läraren bekräftar i knappen att versionen inte är provad; kvittot
            // säger efteråt vilket av de två som gällde.
            $reviewed = trailReviewed($db,$id,$revision);
            trailPublish($db,$teacher,$id,$revision,$reviewed,true);
            // A receipt instead of only a changed status label (H).
            $version = trailVersionNumber($db,$id);
            $_SESSION['trail_published'][$id] = ['version'=>$version,'reviewed'=>$reviewed];
            // Efter publicering öppnas delningsrutan på stigens egen sida.
            // Läraren ska inte kastas tillbaka till innehållslistan.
            if ($shareAfterPublish) {
                header('Location: larstig.php?'.http_build_query(['id'=>$id,'share'=>'trail:'.$id] + $listParams).'#trail-assignment',true,303);
                exit;
            }
        } elseif ($action === 'assign' && $id !== null) {
            // Samma utdelning som i Innehåll, men läraren blir kvar på stigen.
            $_SESSION['trail_assignment'][$id] = libraryAssign($teacher,
                ['content'=>'trail:'.$id] + $_POST);
        } elseif (in_array($action,['unpublish','archive'],true) && $id !== null) {
            if ($action === 'archive') trailArchive($db,$teacher,$id,true);
            else trailHide($db,$teacher,$id,false);
        } elseif ($action === 'restore' && $id !== null) {
            trailRestore($db,$teacher,$id);
        } elseif ($action === 'save' && is_string($_POST['document'] ?? null)) {
            $input = $_POST['document'];
            // Taggarna hör till hyllan, inte till dokumentet, men sparas i samma
            // handling. De prövas före utkastet, så inget sparas halvvägs.
            $labels = is_string($_POST['tags'] ?? null) ? array_values(quizTagLabels($_POST['tags'])) : null;
            if ($labels !== null) trailTagText($labels);
            $id = trailSaveDraft($db,$teacher,$id,$revision,trailImport($input,$teacher));
            if ($labels !== null) trailWriteTags($db,$teacher,$id,$labels);
        } else {
            throw new QuizAiError('Okänd handling.');
        }
        // Utdelningens kvitto sitter längst ned, så läraren ska landa vid det.
        header('Location: larstig.php?'.http_build_query(['id'=>$id] + $listParams + ($shareAfterPublish ? ['share'=>'1'] : []))
            .($action === 'assign' ? '#trail-assignment' : ''),true,303);
        exit;
    }
    if ($id === null) {
        $trails = trailTeacherList($db,$teacher);
    }
} catch (QuizAiError | DomainException $e) {
    if ($deletingFromList) {
        if ($fromLibrary) $_SESSION['dashboard_error'] = $e->getMessage();
        else $_SESSION['trail_list_notice'] = ['alert'=>$e->getMessage()];
        header('Location: '.$backUrl,true,303);
        exit;
    }
    http_response_code($e instanceof QuizAiError ? $e->status : 422);
    $error = $e->getMessage();
}
$allowed = isset($trails) || $row || ($id === null && isset($db));
$escape = 'teacherShellEscape';
function trailAdminStatus(array $trail, string $draftLabel): array {
    $state = trailPublicationState($trail);
    $labels = ['archived'=>'Arkiverad', 'draft'=>$draftLabel, 'changed'=>'Publicerad med nytt utkast', 'published'=>'Publicerad'];
    return [$state, $labels[$state]];
}
function trailAdminDate(int $timestamp): DateTimeImmutable {
    return (new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone('Europe/Stockholm'));
}
$assignedTo = [];
if (!empty($trails)) {
    $classroom = classroomRead();
    // Klass, grupp och enskild elev, samma mottagartyper som utdelningen.
    foreach ($classroom['assignments'] ?? [] as $assignmentId => $assignment) {
        if ($assignment['teacher_id'] !== $teacher || $assignment['kind'] !== 'trail' ||
            !in_array($assignment['target_type'],['classes','groups','students'],true)) continue;
        $target = $classroom[$assignment['target_type']][$assignment['target_id']] ?? null;
        if (($target['teacher_id'] ?? null) === $teacher) {
            $assignedTo[$assignment['content_id']][$assignmentId] = $target['name'];
        }
    }
}
$showEditor = empty($row['archived']) && (http_response_code() !== 409 || ($_POST['action'] ?? null) !== 'save');
// Lärarens egna taggar. Ett misslyckat sparande visar det läraren skrev.
$trailTagsValue = $error !== '' && is_string($_POST['tags'] ?? null) ? $_POST['tags'] : (string)($row['tags'] ?? '');
$document = $row ? json_decode($row['draft'],true) : null;
// Utdelningen på stigens egen sida använder samma mottagarlista och samma ruta
// som Innehåll: klass, grupp eller enskild elev.
$shareTargets = [];
$shareActive = [];
$shareEnded = [];
if ($row && $row['published'] && !$row['archived']) {
    $classroom = classroomRead();
    $shareTargets = libraryTargets($classroom, $teacher);
    foreach ($classroom['assignments'] ?? [] as $assignment) {
        if ($assignment['teacher_id'] !== $teacher || $assignment['kind'] !== 'trail' ||
            $assignment['content_id'] !== $id) continue;
        $key = $assignment['target_type'].':'.$assignment['target_id'];
        if (!isset($shareTargets[$key])) continue;
        if (empty($assignment['ended'])) $shareActive[] = $key; else $shareEnded[] = $key;
    }
}
$shareData = $row && $row['published'] && !$row['archived'] && $shareTargets
    ? ' data-content="trail:'.teacherShellEscape($id).'" data-kind="trail"'
        .' data-title="'.teacherShellEscape($document['title'] ?? '').'"'
        .' data-assigned="'.teacherShellEscape(json_encode(array_values($shareActive))).'"'
        .' data-ended="'.teacherShellEscape(json_encode(array_values($shareEnded))).'"'
    : '';
?>
<!doctype html>
<html lang="sv"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Lärstigar</title><link rel="stylesheet" href="../assets/vendor/tailwind-3.4.19.css"><?= teacherShellStylesheet() ?>
<link rel="stylesheet" href="../assets/larstig-editor.css?v=<?= filemtime(__DIR__.'/../assets/larstig-editor.css') ?>">
<link rel="stylesheet" href="../assets/larstig-hotspots.css?v=<?= filemtime(__DIR__.'/../assets/larstig-hotspots.css') ?>">
<link rel="stylesheet" href="../assets/teacher-studio.css?v=<?= filemtime(__DIR__.'/../assets/teacher-studio.css') ?>">
<link rel="stylesheet" href="../assets/studio-moment-layout.css?v=<?= filemtime(__DIR__.'/../assets/studio-moment-layout.css') ?>">
<body class="trail-teacher-page teacher-content-design<?= $row || $creatingDraft ? ' studio-view' : '' ?>"><main class="teacher-main-workspace <?= $row || $creatingDraft ? 'studio-frame' : 'teacher-page' ?>">
<?php if ($row || $creatingDraft) studioBar('trail'); else teacherShell('larstigar','Lärstigar'); ?>
<?php if ($error): ?><p class="trail-alert" role="alert"><?= $escape($error) ?></p><?php endif; ?>
<?php foreach ($notice as $role=>$message): ?>
    <p class="trail-alert" role="<?= $escape($role) ?>"><?= $escape($message) ?></p>
<?php endforeach; ?>
<?php if ($allowed): ?>
<div class="trail-teacher">
<?php if ($row || $creatingDraft): ?><div class="studio-trail-workbench bg-white rounded-2xl border border-sand-200 shadow-sm overflow-visible"><?php endif; ?>
<?php if ($row): ?>
    <header class="studio-trail-head px-4 sm:px-6 py-4 border-b border-sand-200 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 bg-sand-50/60 rounded-t-2xl"<?= $shareData ?>>
        <div class="flex items-start sm:items-center gap-3 min-w-0">
            <a class="studio-btn studio-btn-back" href="<?= $escape($backUrl) ?>"><?= studioIcon('back') ?> <?= $fromLibrary ? 'Innehåll' : 'Alla lärstigar' ?></a>
            <div class="hidden sm:block h-6 w-px bg-sand-200" aria-hidden="true"></div>
            <div class="min-w-0">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h1 id="trail-title" class="text-lg sm:text-xl font-bold text-stone-900 truncate" title="<?= $escape($document['title']) ?>"><?= $escape($document['title']) ?></h1>
                </div>
            <?php [$state, $status] = trailAdminStatus($row, 'Utkast · Sparat'); ?>
            <p class="mt-1.5 flex flex-wrap items-center gap-2 text-xs"><span class="studio-mini" data-state="<?= $state ?>"><?= $status ?></span></p>
            </div>
        </div>
        <div class="studio-actions flex flex-wrap items-center gap-2 sm:gap-2.5 shrink-0">
            <?php if ($showEditor && !$row['archived']): ?>
            <button type="button" class="studio-btn" id="trail-settings" aria-controls="trail-plan" aria-expanded="false"><?= studioIcon('settings') ?> Inställningar</button>
            <button class="studio-btn" form="trail-editor-form" name="action" value="save"><?= studioIcon('save') ?> Spara utkast</button>
            <?php if ($row['published'] && $shareTargets): ?>
            <button type="button" class="studio-btn studio-btn-muted" data-share><?= studioIcon('publish') ?> Dela</button>
            <?php elseif ($row['published']): ?>
            <a class="studio-btn studio-btn-muted" href="#trail-assignment"><?= studioIcon('publish') ?> Dela</a>
            <?php else: ?>
            <a class="studio-btn studio-btn-muted" href="#trail-publication"><?= studioIcon('publish') ?> Publicera &amp; dela</a>
            <?php endif; ?>
            <?php endif; ?>
            <a class="studio-btn studio-btn-accent" id="trail-preview" href="../play/larstig.php?id=<?= $escape($id) ?>&amp;preview=1<?= $shareAfterPublish ? '&amp;share=1' : '' ?>" aria-label="Förhandsgranska utkast"><?= studioIcon('preview') ?> Förhandsgranska</a>
        </div>
    </header>
    <p id="trail-editor-status" class="trail-state" role="status" hidden></p>
    <?php $reviewWarnings = $showEditor && is_array($document) ? trailWarnings($document) : []; ?>
    <?php if ($reviewWarnings): ?>
    <!-- Review support (6.5): the same warnings larstig_validate gives the AI. They never block. -->
    <details class="trail-warnings">
        <summary>Granskningsstöd · <?= count($reviewWarnings) ?> <?= count($reviewWarnings) === 1 ? 'sak' : 'saker' ?> att titta på</summary>
        <ul><?php foreach ($reviewWarnings as $warning): ?><li><?= $escape($warning['message']) ?></li><?php endforeach; ?></ul>
        <p class="trail-state">Varningarna spärrar inte sparning eller publicering.</p>
    </details>
    <?php endif; ?>
    <?php if ($publishReceipt && $row['published']): ?>
    <div class="trail-receipt" role="status">
        <h2>Publicerad: version <?= (int)($publishReceipt['version'] ?? $publishReceipt) ?></h2>
        <p>Eleverna ser den här versionen när den delas ut. Elever som redan har börjat fortsätter på sin version.</p>
        <?php if (is_array($publishReceipt) && !$publishReceipt['reviewed']): ?>
        <p>Du publicerade utan att ha gått igenom den här versionen som elev. <a href="../play/larstig.php?id=<?= $escape($id) ?>&amp;preview=1">Förhandsgranska den nu</a> om du vill kontrollera den i efterhand.</p>
        <?php endif; ?>
        <p class="trail-receipt-actions"><a class="trail-button trail-primary" href="#trail-assignment">Dela nu</a>
            <a class="trail-button" href="../play/larstig.php?id=<?= $escape($id) ?>">Elevlänk</a></p>
    </div>
    <?php endif; ?>

<?php else: ?>
    <section class="trail-list trail-panel" aria-labelledby="trail-list-heading">
        <div class="trail-top"><h1 id="trail-list-heading">Dina lärstigar</h1><a class="trail-button trail-primary" data-trail-detail href="larstig.php?new=1#trail-editor-form">Nytt utkast</a></div>
        <?php if (empty($trails)): ?><p>Här visas dina lärstigar när du har sparat ett utkast.</p><?php endif; ?>
        <?php if (!empty($trails)): ?>
        <div class="trail-list-controls" id="trail-list-controls" hidden>
            <div><label for="trail-list-search">Sök</label><input id="trail-list-search" type="search" placeholder="Titel, tema, målgrupp eller tagg"></div>
            <div><label for="trail-list-status">Status</label><select id="trail-list-status">
                <option value="">Alla statusar</option>
                <option value="draft">Utkast</option>
                <option value="published">Publicerade</option>
                <option value="changed">Publicerade med nytt utkast</option>
                <option value="archived">Arkiverade</option>
            </select></div>
            <div><label for="trail-list-sort">Sortera</label><select id="trail-list-sort">
                <option value="">Nyast först</option>
                <option value="created-asc">Äldst först</option>
                <option value="updated-desc">Senast ändrade först</option>
                <option value="title-asc">Titel A–Ö</option>
                <option value="title-desc">Titel Ö–A</option>
                <option value="theme">Tema</option>
            </select></div>
        </div>
        <div id="trail-list-items" class="striped-list">
        <?php foreach ($trails ?? [] as $trail):
            $entry = json_decode($trail['draft'], true);
            [$state, $status] = trailAdminStatus($trail, 'Utkast');
            $created = $trail['created_at'] === null ? null : trailAdminDate((int)$trail['created_at']);
            $updated = $trail['updated_at'] === null ? null : trailAdminDate((int)$trail['updated_at']);
            $detailUrl = 'larstig.php?'.http_build_query(['id'=>$trail['id']] + $listParams);
            $playUrl = '../play/larstig.php?id='.rawurlencode($trail['id']);
            $recipients = $assignedTo[$trail['id']] ?? [];
        ?>
            <article class="trail-list-row" data-state="<?= $state ?>" data-created="<?= $escape((string)$trail['created_at']) ?>"
                     data-updated="<?= $escape((string)$trail['updated_at']) ?>" data-title="<?= $escape($entry['title']) ?>"
                     data-theme="<?= $escape($entry['theme'] ?? '') ?>" data-audience="<?= $escape($entry['audience'] ?? '') ?>"
                     data-tags="<?= $escape(implode(', ', trailTags($trail))) ?>">
                <div>
                    <a class="trail-list-title" data-trail-detail href="<?= $escape($detailUrl) ?>"><?= $escape($entry['title']) ?></a>
                    <span class="trail-badge" data-state="<?= $state ?>"><?= $status ?></span>
                    <p class="trail-state trail-list-meta">
                        <?php if (!empty($entry['theme'])): ?><span><?= $escape($entry['theme']) ?></span><?php endif; ?>
                        <?php if (!empty($entry['audience'])): ?><span><?= $escape($entry['audience']) ?></span><?php endif; ?>
                        <?php $momentCount = count($entry['moments']); ?>
                        <span><?= $momentCount ?> moment</span>
                        <?php if ($created): ?>
                            <span>Skapad <time datetime="<?= $created->format(DATE_ATOM) ?>"><?= $created->format('Y-m-d') ?></time></span>
                        <?php else: ?><span>Skapandedatum saknas</span><?php endif; ?>
                        <?php if ($updated): ?>
                            <span>Ändrad <time datetime="<?= $updated->format(DATE_ATOM) ?>"><?= $updated->format('Y-m-d') ?></time></span>
                        <?php endif; ?>
                        <?php foreach (trailTags($trail) as $tag): ?><span>#<?= $escape($tag) ?></span><?php endforeach; ?>
                    </p>
                    <?php if ($recipients || $trail['published']): ?>
                        <p class="trail-state trail-list-meta">
                        <?php if ($recipients): ?>
                            <span>Utdelad till</span>
                            <?php foreach ($recipients as $assignmentId => $name): ?>
                                <a href="followup.php?assignment=<?= rawurlencode($assignmentId) ?>" aria-label="<?= $escape('Följ upp '.$name) ?>"><?= $escape($name) ?></a>
                            <?php endforeach; ?>
                        <?php else: ?><span>Inte utdelad</span><?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>
                <div class="trail-actions">
                    <?php if ($state === 'archived'): ?>
                        <a class="trail-button" data-trail-detail href="<?= $escape($detailUrl) ?>">Öppna</a>
                    <?php else: ?>
                        <a class="trail-button" data-trail-detail href="<?= $escape($detailUrl) ?>">Redigera</a>
                        <a class="trail-button" href="<?= $escape($playUrl) ?>&amp;preview=1">Förhandsgranska utkast</a>
                        <?php if ($trail['published']): ?>
                            <a class="trail-button trail-primary" data-trail-detail href="<?= $escape($detailUrl) ?>#trail-assignment">Dela ut</a>
                            <a class="trail-list-pupil-link" href="<?= $escape($playUrl) ?>">Elevlänk</a>
                            <button type="button" class="trail-button" data-trail-copy="<?= $escape($playUrl) ?>" hidden>Kopiera elevlänk</button>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php teacherTrailDeleteForm($detailUrl,$trail,$entry['title'],'trail-button trail-danger',true); ?>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
        <p id="trail-list-empty" class="trail-state" hidden>Inga lärstigar matchar dina filter.</p>
        <p id="trail-list-feedback" class="trail-state" role="status"></p>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if (!empty($row['archived'])): ?>
    <form method="post"><?= csrfField() ?><button class="trail-button" name="action" value="restore">Återställ till biblioteket</button></form>
<?php elseif ($showEditor && ($row || $creatingDraft)): ?>
    <?php if (!$row): ?><header class="studio-workbench-head flex items-center justify-between gap-3"><h1>Ny lärstig</h1><button class="studio-btn studio-btn-accent" form="trail-editor-form" name="action" value="save"><?= studioIcon('save') ?> Spara utkast</button></header><?php endif; ?>
    <form method="post" id="trail-editor-form"><?= csrfField() ?>
        <input type="hidden" name="revision" value="<?= $escape($row['draft_revision'] ?? '') ?>">
        <input type="hidden" id="trail-tags" name="tags" value="<?= $escape($trailTagsValue) ?>">
        <div id="trail-fields" class="trail-fields studio-trail-grid grid grid-cols-1 md:grid-cols-[280px_minmax(0,1fr)] lg:grid-cols-[305px_minmax(0,1fr)]" data-images="<?= $escape(json_encode($ownedImages ?? [])) ?>" data-icons="<?= $escape(json_encode(trailIconLibrary())) ?>" hidden></div>
        <details id="trail-json" class="trail-panel trail-advanced" open>
            <summary>Redigera JSON</summary>
            <p><label for="document">Lärstig som JSON</label></p>
            <textarea id="document" name="document" rows="16" required><?= $escape($input) ?></textarea>
        </details>
    </form>
<?php elseif ($row || $creatingDraft): ?><pre><?= $escape($input) ?></pre><?php endif; ?>
<?php if ($row || $creatingDraft): ?></div><?php endif; ?>
    <?php if (!empty($row['published']) && !$row['archived']): ?>
    <section id="trail-assignment" class="trail-panel trail-assignment" aria-labelledby="trail-assignment-heading"<?= $shareData ?>>
        <h2 id="trail-assignment-heading">Dela ut lärstigen</h2>
        <?php if ($assignmentReceipt): ?>
            <?php $shared = array_filter($assignmentReceipt, static fn($entry)=>empty($entry['ended']));
                  $stopped = array_filter($assignmentReceipt, static fn($entry)=>!empty($entry['ended'])); ?>
            <p role="status">
                <?php if ($shared): ?>Utdelad till <?= $escape(implode(', ',array_unique(array_column($shared,'name')))) ?>.<?php endif; ?>
                <?php if ($stopped): ?>Avslutad för <?= $escape(implode(', ',array_unique(array_column($stopped,'name')))) ?>. Eleverna hittar den under Tidigare.<?php endif; ?>
                <?php if (count($shared) === 1): $entry = reset($shared); ?>
                <a href="followup.php?assignment=<?= $escape(rawurlencode($entry['id'])) ?>">Följ upp utdelningen</a>
                <?php elseif ($shared): ?>
                <a href="followup.php">Utdelat och resultat</a>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if ($shareTargets): ?>
        <p>Klass, grupp eller enskild elev. De som redan har lärstigen är förkryssade; kryssa ur för att avsluta utdelningen.</p>
        <button type="button" class="trail-button trail-primary" data-share>Dela ut</button>
        <?php else: ?><p>Lägg till elever i en klass under <a href="classes.php">Klasser</a> för att kunna dela ut.</p><?php endif; ?>
    </section>
    <?php endif; ?>
<?php if ($row && !$row['archived']): ?>
    <div class="trail-management" id="trail-publication">
        <?php $reviewedDraft = trailReviewed($db,$id,$row['draft_revision']); ?>
        <?php if (!$reviewedDraft && $row['draft_revision'] !== $row['published']): ?>
        <p>Du har inte gått igenom den här versionen som elev. Du kan publicera ändå.</p>
        <?php endif; ?>
        <?php if ($row['published']): ?><a href="../play/larstig.php?id=<?= $escape($id) ?>">Elevlänk</a><?php endif; ?>
        <?php if ($row['draft_revision'] !== $row['published']): ?>
            <form method="post"><?= csrfField() ?>
                <input type="hidden" name="revision" value="<?= $escape($row['draft_revision']) ?>">
                <button class="trail-button" name="action" value="publish"<?= $reviewedDraft ? '' : ' onclick="return confirm(\'Publicera utan att ha gått igenom versionen som elev? Eleverna får den här versionen när den delas ut.\')"' ?>><?php
                    if ($shareAfterPublish) echo 'Publicera och välj mottagare';
                    else echo $reviewedDraft ? 'Publicera granskad version' : 'Publicera utan genomgång';
                ?></button>
            </form>
        <?php endif; ?>
        <details class="trail-advanced"><summary>Avancerat</summary>
            <form method="post"><?= csrfField() ?>
                <?php if ($row['published']): ?><button class="trail-button" name="action" value="unpublish">Avpublicera</button><?php endif; ?>
                <button class="trail-button" name="action" value="archive">Arkivera</button>
            </form>
        </details>
    </div>
<?php endif; ?>
<?php if ($row || $creatingDraft): ?>
    <div class="trail-management">
        <?php if ($row): ?>
            <?php teacherTrailDeleteForm('larstig.php?'.http_build_query(['id'=>$id] + $listParams),$row,$document['title'],'trail-button trail-danger'); ?>
        <?php else: ?>
            <a class="trail-button trail-danger" href="<?= $escape($backUrl) ?>"
               onclick="return confirm('Kasta utkastet? Det du har skrivit försvinner.')">Kasta utkast</a>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>
<?php endif; ?>
</main>
<?php if ($shareTargets): libraryShareDialog($shareTargets); ?>
<script src="../engine/teacher-share-dialog.js?v=<?= filemtime(__DIR__.'/../engine/teacher-share-dialog.js') ?>" defer></script>
<?php endif; ?>
<script src="../engine/larstig-hotspots.js?v=<?= filemtime(__DIR__.'/../engine/larstig-hotspots.js') ?>" defer></script>
<?php if (!empty($trails)): ?><script src="../engine/larstig-list.js?v=<?= filemtime(__DIR__.'/../engine/larstig-list.js') ?>" defer></script><?php endif; ?>
<script src="../engine/larstig-icons.js?v=<?= filemtime(__DIR__.'/../engine/larstig-icons.js') ?>" defer></script>
<script src="../engine/larstig-editor.js?v=<?= filemtime(__DIR__.'/../engine/larstig-editor.js') ?>" defer></script></body></html>
