
<?php
require_once __DIR__.'/teacher-shell.php';

// Shared chrome for the approved studio workspaces.
function studioIcon(string $name,string $classes='studio-icon'): string {
    $paths=[
        'book'=>'<path d="M12 5v15M3 4c4-1 7 0 9 2 2-2 5-3 9-2v15c-4-1-7 0-9 2-2-2-5-3-9-2z"/>',
        'library'=>'<path d="M4 5h4v14H4zM10 5h4v14h-4zM17 6l4 12"/>',
        'back'=>'<path d="m15 6-6 6 6 6"/>',
        'settings'=>'<circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2m0-14-2 2M7 17l-2 2"/><circle cx="12" cy="12" r="7"/>',
        'save'=>'<path d="m5 12 4 4L19 6"/>',
        'publish'=>'<path d="M12 16V4m-4 4 4-4 4 4M5 13v6a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-6"/>',
        'preview'=>'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="2.6"/>',
        'chevron'=>'<path d="m6 9 6 6 6-6"/>',
        'plus'=>'<path d="M12 5v14M5 12h14"/>',
        'search'=>'<circle cx="10.5" cy="10.5" r="5.75"/><path d="m15 15 4.25 4.25"/>',
        'copy'=>'<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
    ];
    return '<svg class="'.teacherShellEscape($classes).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$paths[$name].'</svg>';
}

function studioBar(string $view, bool $allowTrailCreation = true): void {
    $kind = $_GET['kind'] ?? '';
    $current = match ($view) {
        'trail' => 'trail',
        'library' => in_array($kind, ['quiz', 'trail'], true) ? $kind : 'all',
        default => 'quiz',
    };
    teacherNavigation($current, $view === 'library', $allowTrailCreation);
}
