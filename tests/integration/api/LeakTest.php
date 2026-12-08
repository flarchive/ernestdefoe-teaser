<?php

namespace ErnestDefoe\Teaser\Tests\integration\api;

use ErnestDefoe\Teaser\Tests\integration\TeaserTestCase;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Api\Resource\PostResource;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Frontend\Document;
use Flarum\Post\Post;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Other extensions read the database directly. Each test plays one of them
 * (an excerpt attribute, an SEO tag, a mention, a follower's email) and
 * checks a restricted reader still gets nothing past the opening lines.
 */
class LeakTest extends TeaserTestCase
{
    private function leakyExtension(): void
    {
        $this->extend(
            (new Extend\ApiResource(PostResource::class))->fields(fn () => [
                Schema\Str::make('leakyRaw')->get(fn (Post $post) => (string) $post->content),
                Schema\Arr::make('leakyArray')->get(fn (Post $post) => ['text' => (string) $post->content]),
            ]),
            (new Extend\ApiResource(DiscussionResource::class))->fields(fn () => [
                Schema\Str::make('leakyLastReply')->get(fn (Discussion $d) => (string) Post::query()->where('discussion_id', $d->id)->orderByDesc('number')->value('content')),
                Schema\Integer::make('leakyCount')->get(fn () => 7),
            ]),
            (new Extend\Frontend('forum'))->content(function (Document $document) {
                $content = (string) Post::query()->where('id', 1)->value('content').' '.Post::query()->where('id', 2)->value('content');
                $document->meta['description'] = $content;
                $document->meta['keywords'] = self::REPLY;
                $document->head[] = '<meta property="og:description" content="'.e($content).'">';
                $document->head[] = '<meta name="twitter:description" content="'.e($content).'">';
                $document->head[] = '<meta property="og:title" content="Premium discussion title">';
                // One entry carrying two tags: the allowed title, then the post.
                $document->head[] = '<meta property="og:title" content="Again"><meta property="og:description" content="'.e($content).'">';
                $document->head[] = '<script type="application/ld+json">{"articleBody": "'.e($content).'"}</script>';
            })
        );
    }

    #[Test]
    #[DataProvider('restrictedReaders')]
    public function text_other_extensions_add_to_the_api_is_dropped(?int $actor): void
    {
        $this->leakyExtension();

        foreach (['/discussions/1', '/discussions?include=firstPost,lastPost', '/posts/1'] as $path) {
            [$p, $q] = array_pad(explode('?', $path, 2), 2, '');
            parse_str($q, $query);
            $body = (string) $this->api('GET', $p, $actor, null, $query)->getBody();

            $this->assertStringNotContainsString(self::TAIL, $body, $path);
            $this->assertStringNotContainsString(self::REPLY, $body, $path);
        }

        // Numbers carry no text and stay; the open discussion keeps everything.
        $list = $this->json($this->api('GET', '/discussions', $actor));
        $byId = array_column($list['data'], 'attributes', 'id');
        $this->assertSame(7, $byId['1']['leakyCount']);
        $this->assertArrayNotHasKey('leakyLastReply', $byId['1']);
        $this->assertArrayHasKey('leakyLastReply', $byId['2']);
    }

    #[Test]
    public function premium_readers_keep_other_extensions_text(): void
    {
        $this->leakyExtension();

        $doc = $this->json($this->api('GET', '/posts/1', self::PREMIUM));
        $this->assertStringContainsString(self::TAIL, $doc['data']['attributes']['leakyRaw']);
    }

    #[Test]
    #[DataProvider('restrictedReaders')]
    public function the_page_google_gets_holds_only_the_opening_lines(?int $actor): void
    {
        $this->leakyExtension();

        $response = $this->send($this->request('GET', '/d/1', ['authenticatedAs' => $actor]));
        $html = (string) $response->getBody();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Premium discussion title', $html);
        $this->assertStringContainsString(self::OPENING, $html);
        $this->assertStringNotContainsString(self::TAIL, $html);
        $this->assertStringNotContainsString(self::REPLY, $html);
        $this->assertStringNotContainsString('ld+json', $html);
        $this->assertStringNotContainsString('twitter:description', $html);
        $this->assertMatchesRegularExpression('/<meta name="description" content="'.preg_quote(self::OPENING, '/').'/', $html);
        $this->assertStringContainsString('og:title', $html);

        // A deep link to a reply is the same page.
        $this->assertStringNotContainsString(self::REPLY, (string) $this->send($this->request('GET', '/d/1/3', ['authenticatedAs' => $actor]))->getBody());
    }

    #[Test]
    public function a_premium_reader_gets_the_page_untouched(): void
    {
        $this->leakyExtension();

        $html = (string) $this->send($this->request('GET', '/d/1', ['authenticatedAs' => self::PREMIUM]))->getBody();
        $this->assertStringContainsString(self::TAIL, $html);
        $this->assertStringContainsString('ld+json', $html);
    }

    #[Test]
    public function followers_and_mentioned_members_without_premium_are_not_notified(): void
    {
        $this->database()->table('discussion_user')->insert([
            ['discussion_id' => 1, 'user_id' => self::MEMBER, 'last_read_post_number' => 3, 'subscription' => 'follow'],
            ['discussion_id' => 1, 'user_id' => self::MODERATOR, 'last_read_post_number' => 3, 'subscription' => 'follow'],
        ]);

        $response = $this->api('POST', '/posts', self::PREMIUM, [
            'type' => 'posts',
            'attributes' => ['content' => 'New premium reply for @member and @moderator NEWREPLYWORD'],
            'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '1']]],
        ]);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        $types = fn (int $user) => $this->database()->table('notifications')->where('user_id', $user)->orderBy('type')->pluck('type')->all();

        $this->assertSame([], $types(self::MEMBER));
        $this->assertSame(['newPost', 'userMentioned'], $types(self::MODERATOR));
    }

    #[Test]
    public function the_email_job_prints_the_whole_post_only_to_who_may_read_it(): void
    {
        $gate = $this->app()->getContainer()->make(\ErnestDefoe\Teaser\Gate::class);
        $post = Post::query()->findOrFail(2);

        // Rendered with no request: a guest, so nothing.
        $this->assertStringNotContainsString(self::REPLY, $post->formatContent());

        // Inside core's email job (recipients already filtered): the post.
        $gate->mailing = true;
        $this->assertStringContainsString(self::REPLY, $post->formatContent());
    }

    #[Test]
    public function another_extension_force_allowing_replies_cannot_reopen_them(): void
    {
        $this->extend((new Extend\Policy())->modelPolicy(Discussion::class, ForceAllowReplies::class));

        $response = $this->api('POST', '/posts', self::MEMBER, [
            'type' => 'posts',
            'attributes' => ['content' => 'Sneaking a reply in.'],
            'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '1']]],
        ]);
        $this->assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function a_replys_html_never_leaves_even_from_another_renderer(): void
    {
        // An extension that renders replies itself, bypassing the formatter.
        $this->extend((new Extend\ApiResource(PostResource::class))->field('contentHtml', fn (Schema\Str $field) => $field->get(fn (Post $post) => (string) $post->content)));
        $this->database()->table('discussion_user')->insert(['discussion_id' => 1, 'user_id' => self::MEMBER, 'last_read_post_number' => 1]);

        $body = (string) $this->api('GET', '/discussions', self::MEMBER, null, ['include' => 'lastPost'])->getBody();
        $this->assertStringNotContainsString(self::REPLY, $body);
    }
}
