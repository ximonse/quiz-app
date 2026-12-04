<?php
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/teacher-shell.php';
require_once __DIR__.'/../includes/larstig-import.php';
require_once __DIR__.'/../includes/classroom-admin.php';

if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }
header('Cache-Control: no-store');
$teacher = getCurrentTeacherID();
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;
$listParams = array_filter(array_intersect_key($_GET, array_flip(['q', 'status', 'sort', 'library', 'kind', 'tag'])), 'is_string');
$fromLibrary = ($listParams['library'] ?? '') === '1';
$shareAfterPublish = $fromLibrary && ($_GET['share'] ?? '') === '1';
$backParams = $listParams;
unset($backParams['library']);
$listQuery = $backParams ? '?'.http_build_query($backParams) : '';
$creatingDraft = $id === null && (($_GET['new'] ?? null) === '1' || $_SERVER['REQUEST_METHOD'] === 'POST');
$error = '';
$row = null;
$input = $creatingDraft ? json_encode([
    'schemaVersion'=>1, 'title'=>'', 'audience'=>'', 'learningGoals'=>[], 'moments'=>[
        ['id'=>'opening','label'=>'prepare','title'=>'Introduktion','blocks'=>[['id'=>'intro','type'=>'introduction','body'=>'']]],
        ['id'=>'closing','label'=>'finish','title'=>'Avslutning','blocks'=>[['id'=>'end','type'=>'conclusion','summary'=>'','nextAction'=>'']]],
    ],
],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR) : '';
$assignmentReceipt = $_SESSION['trail_assignment'][$id] ?? null;
unset($_SESSION['trail_assignment'][$id]);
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
        if ($action === 'publish' && $id !== null) {
            trailPublish($db,$teacher,$id,$revision,($_SESSION['trail_preview_complete'][$id] ?? null) === $revision);
            if ($shareAfterPublish) {
                header('Location: dashboard.php?'.http_build_query(['share'=>'trail:'.$id,'kind'=>'trail'] + $backParams),true,303);
                exit;
            }
        } elseif ($action === 'assign' && $id !== null) {
            $classId = is_string($_POST['class_id'] ?? null) ? $_POST['class_id'] : '';
            $_SESSION['trail_assignment'][$id] = classroomUpdate(static function (&$data) use ($teacher,$classId,$id) {
                $receipt = classroomAssign($data,$teacher,'classes',$classId,'trail',$id,'teacher');
                if ($receipt['recipients'] === 0) throw new DomainException('Välj en klass med elever.');
                return $receipt;
            });
        } elseif (in_array($action,['unpublish','archive'],true) && $id !== null) {
            trailHide($db,$teacher,$id,$action === 'archive');
        } elseif ($action === 'restore' && $id !== null) {
            trailRestore($db,$teacher,$id);
        } elseif ($action === 'save' && is_string($_POST['document'] ?? null)) {
            $input = $_POST['document'];
            $id = trailSaveDraft($db,$teacher,$id,$revision,trailImport($input,$teacher));
        } else {
            throw new QuizAiError('Okänd handling.');
        }
        header('Location: larstig.php?'.http_build_query(['id'=>$id] + $listParams + ($shareAfterPublish ? ['share'=>'1'] : [])),true,303);
        exit;
    }
    if ($id === null) {
        $trails = trailTeacherList($db,$teacher);
    }
} catch (QuizAiError | DomainException $e) {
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
    foreach ($classroom['assignments'] ?? [] as $assignmentId => $assignment) {
        if ($assignment['teacher_id'] !== $teacher || $assignment['kind'] !== 'trail' || $assignment['target_type'] !== 'classes') continue;
        $class = $classroom['classes'][$assignment['target_id']] ?? null;
        if (($class['teacher_id'] ?? null) === $teacher) {
            $assignedTo[$assignment['content_id']][$assignmentId] = $class['name'];
        }
    }
}
$showEditor = empty($row['archived']) && (http_response_code() !== 409 || ($_POST['action'] ?? null) !== 'save');
$document = $row ? json_decode($row['draft'],true) : null;
$classes = [];
$classSizes = [];
if ($row && $row['published'] && !$row['archived']) {
    $classroom = classroomRead();
    $classes = array_filter($classroom['classes'] ?? [], static fn($class) => $class['teacher_id'] === $teacher);
    uasort($classes, static fn($a,$b) => strnatcasecmp($a['name'],$b['name']));
    foreach ($classroom['students'] ?? [] as $student) {
        if (!empty($student['active']) && $student['teacher_id'] === $teacher && isset($classes[$student['class_id']])) {
            $classId = $student['class_id'];
            $classSizes[$classId] = ($classSizes[$classId] ?? 0) + 1;
        }
    }
}
?>
<!doctype html>
<html lang="sv"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Lärstigar</title><link rel="stylesheet" href="../assets/teacher-shell.css?v=<?= filemtime(__DIR__.'/../assets/teacher-shell.css') ?>">
<link rel="stylesheet" href="../assets/larstig-editor.css?v=<?= filemtime(__DIR__.'/../assets/larstig-editor.css') ?>">
<link rel="stylesheet" href="../assets/larstig-hotspots.css?v=<?= filemtime(__DIR__.'/../assets/larstig-hotspots.css') ?>">
<body class="trail-teacher-page teacher-content-design"><main class="teacher-page">
<?php teacherShell('larstigar','Lärstigar'); ?>
<?php if ($error): ?><p class="trail-alert" role="alert"><?= $escape($error) ?></p><?php endif; ?>
<?php if ($allowed): ?>
<div class="trail-teacher">
<?php if ($row): ?>
    <a class="trail-button trail-back" href="<?= ($fromLibrary ? 'dashboard.php' : 'larstig.php').$escape($listQuery) ?>"><?= $fromLibrary ? '‹ Innehåll' : '‹ Alla lärstigar' ?></a>
    <div class="trail-top trail-panel trail-overview">
        <div>
            <h1 id="trail-title"><?= $escape($document['title']) ?></h1>
            <?php [$state, $status] = trailAdminStatus($row, 'Opublicerat utkast'); ?>
            <p class="trail-state"><span class="trail-badge" data-state="<?= $state ?>"><?= $status ?></span>
                <?php if ($document['audience'] !== ''): ?> · <?= $escape($document['audience']) ?><?php endif; ?></p>
        </div>
        <div class="trail-actions">
            <?php if ($showEditor && !$row['archived']): ?>
            <button type="button" class="trail-button" id="trail-settings" aria-controls="trail-plan" aria-expanded="false">Inställningar</button>
            <?php if ($row['published']): ?>
            <a class="trail-button" href="dashboard.php?<?= $escape(http_build_query(['kind'=>'trail','share'=>'trail:'.$id])) ?>">Dela</a>
            <?php else: ?>
            <a class="trail-button" href="#trail-publication">Publicera</a>
            <?php endif; ?>
            <?php endif; ?>
            <a class="trail-button" id="trail-preview" href="../play/larstig.php?id=<?= $escape($id) ?>&amp;preview=1<?= $shareAfterPublish ? '&amp;share=1' : '' ?>">Förhandsgranska utkast</a>
            <?php if ($showEditor): ?><button class="trail-button trail-primary" form="trail-editor-form" name="action" value="save">Spara utkast</button><?php endif; ?>
        </div>
    </div>
    <p id="trail-editor-status" class="trail-state" role="status" hidden></p>
    <?php if ($row['published'] && !$row['archived']): ?>
    <section id="trail-assignment" class="trail-panel trail-assignment" aria-labelledby="trail-assignment-heading">
        <h2 id="trail-assignment-heading">Dela ut lärstigen</h2>
        <?php if ($assignmentReceipt): ?>
            <p role="status">Utdelad till <?= $escape($assignmentReceipt['target_name']) ?> · <?= (int)$assignmentReceipt['recipients'] ?> <?= $assignmentReceipt['recipients']===1 ? 'elev' : 'elever' ?>.
            <a href="followup.php?assignment=<?= $escape(rawurlencode($assignmentReceipt['assignment']['id'])) ?>">Följ upp utdelningen</a></p>
        <?php endif; ?>
        <?php if ($classSizes): ?>
        <form method="post" class="trail-management">
            <?= csrfField() ?>
            <label for="trail-class">Klass</label>
            <select id="trail-class" name="class_id" required>
                <option value="">Välj klass</option>
                <?php foreach ($classes as $classId=>$class): $size=$classSizes[$classId] ?? 0; ?>
                <option value="<?= $escape($classId) ?>"<?= $size===0 ? ' disabled' : '' ?>><?= $escape($class['name']) ?> · <?= $size ?> <?= $size===1 ? 'elev' : 'elever' ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="trail-button trail-primary" name="action" value="assign">Dela ut</button>
        </form>
        <?php else: ?><p>Lägg till elever i en klass under <a href="classes.php">Klasser</a> för att kunna dela ut.</p><?php endif; ?>
    </section>
    <?php endif; ?>
<?php else: ?>
    <section class="trail-list trail-panel" aria-labelledby="trail-list-heading">
        <div class="trail-top"><h1 id="trail-list-heading">Dina lärstigar</h1><a class="trail-button trail-primary" data-trail-detail href="larstig.php?new=1#trail-editor-form">Nytt utkast</a></div>
        <?php if (empty($trails)): ?><p>Här visas dina lärstigar när du har sparat ett utkast.</p><?php endif; ?>
        <?php if (!empty($trails)): ?>
        <div class="trail-list-controls" id="trail-list-controls" hidden>
            <div><label for="trail-list-search">Sök</label><input id="trail-list-search" type="search" placeholder="Titel, tema eller målgrupp"></div>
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
        <div id="trail-list-items">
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
                     data-theme="<?= $escape($entry['theme'] ?? '') ?>" data-audience="<?= $escape($entry['audience'] ?? '') ?>">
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
    <form method="post"><?= csrfField() ?><button class="trail-button" name="action" value="restore">Återställ som utkast</button></form>
<?php elseif ($showEditor && ($row || $creatingDraft)): ?>
    <form method="post" id="trail-editor-form"><?= csrfField() ?>
        <input type="hidden" name="revision" value="<?= $escape($row['draft_revision'] ?? '') ?>">
        <div id="trail-fields" class="trail-fields" data-images="<?= $escape(json_encode($ownedImages ?? [])) ?>" data-icons="<?= $escape(json_encode(trailIconLibrary())) ?>" hidden></div>
        <details id="trail-json" class="trail-panel trail-advanced" open>
            <summary>Redigera JSON</summary>
            <p><label for="document">Lärstig som JSON</label></p>
            <textarea id="document" name="document" rows="16" required><?= $escape($input) ?></textarea>
        </details>
        <?php if (!$row): ?><p><button class="trail-button trail-primary" name="action" value="save">Spara utkast</button></p><?php endif; ?>
    </form>
<?php elseif ($row || $creatingDraft): ?><pre><?= $escape($input) ?></pre><?php endif; ?>
<?php if ($row && !$row['archived']): ?>
    <div class="trail-management" id="trail-publication">
        <?php if ($shareAfterPublish && !$row['published'] && ($_SESSION['trail_preview_complete'][$id] ?? null) !== $row['draft_revision']): ?>
        <p>Slutför förhandsgranskningen som elev före publicering.</p>
        <?php endif; ?>
        <?php if ($row['published']): ?><a href="../play/larstig.php?id=<?= $escape($id) ?>">Elevlänk</a><?php endif; ?>
        <?php if ($row['draft_revision'] !== $row['published']): ?>
            <form method="post"><?= csrfField() ?>
                <input type="hidden" name="revision" value="<?= $escape($row['draft_revision']) ?>">
                <button class="trail-button" name="action" value="publish"><?= $shareAfterPublish ? 'Publicera och välj mottagare' : 'Publicera granskad version' ?></button>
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
</div>
<?php endif; ?>
</main>
<script src="../engine/larstig-hotspots.js?v=<?= filemtime(__DIR__.'/../engine/larstig-hotspots.js') ?>" defer></script>
<?php if (!empty($trails)): ?><script src="../engine/larstig-list.js?v=<?= filemtime(__DIR__.'/../engine/larstig-list.js') ?>" defer></script><?php endif; ?>
<script src="../engine/larstig-icons.js?v=<?= filemtime(__DIR__.'/../engine/larstig-icons.js') ?>" defer></script>
<script src="../engine/larstig-editor.js?v=<?= filemtime(__DIR__.'/../engine/larstig-editor.js') ?>" defer></script></body></html>
