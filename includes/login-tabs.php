<nav class="login-tabs" aria-label="Välj inloggning">
    <a class="ls-button login-tab" href="<?= $isPupilLogin ? '' : 'student/' ?>"<?= $isPupilLogin ? ' aria-current="page"' : '' ?>>
        Elev<?php if ($isPupilLogin): ?><span aria-hidden="true">✓</span><?php endif; ?>
    </a>
    <a class="ls-button login-tab login-tab--teacher" href="<?= $isPupilLogin ? '../index.php' : 'index.php' ?>"<?= !$isPupilLogin ? ' aria-current="page"' : '' ?>>
        Lärare<?php if (!$isPupilLogin): ?><span aria-hidden="true">✓</span><?php endif; ?>
    </a>
</nav>
