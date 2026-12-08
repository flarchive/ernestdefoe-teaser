<?php

namespace ErnestDefoe\Teaser\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\FlarumDevKit\AssertsQueryCount;
use ErnestDefoe\Teaser\Tests\integration\TeaserTestCase;
use PHPUnit\Framework\Attributes\Test;

/** The gate costs the same for 1 premium discussion or 20 (no N+1), for every kind of reader. */
class QueryCountTest extends TeaserTestCase
{
    use AssertsQueryCount;

    private function seedPremium(int $count, int $existing): void
    {
        for ($i = $existing + 1; $i <= $count; $i++) {
            $d = 100 + $i;
            $p = 1000 + $i;
            $this->database()->table('discussions')->insert(['id' => $d, 'title' => "Premium $i", 'slug' => "premium-$i", 'created_at' => Carbon::now(), 'last_posted_at' => Carbon::now(), 'user_id' => self::PREMIUM, 'comment_count' => 1, 'last_post_number' => 1]);
            $this->database()->table('posts')->insert(['id' => $p, 'discussion_id' => $d, 'number' => 1, 'created_at' => Carbon::now(), 'user_id' => self::PREMIUM, 'type' => 'comment', 'content' => "<t>Opening $i HIDDEN words</t>"]);
            // Linked after the post exists: MySQL and PostgreSQL check the foreign keys.
            $this->database()->table('discussions')->where('id', $d)->update(['first_post_id' => $p, 'last_post_id' => $p]);
            $this->database()->table('discussion_tag')->insert(['discussion_id' => $d, 'tag_id' => self::PREMIUM_TAG]);
        }
    }

    #[Test]
    public function the_discussion_list_does_not_query_per_discussion(): void
    {
        $this->assertQueryCountStable(
            seed: fn (int $count, int $existing) => $this->seedPremium($count, $existing),
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/discussions', ['authenticatedAs' => $actor])->withQueryParams(['include' => 'firstPost,lastPost,tags', 'page' => ['limit' => 50]]),
            actors: [null, self::MEMBER, self::PREMIUM, 1],
        );
    }

    #[Test]
    public function a_list_of_posts_does_not_query_per_post(): void
    {
        $this->assertQueryCountStable(
            seed: fn (int $count, int $existing) => $this->seedPremium($count, $existing),
            makeRequest: fn (?int $actor) => $this->request('GET', '/api/posts', ['authenticatedAs' => $actor])->withQueryParams(['filter' => ['author' => 'premium'], 'page' => ['limit' => 50]]),
            actors: [null, self::MEMBER, self::PREMIUM, 1],
        );
    }
}
