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

    /**
     * Tags kept in the opening lines: formatting a reader sees (headings,
     * paragraphs, line breaks, lists, quotes, links, bold, code, mentions,
     * emoji). Anything else is dropped whole, so an image, a spoiler, an embed
     * or another extension's "reply to see" tag never reaches the reader.
     * Lowercase s/e/i are TextFormatter's markup markers: kept, never shown,
     * never counted.
     */
    private const KEEP = [
        'p', 'br', 's', 'e', 'i', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HR',
        'B', 'STRONG', 'I', 'EM', 'U', 'S', 'DEL', 'INS', 'SUB', 'SUP', 'C', 'CODE',
        'URL', 'EMAIL', 'LIST', 'LI', 'QUOTE', 'TABLE', 'THEAD', 'TBODY', 'TR', 'TH', 'TD',
        'COLOR', 'SIZE', 'CENTER', 'LEFT', 'RIGHT', 'JUSTIFY', 'FONT',
        'USERMENTION', 'POSTMENTION', 'GROUPMENTION', 'TAGMENTION', 'EMOJI', 'E',
    ];

    /** A line break or a new block costs this many characters of the budget. */
    private const BREAK_COST = 60;

    /**
     * The opening of a post as TextFormatter XML, so the forum renders it the
     * way it renders the post: headings, paragraphs, line breaks and links stay
     * (Akshay, Rich Text editor). The text is cut after $limit characters, on
     * a word, with "…"; every element after the cut is removed, and elements
     * the cut lands in are closed by the XML itself. Null when the XML can't
     * be read, so the caller falls back to plain text.
     */
    public static function xml(string $xml, int $limit): ?string
    {
        $doc = new \DOMDocument();
        if ($xml === '' || ! @$doc->loadXML($xml, LIBXML_NONET) || $doc->documentElement === null) {
            return null;
        }

        $budget = $limit;
        self::trim($doc->documentElement, $budget, $limit);

        $out = $doc->saveXML($doc->documentElement);

        return $out === false ? null : $out;
    }

    private static function trim(\DOMNode $parent, int &$budget, int $limit): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($budget <= 0) {
                $parent->removeChild($node);
                continue;
            }

            if ($node instanceof \DOMText) {
                // Markers ("## ", "**") and the whitespace between blocks cost nothing.
                if (in_array($parent->nodeName, ['s', 'e', 'i'], true) || trim($node->data) === '') {
                    continue;
                }
                $length = mb_strlen($node->data);
                if ($length > $budget) {
                    $node->data = self::cut($node->data, $budget, $limit);
                    $budget = 0;
                } else {
                    $budget -= $length;
                }
                continue;
            }

            if (! $node instanceof \DOMElement || ! in_array($node->nodeName, self::KEEP, true)) {
                $parent->removeChild($node);
                continue;
            }

            if (in_array($node->nodeName, ['br', 'p', 'LI', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'TR', 'HR'], true)) {
                // The first block is free; a later one that no longer fits ends the excerpt.
                if ($budget < $limit) {
                    if ($budget <= self::BREAK_COST) {
                        $parent->removeChild($node);
                        $budget = 0;
                        continue;
                    }
                    $budget -= self::BREAK_COST;
                }
            }
            self::trim($node, $budget, $limit);

            // A paragraph that held only an image or a spoiler would leave a blank gap.
            if (in_array($node->nodeName, ['p', 'LI', 'LIST', 'QUOTE', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6'], true) && trim($node->textContent) === '') {
                $parent->removeChild($node);
            }
        }
    }

    /** $text cut to $room characters, on a word when that keeps most of it, with "…". */
    private static function cut(string $text, int $room, int $limit): string
    {
        $cut = mb_substr($text, 0, max(0, $room));
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > (int) (min($room, $limit) * 0.6)) {
            $cut = mb_substr($cut, 0, $space);
        }

        return rtrim($cut, " \t\n\r\0\x0B,.;:-–—").'…';
    }

    /** The excerpt as one HTML paragraph. */
    public static function html(string $html, int $limit): string
    {
        return '<p>'.htmlspecialchars(self::text($html, $limit), ENT_QUOTES | ENT_HTML5, 'UTF-8').'</p>';
    }
}
