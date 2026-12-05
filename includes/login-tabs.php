<nav class="ls-steps login-tabs" aria-label="Välj inloggning">
    <a class="ls-step-link login-tab" href="<?= $isPupilLogin ? '' : 'student/' ?>"<?= $isPupilLogin ? ' aria-current="page"' : '' ?>>
        <span class="ls-step-icon">Elev<?php if ($isPupilLogin): ?><span aria-hidden="true">✓</span><?php endif; ?></span>
    </a>
    <a class="ls-step-link login-tab login-tab--teacher" href="<?= $isPupilLogin ? '../index.php' : 'index.php' ?>"<?= !$isPupilLogin ? ' aria-current="page"' : '' ?>>
        <span class="ls-step-icon">Lärare<?php if (!$isPupilLogin): ?><span aria-hidden="true">✓</span><?php endif; ?></span>
    </a>
</nav>
