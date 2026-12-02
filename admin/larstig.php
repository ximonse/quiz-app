<?php
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/teacher-shell.php';
require_once __DIR__.'/../includes/larstig-import.php';
require_once __DIR__.'/../includes/classroom-admin.php';

if (!isLoggedInAsTeacher()) { header('Location: ../index.php'); exit; }
header('Cache-Control: no-store');
$teacher = getCurrentTeacherID();
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;
$creatingDraft = $id === null && (($_GET['new'] ?? null) === '1' || $_SERVER['REQUEST_METHOD'] === 'POST');
$error = '';
$row = null;
$input = '';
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
        header('Location: larstig.php?id='.rawurlencode($id),true,303);
        exit;
    }
    $trails = trailQuery($db,'SELECT id,draft,published,draft_revision,archived FROM trails WHERE teacher=? ORDER BY rowid DESC',[$teacher])->fetchAll(PDO::FETCH_ASSOC);
} catch (QuizAiError | DomainException $e) {
    http_response_code($e instanceof QuizAiError ? $e->status : 422);
    $error = $e->getMessage();
}
$allowed = isset($trails) || $row || ($id === null && isset($db));
$escape = 'teacherShellEscape';
function trailAdminStatus(array $trail, string $draftLabel): array {
    if ($trail['archived']) return ['archived', 'Arkiverad'];
    if (!$trail['published']) return ['draft', $draftLabel];
    if ($trail['published'] !== $trail['draft_revision']) return ['changed', 'Publicerad med nytt utkast'];
    return ['published', 'Publicerad'];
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
    <a class="trail-button trail-back" href="larstig.php">‹ Alla lärstigar</a>
    <div class="trail-top trail-panel trail-overview">
        <div>
            <h1 id="trail-title"><?= $escape($document['title']) ?></h1>
            <?php [$state, $status] = trailAdminStatus($row, 'Opublicerat utkast'); ?>
            <p class="trail-state"><span class="trail-badge" data-state="<?= $state ?>"><?= $status ?></span>
                <?php if ($document['audience'] !== ''): ?> · <?= $escape($document['audience']) ?><?php endif; ?></p>
        </div>
        <div class="trail-actions">
            <a class="trail-button" id="trail-preview" href="../play/larstig.php?id=<?= $escape($id) ?>&amp;preview=1">Förhandsgranska utkast</a>
            <?php if ($showEditor): ?><button class="trail-button trail-primary" form="trail-editor-form" name="action" value="save">Spara utkast</button><?php endif; ?>
        </div>
    </div>
    <p id="trail-editor-status" class="trail-state" role="status" hidden></p>
    <?php if ($row['published'] && !$row['archived']): ?>
    <section class="trail-panel trail-assignment" aria-labelledby="trail-assignment-heading">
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
    <nav class="trail-list trail-panel" aria-label="Lärstigar">
        <div class="trail-top"><h1>Dina lärstigar</h1><a class="trail-button trail-primary" href="larstig.php?new=1#trail-editor-form">Nytt utkast</a></div>
        <?php if (empty($trails)): ?><p>Här visas dina lärstigar när du har sparat ett utkast.</p><?php endif; ?>
        <?php foreach ($trails ?? [] as $trail):
            $entry = json_decode($trail['draft'], true);
            [$state, $status] = trailAdminStatus($trail, 'Utkast');
        ?>
            <a class="trail-list-row" href="?id=<?= $escape($trail['id']) ?>">
                <div>
                    <strong><?= $escape($entry['title']) ?></strong>
                    <span class="trail-badge" data-state="<?= $state ?>"><?= $status ?></span>
                    <?php if (!empty($entry['audience'])): ?><div class="trail-state"><?= $escape($entry['audience']) ?></div><?php endif; ?>
                </div>
                <span class="trail-list-open" aria-hidden="true">Öppna ›</span>
            </a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
<?php if (!empty($row['archived'])): ?>
    <form method="post"><?= csrfField() ?><button class="trail-button" name="action" value="restore">Återställ som utkast</button></form>
<?php elseif ($showEditor && ($row || $creatingDraft)): ?>
    <form method="post" id="trail-editor-form"><?= csrfField() ?>
        <input type="hidden" name="revision" value="<?= $escape($row['draft_revision'] ?? '') ?>">
        <div id="trail-fields" class="trail-fields" data-images="<?= $escape(json_encode($ownedImages ?? [])) ?>" hidden></div>
        <details id="trail-json" class="trail-panel trail-advanced" open>
            <summary>Redigera JSON</summary>
            <p><label for="document">Lärstig som JSON</label></p>
            <textarea id="document" name="document" rows="16" required><?= $escape($input) ?></textarea>
        </details>
        <?php if (!$row): ?><p><button class="trail-button trail-primary" name="action" value="save">Spara utkast</button></p><?php endif; ?>
    </form>
<?php elseif ($row || $creatingDraft): ?><pre><?= $escape($input) ?></pre><?php endif; ?>
<?php if ($row && !$row['archived']): ?>
    <div class="trail-management">
        <?php if ($row['published']): ?><a href="../play/larstig.php?id=<?= $escape($id) ?>">Elevlänk</a><?php endif; ?>
        <?php if ($row['draft_revision'] !== $row['published']): ?>
            <form method="post"><?= csrfField() ?>
                <input type="hidden" name="revision" value="<?= $escape($row['draft_revision']) ?>">
                <button class="trail-button" name="action" value="publish">Publicera granskad version</button>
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
<script src="../engine/larstig-editor.js?v=<?= filemtime(__DIR__.'/../engine/larstig-editor.js') ?>" defer></script></body></html>
