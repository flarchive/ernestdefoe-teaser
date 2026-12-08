<?php

namespace ErnestDefoe\Teaser\Http;

use ErnestDefoe\Teaser\Gate;
use Flarum\Http\RequestUtil;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Laminas\Diactoros\StreamFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The last word on every API response a restricted reader gets, by
 * allow-list. Flarum's internal API client runs this stack too, so the
 * page's preloaded data, its no-JS HTML and realtime pushes pass here.
 *
 * The post scope and the formatter already withhold the text core knows
 * about. Other extensions add attributes of their own (an excerpt, a last
 * reply, a summary) that read the database directly. For a premium
 * discussion this reader may not open, and for its posts, only these leave:
 *  - attributes whose value is true/false, a number or null (no text fits);
 *  - the text attributes listed below, and timestamps;
 * everything else is dropped. Relationships and ids stay, so the forum still
 * links things up.
 *
 * Also marks a word search (`filter[q]`, which every search driver answers)
 * so premium first posts are left out of it (Gate::$searching).
 */
class RedactApi implements MiddlewareInterface
{
    private const DISCUSSION_TEXT = ['title', 'slug', 'createdAt', 'lastPostedAt', 'hiddenAt', 'lastReadAt', 'subscription'];

    private const POST_TEXT = ['contentType', 'createdAt', 'editedAt', 'hiddenAt'];

    private const TIMESTAMP = '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d+)?([+-]\d\d:\d\d|Z)$/';

    public function __construct(
        private readonly Gate $gate,
        private readonly ConnectionInterface $db,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Each request starts fresh: a long-running server keeps the gate between requests.
        $this->gate->flush();

        $filter = $request->getQueryParams()['filter'] ?? null;
        $searching = is_array($filter) && is_string($filter['q'] ?? null) && trim($filter['q']) !== '';

        // A nested internal API call keeps an outer search's flag on.
        $outer = $this->gate->searching;
        $this->gate->searching = $outer || $searching;

        try {
            $response = $handler->handle($request);
        } finally {
            $this->gate->searching = $outer;
        }

        $actor = RequestUtil::getActor($request);

        if (! $this->gate->active() || $this->gate->canSee($actor) || ! str_contains($response->getHeaderLine('Content-Type'), 'json')) {
            return $response;
        }

        $body = (string) $response->getBody();
        $doc = preg_match('/"type"\s*:\s*"(discussions|posts)"/', $body) === 1 ? json_decode($body, true) : null;

        if (! is_array($doc)) {
            return $response->withBody((new StreamFactory())->createStream($body));
        }

        $redacted = $this->redact($doc, $actor);

        return $response
            ->withBody((new StreamFactory())->createStream($redacted === $doc ? $body : (string) json_encode($redacted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
            ->withoutHeader('Content-Length');
    }

    /**
     * @param array<mixed> $doc
     * @return array<mixed>
     */
    public function redact(array $doc, User $actor): array
    {
        $data = $doc['data'] ?? null;
        $single = is_array($data) && isset($data['type']);

        $groups = [
            'data' => $single ? [$data] : (is_array($data) ? $data : []),
            'included' => is_array($doc['included'] ?? null) ? $doc['included'] : [],
        ];

        $posts = $this->postsOf($groups);

        foreach ($groups as $key => $resources) {
            $groups[$key] = array_map(fn (mixed $resource) => $this->redactResource($resource, $posts, $actor), $resources);
        }

        if ($single) {
            $doc['data'] = $groups['data'][0];
        } elseif (is_array($data)) {
            $doc['data'] = $groups['data'];
        }
        if (isset($doc['included'])) {
            $doc['included'] = $groups['included'];
        }

        return $doc;
    }

    /**
     * Each post's discussion and author, from the database in one query (a
     * post's discussion linkage is only there when included), and every
     * discussion's tags in one more.
     *
     * @param array<string, array<mixed>> $groups
     * @return array<int, array{0: int, 1: int|null, 2: int}> post id => [discussion id, author id, number]
     */
    private function postsOf(array $groups): array
    {
        $postIds = $discussionIds = [];
        foreach ($groups as $resources) {
            foreach ($resources as $resource) {
                $id = is_array($resource) ? ($resource['id'] ?? null) : null;
                if (! is_numeric($id)) {
                    continue;
                }
                if ($resource['type'] === 'posts') {
                    $postIds[] = (int) $id;
                } elseif ($resource['type'] === 'discussions') {
                    $discussionIds[] = (int) $id;
                }
            }
        }

        $posts = [];
        if ($postIds !== []) {
            foreach ($this->db->table('posts')->whereIn('id', array_values(array_unique($postIds)))->get(['id', 'discussion_id', 'user_id', 'number']) as $row) {
                $id = $row->id ?? null;
                $discussion = $row->discussion_id ?? null;
                $author = $row->user_id ?? null;
                if (is_numeric($id) && is_numeric($discussion)) {
                    $posts[(int) $id] = [(int) $discussion, is_numeric($author) ? (int) $author : null, is_numeric($row->number ?? null) ? (int) $row->number : 0];
                    $discussionIds[] = (int) $discussion;
                }
            }
        }

        $this->gate->prime(array_values(array_unique($discussionIds)));

        return $posts;
    }

    /**
     * @param array<int, array{0: int, 1: int|null, 2: int}> $posts
     */
    private function redactResource(mixed $resource, array $posts, User $actor): mixed
    {
        if (! is_array($resource) || ! is_numeric($resource['id'] ?? null) || ! is_array($resource['attributes'] ?? null)) {
            return $resource;
        }

        $id = (int) $resource['id'];
        $type = $resource['type'] ?? null;

        if ($type === 'discussions' && $this->gate->restricted($actor, $id)) {
            $resource['attributes'] = $this->keep($resource['attributes'], self::DISCUSSION_TEXT);
        } elseif ($type === 'posts' && isset($posts[$id]) && $this->gate->withholds($actor, $posts[$id][0], $posts[$id][1])) {
            // Only the first post's (already teased) HTML: a reply's never leaves, whatever rendered it.
            $resource['attributes'] = $this->keep($resource['attributes'], $posts[$id][2] === 1 ? [...self::POST_TEXT, 'contentHtml'] : self::POST_TEXT);
        }

        return $resource;
    }

    /**
     * @param array<mixed> $attributes
     * @param list<string> $text
     * @return array<mixed>
     */
    private function keep(array $attributes, array $text): array
    {
        return array_filter(
            $attributes,
            fn (mixed $value, int|string $key) => $value === null || is_bool($value) || is_int($value) || is_float($value)
                || (is_string($value) && (in_array($key, $text, true) || preg_match(self::TIMESTAMP, $value) === 1)),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
