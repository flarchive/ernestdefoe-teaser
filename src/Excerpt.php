<?php

namespace ErnestDefoe\Teaser;

/**
 * The opening lines of a post, as plain text (Karl's excerpt, unchanged in
 * behaviour).
 *
 * Plain text on purpose: truncating HTML opens elements it cannot close (an
 * <a> cut in half), and the teaser is meant to be a taste, not a useful copy
 * of the post. Entities are decoded before cutting so a cut never lands
 * inside one; callers escape the result for wherever it goes.
 */
final class Excerpt
{
    public static function text(string $html, int $limit): string
    {
        // TextFormatter can emit inline <script> blocks (syntax highlighting),
        // and a spoiler's text is exactly what its author wanted kept back:
        // drop them whole before any tag stripping.
        $html = preg_replace('~<(script|style|template)\b[^>]*>.*?</\1>~is', ' ', $html) ?? $html;
        $html = preg_replace('~<(details)\b[^>]*>.*?</\1>~is', ' ', $html) ?? $html;
        $html = preg_replace('~<span\b[^>]*\bclass="[^"]*spoiler[^"]*"[^>]*>.*?</span>~is', ' ', $html) ?? $html;
        $html = preg_replace('~<!--.*?-->~s', ' ', $html) ?? $html;

        // Tags become a space, not nothing: "<p>a</p><p>b</p>" must not read
        // as "ab". Entities are decoded after, so "&amp;" survives the cut.
        $text = html_entity_decode(preg_replace('~<[^>]+>~u', ' ', $html) ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        // A tag that stood between a word and punctuation leaves " ." behind.
        $text = preg_replace('/\s+([.,;:!?])/u', '$1', $text) ?? $text;

        if (mb_strlen($text) > $limit) {
            $cut = mb_substr($text, 0, $limit);
            $space = mb_strrpos($cut, ' ');

            // Only break on a word when that leaves most of the teaser usable.
            if ($space !== false && $space > (int) ($limit * 0.6)) {
                $cut = mb_substr($cut, 0, $space);
            }

            $text = rtrim($cut, " \t\n\r\0\x0B,.;:-–—").'…';
        }

        return $text;
    }

    /** The excerpt as one HTML paragraph. */
    public static function html(string $html, int $limit): string
    {
        return '<p>'.htmlspecialchars(self::text($html, $limit), ENT_QUOTES | ENT_HTML5, 'UTF-8').'</p>';
    }
}
