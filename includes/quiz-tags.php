<?php

function quizTagKey(string $tag): string {
    return function_exists('mb_strtolower') ? mb_strtolower($tag, 'UTF-8')
        : strtr(strtolower($tag), ['Å'=>'å','Ä'=>'ä','Ö'=>'ö','É'=>'é','Ü'=>'ü','Ø'=>'ø','Æ'=>'æ']);
}

/** Return distinct labels keyed by their case-insensitive filter value. */
function quizTagLabels(string $text): array {
    $labels = [];
    foreach (preg_split('/[,;\r\n]+/', $text) as $part) {
        $part = trim($part);
        // Split explicit hashtag lists while preserving spaces in ordinary labels.
        $tags = str_starts_with($part, '#')
            ? preg_split('/(?<=\S)\h*(?=#[\p{L}\p{N}])/u', $part) ?: [$part]
            : [$part];
        foreach ($tags as $tag) {
            if ($tag === '') continue;
            $labels[quizTagKey($tag)] ??= $tag;
        }
    }
    return $labels;
}
