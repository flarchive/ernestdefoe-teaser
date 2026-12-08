<?php

namespace ErnestDefoe\Teaser\Http;

use ErnestDefoe\Teaser\Excerpt;
use ErnestDefoe\Teaser\Gate;
use Flarum\Frontend\Document;
use Flarum\Http\RequestUtil;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A premium discussion's page, for a restricted reader (Google included:
 * it gets exactly what a guest gets). Runs after every other extension wrote
 * into the page.
 *
 * The API already withheld the text from the preloaded data and the no-JS
 * content. SEO and link-preview extensions (fof/seo, og-image) read the
 * database directly and describe the whole post, a reply or a best answer in
 * the page head. So by allow-list: every description, keywords, Open Graph,
 * Twitter, article and JSON-LD tag goes, except the title, URL, type and site
 * name; the description becomes the same opening lines the page shows.
 */
class ScrubDocument
{
    private const KEEP = ['og:title', 'og:url', 'og:type', 'og:site_name', 'twitter:card', 'twitter:title'];

    public function __construct(private readonly Gate $gate)
    {
    }

    public function __invoke(Document $document, ServerRequestInterface $request): void
    {
        $route = $request->getAttribute('routeParameters');
        $id = is_array($route) && is_string($route['id'] ?? null) ? (int) $route['id'] : 0;

        if ($request->getAttribute('routeName') !== 'discussion' || ! $this->gate->restricted(RequestUtil::getActor($request), $id)) {
            return;
        }

        $document->meta = array_filter($document->meta, fn (int|string $key) => ! $this->describes((string) $key), ARRAY_FILTER_USE_KEY);
        $document->head = $this->withoutDescriptions($document->head);
        $document->preHead = $this->withoutDescriptions($document->preHead);
        $document->foot = $this->withoutDescriptions($document->foot);

        $description = $this->openingLines($document);
        if ($description !== '') {
            $document->meta['description'] = $description;
            $document->head[] = '<meta property="og:description" content="'.e($description).'">';
        }
    }

    /**
     * @param array<mixed> $tags
     * @return array<mixed>
     */
    private function withoutDescriptions(array $tags): array
    {
        // Tag by tag inside each entry: one entry may carry several tags (og:title, then og:description).
        $scrubbed = array_map(function (mixed $tag): mixed {
            if (! is_string($tag) && ! $tag instanceof \Stringable) {
                return $tag;
            }
            $html = (string) preg_replace('#<script\b[^>]*application/ld\+json[^>]*>.*?</script>#is', '', (string) $tag);

            return trim((string) preg_replace_callback(
                '#<meta\b[^>]*>#i',
                fn (array $m) => preg_match('/\b(?:property|name|itemprop)\s*=\s*["\']([^"\']+)["\']/i', $m[0], $n) === 1 && $this->describes($n[1]) ? '' : $m[0],
                $html
            ));
        }, $tags);

        return array_values(array_filter($scrubbed, fn (mixed $tag) => $tag !== ''));
    }

    /** A name the head may describe the discussion's text under. */
    private function describes(string $name): bool
    {
        $name = strtolower(trim($name));

        return ! in_array($name, self::KEEP, true)
            && preg_match('/^(description|keywords|abstract|summary|og:|twitter:|article:|articlebody|text)/', $name) === 1;
    }

    /** The first post's opening lines, as the preloaded (already teased) data carries them. */
    private function openingLines(Document $document): string
    {
        $api = json_decode((string) json_encode($document->payload['apiDocument'] ?? null), true);
        $included = is_array($api) && is_array($api['included'] ?? null) ? $api['included'] : [];

        foreach ($included as $resource) {
            $attributes = is_array($resource) ? ($resource['attributes'] ?? null) : null;
            if (is_array($resource) && ($resource['type'] ?? null) === 'posts' && is_array($attributes)
                && ($attributes['number'] ?? null) === 1 && is_string($attributes['contentHtml'] ?? null)) {
                return Excerpt::text($attributes['contentHtml'], 160);
            }
        }

        return '';
    }
}
