<?php

namespace ErnestDefoe\Teaser\Tests\integration\api;

use ErnestDefoe\Teaser\Tests\integration\TeaserTestCase;
use Flarum\Formatter\Formatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The opening lines are the post's rendered text, so formatting markers never
 * show: Markdown, BBCode, quotes, code fences and mentions become what a
 * reader sees.
 */
class FormattingTest extends TeaserTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-markdown', 'flarum-bbcode');
    }

    /** @return array<string, array{string, list<string>, list<string>}> source, text that must show, markers that must not */
    public static function sources(): array
    {
        return [
            'markdown bold' => ['**The window opens** in 19 days, _really_ ~~maybe~~.', ['The window opens in 19 days', 'really', 'maybe'], ['**', '_really_', '~~']],
            'markdown link' => ['Read [the full list](https://example.com/list) first.', ['Read the full list first'], ['[the full list]', '](https', 'example.com']],
            'quote' => ["> Quoted opening words\n\nAnd the reply under it.", ['Quoted opening words', 'And the reply under it'], ['>']],
            'image' => ['Before ![a chart](https://example.com/c.png) after.', ['Before', 'after'], ['![', 'c.png']],
            'bbcode' => ['[b]Bold words[/b] and [url=https://example.com]a link[/url] and [i]slant[/i].', ['Bold words and a link and slant'], ['[b]', '[/b]', '[url', '[i]']],
            'code block' => ["Look at this:\n\n```php\necho 'hi';\n```\n\nDone.", ['Look at this', "echo 'hi';", 'Done'], ['```', 'php echo']],
            'heading and list' => ["# Big news\n\n- first point\n- second point", ['Big news', 'first point', 'second point'], ['# Big', '- first']],
        ];
    }

    #[Test]
    #[DataProvider('sources')]
    public function the_opening_lines_show_display_text_not_markup(string $source, array $shows, array $hidden): void
    {
        $this->setFirstPost($source);

        $text = $this->openingLines();

        foreach ($shows as $words) {
            $this->assertStringContainsString($words, $text, $source);
        }
        foreach ($hidden as $marker) {
            $this->assertStringNotContainsString($marker, $text, $source);
        }
    }

    #[Test]
    public function a_mention_reads_as_the_name(): void
    {
        $this->setFirstPost('Thanks @"premium"#'.self::PREMIUM.' for the tip.');

        $text = $this->openingLines();

        $this->assertStringContainsString('Thanks @premium for the tip', $text);
        $this->assertStringNotContainsString('#'.self::PREMIUM, $text);
        $this->assertStringNotContainsString('"premium"', $text);
    }

    #[Test]
    public function headings_paragraphs_line_breaks_and_links_keep_their_formatting(): void
    {
        // Akshay (Rich Text editor): the opening lines read as one run-on line.
        $this->setFirstPost("## The plan\n\nFirst line\nsecond line with [a link](https://example.com/list).\n\nA new paragraph.");

        $html = $this->json($this->api('GET', '/posts/1', null))['data']['attributes']['contentHtml'];

        $this->assertMatchesRegularExpression('~<h2>The plan</h2>~', $html);
        $this->assertMatchesRegularExpression('~First line<br\s*/?>\s*second line~', $html);
        $this->assertStringContainsString('<a href="https://example.com/list"', $html);
        $this->assertSame(2, substr_count($html, '<p>'));
        $this->assertStringNotContainsString('##', $html);
    }

    #[Test]
    public function images_are_left_out_of_formatted_lines(): void
    {
        $this->setFirstPost("Before ![a chart](https://example.com/c.png) after.\n\n![only a picture](https://example.com/d.png)\n\nThe end.");

        $html = $this->json($this->api('GET', '/posts/1', null))['data']['attributes']['contentHtml'];

        $this->assertStringNotContainsString('c.png', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('Before', $html);
        // The paragraph that held only a picture leaves no empty gap.
        $this->assertSame(2, substr_count($html, '<p>'));
        $this->assertStringContainsString('The end', $html);
    }

    #[Test]
    public function a_long_formatted_post_is_cut_with_nothing_after_the_cut(): void
    {
        $this->setFirstPost("## Heading\n\n".str_repeat('opening words here ', 40)."\n\nSECRET-TAIL paragraph.");

        $html = $this->json($this->api('GET', '/posts/1', null))['data']['attributes']['contentHtml'];
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        $this->assertStringContainsString('<h2>Heading</h2>', $html);
        $this->assertStringEndsWith('…', trim($text));
        $this->assertStringNotContainsString('SECRET-TAIL', $html);
        $this->assertLessThanOrEqual(361, mb_strlen(preg_replace('/\s+/u', ' ', trim($text))));
    }

    private function setFirstPost(string $source): void
    {
        $this->app();
        $xml = $this->app()->getContainer()->make(Formatter::class)->parse($source);
        $this->database()->table('posts')->where('id', 1)->update(['content' => $xml]);
    }

    /** What a guest's opening lines read as, entities decoded. */
    private function openingLines(): string
    {
        $doc = $this->json($this->api('GET', '/posts/1', null));

        return html_entity_decode(strip_tags($doc['data']['attributes']['contentHtml']), ENT_QUOTES | ENT_HTML5);
    }
}
