<?php
// Gemensam header för lärarsidorna. Samma länkar, samma ordning och samma
// markering av var man är, oavsett vilken stilmall sidan i övrigt använder:
// stilen ligger i assets/teacher-shell.css och är scopad till .teacher-shell,
// så den inte rör någon annan del av sidan.
//
// $current är fliken sidan hör till, inte sidan själv: klass-, elev- och
// kortvyerna hör till Klasser, statistiken hör till Innehåll.

function teacherShellEscape($value): string { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }

// En enda väg in till den gemensamma stilmallen. Sidorna laddade den tidigare
// var för sig, och bara två av dem hade ?v=filemtime: efter en driftsättning kunde
// därför vissa lärarvyer visa gammal cachad CSS och ett sidhuvud som såg ut som förr.
function teacherShellStylesheet(string $prefix='../'): string {
    $file=__DIR__.'/../assets/teacher-shell.css';
    $version=is_file($file) ? filemtime($file) : 0;
    return '<link rel="stylesheet" href="'.teacherShellEscape($prefix).'assets/teacher-shell.css?v='.$version.'">';
}

// Andra raden hör till fliken man står i, inte till appen som helhet: att visa
// elevkort i quizbiblioteket och importfunktionen i klassvyn gör bara raden
// längre utan att hjälpa. Logga ut finns överallt.
function teacherShellSideLinks(string $current): array {
    $perTab=[
        'innehall'=>[['batch-import.php','Importera flera quiz'],['browser-ids.php','Oinloggade spelare']],
        'klasser'=>[['pupil.php','Hitta elev'],['cards.php','Inloggningskort']],
        'uppfoljning'=>[['pupil.php','Hitta elev'],['cards.php','Inloggningskort']],
    ];
    return array_merge($perTab[$current] ?? [],[['../index.php?logout=1','Logga ut']]);
}
// Etikett vars bredd är reserverad för fetstil. Den aktiva posten är fet, och utan
// den här reserveringen blev raden några pixlar bredare när man bytte flik, så att
// alla poster efter den hoppade i sidled. data-label är samma text; CSS ritar den
// i fet stil, osynlig och utan höjd, och låter den sätta bredden.
function teacherNavLabel(string $text): string {
    $safe=teacherShellEscape($text);
    return '<span class="teacher-nav-label" data-label="'.$safe.'">'.$safe.'</span>';
}
function teacherNavigation(string $current, bool $library = false, bool $allowTrailCreation = true): void {
    $hasTrails = (bool)getenv('LARSTIG_DATA_DIR');
    $content = $hasTrails ? ['all'=>'Alla', 'quiz'=>'Quiz', 'trail'=>'Lärstig'] : ['all'=>'Quiz'];
    $tools = match ($current) {
        'admin' => 'klasser',
        'followup', 'activity' => 'uppfoljning',
        default => 'innehall',
    };
    ?>
    <nav class="teacher-main-nav" aria-label="Huvudmeny">
        <span class="teacher-brand">Quiz &amp; Lärstigar</span>
        <div class="teacher-kind-pills" role="group" aria-label="Innehåll">
            <?php foreach ($content as $kind => $label): ?>
                <a href="dashboard.php<?= $kind === 'all' ? '' : '?kind='.$kind ?>"
                    data-kind="<?= $kind === 'all' ? '' : $kind ?>"<?= $current === $kind ? ' aria-current="page"' : '' ?>><?= teacherNavLabel($label) ?></a>
            <?php endforeach; ?>
        </div>
        <div class="teacher-main-links">
            <a href="classes.php"<?= $current === 'admin' ? ' aria-current="page"' : '' ?>><?= teacherNavLabel('Admin') ?></a>
            <a href="followup.php"<?= $current === 'followup' ? ' aria-current="page"' : '' ?>><?= teacherNavLabel('Uppföljning') ?></a>
            <a href="activity.php"<?= $current === 'activity' ? ' aria-current="page"' : '' ?>><?= teacherNavLabel('Aktivitet') ?></a>
        </div>
        <div class="teacher-nav-actions">
            <details class="teacher-nav-menu teacher-tools-menu" data-teacher-menu>
                <summary><span class="teacher-nav-label">Meny</span></summary>
                <div class="teacher-nav-options">
                    <?php if ($library): ?><button type="button" onclick="this.closest('details').open=false;toggleInfoModal()"><span class="teacher-nav-label">Så funkar appen</span></button><?php endif; ?>
                    <?php if (teacherCanManageAiConnections()): ?><a href="ai.php"><span class="teacher-nav-label">AI-anslutning</span></a><?php endif; ?>
                    <?php foreach (teacherShellSideLinks($tools) as [$href, $label]): ?>
                        <a href="<?= teacherShellEscape($href) ?>"><span class="teacher-nav-label"><?= teacherShellEscape($label) ?></span></a>
                    <?php endforeach; ?>
                </div>
            </details>
            <details class="teacher-nav-menu teacher-create-menu" data-teacher-menu>
                <summary><span class="teacher-nav-label">Skapa <span aria-hidden="true">⌄</span></span></summary>
                <div class="teacher-nav-options">
                    <a href="create.php"><span class="teacher-nav-label">Quiz</span></a>
                    <?php if ($hasTrails && $allowTrailCreation): ?>
                        <a href="larstig.php?new=1&amp;library=1#trail-editor-form"<?= $library ? ' data-library-link' : '' ?>><span class="teacher-nav-label">Lärstig</span></a>
                    <?php endif; ?>
                </div>
            </details>
        </div>
    </nav>
    <script defer src="../engine/teacher-navigation.js?v=<?= filemtime(__DIR__.'/../engine/teacher-navigation.js') ?>"></script>
    <?php
}

function teacherShell(string $current, string $title, string $meta=''): void {
    teacherNavigation(match ($current) {
        'klasser' => 'admin',
        'uppfoljning' => 'followup',
        'aktivitet' => 'activity',
        'larstigar' => 'trail',
        default => 'all',
    });
    echo '<div class="teacher-shell"><div class="teacher-shell-top"><div><h1>'.teacherShellEscape($title).'</h1>';
    if ($meta !== '') echo '<p class="teacher-shell-meta">'.teacherShellEscape($meta).'</p>';
    echo '</div></div></div>';
}
