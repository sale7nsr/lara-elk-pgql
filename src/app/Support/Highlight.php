<?php

namespace App\Support;

use Illuminate\Support\Facades\Request;

class Highlight
{
    /**
     * HTML-escape $text, then wrap each occurrence of any whitespace-separated
     * term from $query in <mark>…</mark>. Returns safe HTML.
     *
     * Falls back to request('q') when $query is null, so call sites can stay terse.
     */
    public static function apply(?string $text, ?string $query = null): string
    {
        $escaped = e((string) $text);
        $query   = $query ?? Request::query('q');

        if (! is_string($query) || trim($query) === '') {
            return $escaped;
        }

        $terms = array_unique(array_filter(
            array_map(fn ($t) => trim($t), preg_split('/\s+/u', $query) ?: []),
            fn ($t) => mb_strlen($t) >= 2,
        ));

        if ($terms === []) {
            return $escaped;
        }

        $pattern = '/('.implode('|', array_map(fn ($t) => preg_quote($t, '/'), $terms)).')/iu';

        return (string) preg_replace($pattern, '<mark>$1</mark>', $escaped);
    }
}
