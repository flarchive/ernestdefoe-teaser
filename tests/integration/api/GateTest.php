<?php

namespace ErnestDefoe\Teaser\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Teaser\Tests\integration\TeaserTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** What leaves the server for each kind of reader. */
class GateTest extends TeaserTestCase
{
    #[Test]
    #[DataProvider('restrictedReaders')]
    public function a_restricted_reader_gets_the_opening_lines_and_nothing_else(?int $actor): void
    {
        $response = $this->api('GET', '/discussions/1', $actor, null, []);
        $body = (string) $response->getBody();
        $doc = json_decode($body, true);

        $this->assertSame(200, $response->getStatusCode(), $body);
        $this->assertSame('Premium discussion title', $doc['data']['attributes']['title']);
        $this->assertTrue($doc['data']['attributes']['premiumTeaser']);
        $this->assertFalse($doc['data']['attributes']['canReply'] ?? false);
        $this->assertStringContainsString(self::OPENING, $body);
        $this->assertStringNotContainsString(self::TAIL, $body);
        $this->assertStringNotContainsString(self::REPLY, $body);

        // Only the first post is listed: the replies aren't there to fetch.
        $posts = array_values(array_filter($doc['included'], fn ($r) => $r['type'] === 'posts'));
        $this->assertSame(['1'], array_values(array_unique(array_column($posts, 'id'))));
    }

    #[Test]
    #[DataProvider('fullReaders')]
    public function premium_members_moderators_and_admins_read_everything(int $actor): void
    {
        $response = $this->api('GET', '/discussions/1', $actor, null, []);
        $body = (string) $response->getBody();
        $doc = json_decode($body, true);

        $this->assertFalse($doc['data']['attributes']['premiumTeaser']);
        $this->assertTrue($doc['data']['attributes']['canReply']);
        $this->assertStringContainsString(self::TAIL, $body);
        $this->assertStringContainsString(self::REPLY, $body);
    }

    #[Test]
    #[DataProvider('restrictedReaders')]
    public function replies_are_missing_from_every_post_endpoint(?int $actor): void
    {
        $list = $this->api('GET', '/posts', $actor, null, ['filter' => ['discussion' => '1']]);
        $this->assertSame(['1'], array_column($this->json($list)['data'], 'id'));
        $this->assertStringNotContainsString(self::TAIL, (string) $list->getBody());

        $this->assertSame(404, $this->api('GET', '/posts/2', $actor)->getStatusCode());

        // A premium member's profile lists their posts: the premium replies aren't among them.
        $profile = $this->api('GET', '/posts', $actor, null, ['filter' => ['author' => 'premium']]);
        $this->assertSame(['1'], array_column($this->json($profile)['data'], 'id'));
        $this->assertStringNotContainsString(self::REPLY, (string) $profile->getBody());
    }

    #[Test]
    #[DataProvider('restrictedReaders')]
    public function lists_show_the_discussion_but_no_hidden_text(?int $actor): void
    {
        $response = $this->api('GET', '/discussions', $actor, null, ['include' => 'firstPost,lastPost,tags']);
        $body = (string) $response->getBody();

        $this->assertContains('1', array_column($this->json($response)['data'], 'id'));
        $this->assertStringContainsString('Premium discussion title', $body);
        $this->assertStringNotContainsString(self::TAIL, $body);
        $this->assertStringNotContainsString(self::REPLY, $body);
    }

    #[Test]
    #[DataProvider('restrictedReaders')]
    public function a_word_search_cannot_see_into_the_hidden_text(?int $actor): void
    {
        // MySQL's full-text index can't see a test's uncommitted rows: the LIKE search runs the same visibility scope.
        $this->setting('search_cjk_mode', '1');

        foreach ([self::TAIL, self::REPLY, 'premium opening'] as $word) {
            $response = $this->api('GET', '/discussions', $actor, null, ['filter' => ['q' => $word], 'include' => 'mostRelevantPost']);
            $this->assertNotContains('1', array_column($this->json($response)['data'], 'id'), "found by \"$word\"");
        }

        // The title is public, so it is still found by its title.
        $response = $this->api('GET', '/discussions', $actor, null, ['filter' => ['q' => 'Premium discussion']]);
        $this->assertContains('1', array_column($this->json($response)['data'], 'id'));
        $this->assertStringNotContainsString(self::TAIL, (string) $response->getBody());
    }

    #[Test]
    public function a_premium_member_finds_it_by_any_word(): void
    {
        $this->setting('search_cjk_mode', '1');
        $response = $this->api('GET', '/discussions', self::PREMIUM, null, ['filter' => ['q' => self::REPLY]]);
        $this->assertContains('1', array_column($this->json($response)['data'], 'id'));
    }

    #[Test]
    public function a_member_without_premium_cannot_reply_but_a_premium_member_can(): void
    {
        $reply = fn (int $actor) => $this->api('POST', '/posts', $actor, [
            'type' => 'posts',
            'attributes' => ['content' => 'Trying to reply here.'],
            'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '1']]],
        ]);

        $this->assertSame(403, $reply(self::MEMBER)->getStatusCode());
        $this->assertSame(201, $reply(self::PREMIUM)->getStatusCode());
        $this->assertSame(201, $reply(self::MODERATOR)->getStatusCode());

        // The open discussion is untouched.
        $open = $this->api('POST', '/posts', self::MEMBER, [
            'type' => 'posts',
            'attributes' => ['content' => 'Replying in the open.'],
            'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '2']]],
        ]);
        $this->assertSame(201, $open->getStatusCode());
    }

    #[Test]
    public function people_still_see_what_they_wrote(): void
    {
        // A member who was premium and wrote a reply, then left the group.
        $this->database()->table('posts')->insert(['id' => 9, 'discussion_id' => 1, 'number' => 4, 'created_at' => Carbon::now(), 'user_id' => self::MEMBER, 'type' => 'comment', 'content' => '<t>My own OWNREPLYWORD reply.</t>']);

        $mine = $this->api('GET', '/posts', self::MEMBER, null, ['filter' => ['discussion' => '1']]);
        $this->assertSame(['1', '9'], array_column($this->json($mine)['data'], 'id'));
        $this->assertStringContainsString('OWNREPLYWORD', (string) $mine->getBody());
        $this->assertStringNotContainsString(self::REPLY, (string) $mine->getBody());

        $this->assertSame(404, $this->api('GET', '/posts/9', self::OTHER)->getStatusCode());
        $this->assertSame(404, $this->api('GET', '/posts/9', null)->getStatusCode());
    }

    #[Test]
    public function the_open_discussion_is_untouched(): void
    {
        $doc = $this->json($this->api('GET', '/discussions/2', null, null, []));
        $this->assertFalse($doc['data']['attributes']['premiumTeaser']);
        $this->assertStringContainsString('An open post anyone can read.', json_encode($doc));
    }

    #[Test]
    public function nothing_is_gated_without_premium_tags(): void
    {
        $this->setting('ernestdefoe-teaser.premium_tags', '[]');

        $body = (string) $this->api('GET', '/discussions/1', null, null, [])->getBody();
        $this->assertStringContainsString(self::TAIL, $body);
        $this->assertStringContainsString(self::REPLY, $body);
    }

    #[Test]
    public function the_box_copy_is_on_the_forum_payload(): void
    {
        $this->setting('ernestdefoe-teaser.bullets', "Every reply\n\n Weekly picks ");
        $box = $this->json($this->api('GET', '', null))['data']['attributes']['premiumTeaser'];

        $this->assertSame(['Every reply', 'Weekly picks'], $box['bullets']);
        $this->assertSame('Log in', $box['guest']['text']);
        $this->assertArrayHasKey('member', $box);
    }

    /** @return array<string, array{string, int}> */
    public static function lineCounts(): array
    {
        return ['two lines' => ['2', 240], 'five lines' => ['5', 600], 'too many' => ['9', 600], 'unset' => ['', 360]];
    }

    #[Test]
    #[DataProvider('lineCounts')]
    public function the_opening_lines_follow_the_number_of_lines(string $lines, int $cap): void
    {
        $this->setting('ernestdefoe-teaser.lines', $lines);
        $doc = $this->json($this->api('GET', '/posts/1', null));
        $text = html_entity_decode(strip_tags($doc['data']['attributes']['contentHtml']));

        $this->assertStringStartsWith(self::OPENING, $text);
        $this->assertLessThanOrEqual($cap + 1, mb_strlen($text));
        $this->assertGreaterThan($cap - 60, mb_strlen($text));
        $this->assertStringEndsWith('…', $text);
        $this->assertStringNotContainsString(self::TAIL, $text);
    }

    #[Test]
    public function each_audience_can_have_a_second_button(): void
    {
        $this->setting('ernestdefoe-teaser.lines', '4');
        $this->setting('ernestdefoe-teaser.member_button2_text', ' Browse all benefits ');
        $this->setting('ernestdefoe-teaser.member_button2_url', '/p/1-benefits');
        $box = $this->json($this->api('GET', '', null))['data']['attributes']['premiumTeaser'];

        $this->assertSame(4, $box['lines']);
        $this->assertSame('Browse all benefits', $box['member']['text2']);
        $this->assertSame('/p/1-benefits', $box['member']['url2']);
        $this->assertSame('', $box['guest']['text2']);
    }
}
