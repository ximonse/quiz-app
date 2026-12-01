<?php
require_once __DIR__.'/../config.php';
require_once __DIR__.'/../includes/teacher-shell.php';
require_once __DIR__.'/../includes/larstig-import.php';

requireTeacher();
header('Cache-Control: no-store');
$teacher = getCurrentTeacherID();
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;
$error = '';
$row = null;
$input = '';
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
            if (($_SESSION['trail_preview_complete'][$id] ?? null) !== $revision) {
                throw new QuizAiError('Genomför förhandsgranskningen av aktuellt utkast före publicering.',409);
            }
            trailPublish($db,$teacher,$id,$revision);
        } elseif (in_array($action,['unpublish','archive'],true) && $id !== null) {
            trailHide($db,$teacher,$id,$action === 'archive');
        } elseif ($action === 'restore' && $id !== null) {
            trailQuery($db,'UPDATE trails SET archived=0 WHERE id=? AND teacher=?',[$id,$teacher]);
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
} catch (QuizAiError $e) {
    http_response_code($e->status);
    $error = $e->getMessage();
}
$allowed = isset($trails) || $row || ($id === null && isset($db));
$escape = 'teacherShellEscape';
?>
<!doctype html>
<html lang="sv"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Lärstigar</title><link rel="stylesheet" href="../assets/teacher-shell.css">
<link rel="stylesheet" href="../assets/larstig-editor.css?v=<?= filemtime(__DIR__.'/../assets/larstig-editor.css') ?>">
<main class="teacher-page">
<?php teacherShell('innehall','Lärstigar'); ?>
<?php if ($error): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
<?php if ($allowed): ?>
<nav aria-label="Lärstigar">
    <a href="larstig.php">Nytt utkast</a>
    <ul>
    <?php foreach ($trails ?? [] as $trail): ?>
        <li><a href="?id=<?= $escape($trail['id']) ?>"><?= $escape(json_decode($trail['draft'],true)['title']) ?></a>
        · <?= $trail['archived'] ? 'Arkiverad' : (!$trail['published'] ? 'Utkast' : ($trail['published'] === $trail['draft_revision'] ? 'Publicerad' : 'Publicerad med nytt utkast')) ?></li>
    <?php endforeach; ?>
    </ul>
</nav>
<?php if ($row): ?>
    <p><a href="../play/larstig.php?id=<?= $escape($id) ?>&amp;preview=1">Förhandsgranska utkast</a>
    <?php if ($row['published']): ?> · <a href="../play/larstig.php?id=<?= $escape($id) ?>">Elevlänk</a><?php endif; ?></p>
    <?php if (!$row['archived']): ?>
        <form method="post"><?= csrfField() ?>
        <?php if ($row['published']): ?><button name="action" value="unpublish">Avpublicera</button><?php endif; ?>
        <button name="action" value="archive">Arkivera</button></form>
    <?php endif; ?>
    <?php if (!$row['archived'] && $row['draft_revision'] !== $row['published']): ?>
        <form method="post"><?= csrfField() ?>
        <input type="hidden" name="revision" value="<?= $escape($row['draft_revision']) ?>">
        <button name="action" value="publish">Publicera granskad version</button></form>
    <?php endif; ?>
<?php endif; ?>
<?php if (!empty($row['archived'])): ?><p>Arkiverad lärstig</p>
<form method="post"><?= csrfField() ?><button name="action" value="restore">Återställ som utkast</button></form>
<?php elseif (http_response_code() !== 409 || ($_POST['action'] ?? null) !== 'save'): ?>
<form method="post"><?= csrfField() ?>
    <input type="hidden" name="revision" value="<?= $escape($row['draft_revision'] ?? '') ?>">
    <div id="trail-fields" class="trail-fields" data-images="<?= $escape(json_encode($ownedImages ?? [])) ?>" hidden></div>
    <details id="trail-json" open>
    <summary>Redigera JSON</summary>
    <p><label for="document">Lärstig som JSON</label></p>
    <textarea id="document" name="document" rows="16" cols="72" style="width:100%;max-width:60rem" required><?= $escape($input) ?></textarea>
    </details>
    <p><button name="action" value="save">Spara utkast</button></p>
</form>
<?php else: ?><pre><?= $escape($input) ?></pre><?php endif; ?>
<?php endif; ?>
</main>
<script src="../engine/larstig-editor.js?v=<?= filemtime(__DIR__.'/../engine/larstig-editor.js') ?>" defer></script></html>
