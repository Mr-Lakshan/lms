<?php

namespace App\Support;

/** Plain text → safe HTML: escaped, links clickable, line breaks kept. */
class RichText
{
    public static function render(?string $text): string
    {
        $escaped = e((string) $text);
        $linked = preg_replace(
            '~(https?://[^\s<>"\']+)~i',
            '<a href="$1" target="_blank" rel="noopener noreferrer nofollow" class="text-primary-700 underline break-all">$1</a>',
            $escaped
        );

        return nl2br($linked);
    }
}
