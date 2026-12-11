<?php
function trailIconLibrary(): array {
    static $icons;
    return $icons ??= json_decode(file_get_contents(__DIR__.'/../assets/larstig-icons.json'),true,flags:JSON_THROW_ON_ERROR);
}

function trailCustomIcon(array $icon,callable $svg): ?string {
    $source=$icon['png'] ?? null;
    if (is_string($source) && preg_match('~^data:image/png;base64,[A-Za-z0-9+/=]+$~D',$source)) {
        return '<img class="ls-icon" src="'.htmlspecialchars($source,ENT_QUOTES,'UTF-8').'" alt="">';
    }
    $name=$icon['name'] ?? '';
    return is_string($name) && isset(trailIconLibrary()[$name]) ? $svg(trailIconLibrary()[$name][1]) : null;
}
