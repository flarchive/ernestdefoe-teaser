<?php

namespace ErnestDefoe\Teaser\Tests\integration;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * A forum with one premium tag and one open tag.
 *
 * Users: 1 admin, 2 member (not premium), 3 premium (in the Premium group),
 * 4 moderator, 5 another member. Discussion 1 is premium, discussion 2 open.
 * The words after the opening lines and in every reply are unique markers a
 * leak test can grep for.
 */
abstract class TeaserTestCase extends TestCase
{
    use RetrievesAuthorizedUsers;

    public const MEMBER = 2;
    public const PREMIUM = 3;
    public const MODERATOR = 4;
    public const OTHER = 5;
    public const PREMIUM_GROUP = 10;
    public const PREMIUM_TAG = 2;

    public const OPENING = 'Welcome to the premium opening line';
    public const TAIL = 'HIDDENTAILWORD';
    public const REPLY = 'HIDDENREPLYWORD';

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'flarum-subscriptions', 'flarum-mentions', 'ernestdefoe-teaser');

        $now = Carbon::now();
        // Old enough that flood control lets everyone post in the tests.
        $then = Carbon::now()->subHour();
        $long = self::OPENING.'. '.str_repeat('Some ordinary words to fill the first post. ', 20).self::TAIL.' at the end.';

        $this->prepareDatabase([
            'users' => [
                $this->normalUser(),
                ['id' => self::PREMIUM, 'username' => 'premium', 'email' => 'premium@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => $now],
                ['id' => self::MODERATOR, 'username' => 'moderator', 'email' => 'mod@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => $now],
                ['id' => self::OTHER, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1, 'password' => 'x', 'joined_at' => $now],
            ],
            'groups' => [
                ['id' => self::PREMIUM_GROUP, 'name_singular' => 'Premium', 'name_plural' => 'Premium', 'is_hidden' => 0],
            ],
            'group_user' => [
                ['user_id' => self::PREMIUM, 'group_id' => self::PREMIUM_GROUP],
                ['user_id' => self::MODERATOR, 'group_id' => Group::MODERATOR_ID],
            ],
            'group_permission' => [
                ['group_id' => Group::MODERATOR_ID, 'permission' => 'teaser.bypass'],
            ],
            'tags' => [
                ['id' => 1, 'name' => 'General', 'slug' => 'general', 'position' => 0],
                ['id' => self::PREMIUM_TAG, 'name' => 'Premium', 'slug' => 'premium', 'position' => 1],
            ],
            'discussions' => [
                ['id' => 1, 'title' => 'Premium discussion title', 'slug' => 'premium-discussion', 'created_at' => $now, 'last_posted_at' => $now, 'user_id' => self::PREMIUM, 'first_post_id' => 1, 'last_post_id' => 3, 'comment_count' => 3, 'last_post_number' => 3, 'last_posted_user_id' => self::PREMIUM],
                ['id' => 2, 'title' => 'Open discussion', 'slug' => 'open-discussion', 'created_at' => $now, 'last_posted_at' => $now, 'user_id' => self::MEMBER, 'first_post_id' => 4, 'last_post_id' => 4, 'comment_count' => 1, 'last_post_number' => 1],
            ],
            'discussion_tag' => [
                ['discussion_id' => 1, 'tag_id' => self::PREMIUM_TAG],
                ['discussion_id' => 2, 'tag_id' => 1],
            ],
            'posts' => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'created_at' => $then, 'user_id' => self::PREMIUM, 'type' => 'comment', 'content' => '<t>'.$long.'</t>'],
                ['id' => 2, 'discussion_id' => 1, 'number' => 2, 'created_at' => $then, 'user_id' => self::PREMIUM, 'type' => 'comment', 'content' => '<t>A reply with '.self::REPLY.' in it.</t>'],
                ['id' => 3, 'discussion_id' => 1, 'number' => 3, 'created_at' => $then, 'user_id' => self::PREMIUM, 'type' => 'comment', 'content' => '<t>Another '.self::REPLY.' here.</t>'],
                ['id' => 4, 'discussion_id' => 2, 'number' => 1, 'created_at' => $then, 'user_id' => self::MEMBER, 'type' => 'comment', 'content' => '<t>An open post anyone can read.</t>'],
            ],
        ]);

        $this->setting('ernestdefoe-teaser.premium_tags', json_encode([(string) self::PREMIUM_TAG]));
        $this->setting('ernestdefoe-teaser.premium_group', (string) self::PREMIUM_GROUP);
    }

    /** @param array<string, mixed>|null $body */
    protected function api(string $method, string $path, ?int $actor, ?array $body = null, array $query = []): ResponseInterface
    {
        $options = ['authenticatedAs' => $actor];
        if ($body !== null) {
            $options['json'] = ['data' => $body];
        }

        $request = $this->request($method, '/api'.$path, $options);
        if ($query) {
            $request = $request->withQueryParams($query);
        }

        return $this->send($request);
    }

    /** @return array<mixed> */
    protected function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true) ?? [];
    }

    /** Guest, member without premium, and a member whose premium was taken away. */
    public static function restrictedReaders(): array
    {
        return ['guest' => [null], 'member without premium' => [self::MEMBER]];
    }

    /** Premium, moderator (bypass permission), admin. */
    public static function fullReaders(): array
    {
        return ['premium member' => [self::PREMIUM], 'moderator' => [self::MODERATOR], 'admin' => [1]];
    }
}
