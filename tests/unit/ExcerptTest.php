<?php

namespace ErnestDefoe\Teaser\Tests\Unit;

use ErnestDefoe\Teaser\Excerpt;
use PHPUnit\Framework\TestCase;

/**
 * The excerpt is the one piece of the extension that is pure logic: it takes
 * rendered post HTML and returns what a non-member may read. These cases pin
 * the parts that broke or would break silently.
 */
class ExcerptTest extends TestCase
{
    public function testShortPostIsReturnedWhole(): void
    {
        $this->assertSame(
            '<p>Hello there.</p>',
            Excerpt::html('<p>Hello there.</p>', 280)
        );
    }

    public function testLongPostIsCutAtAWordBoundary(): void
    {
        $text = str_repeat('word ', 100);
        $out = Excerpt::html('<p>'.$text.'</p>', 40);

        $this->assertStringEndsWith('…</p>', $out);
        $this->assertLessThanOrEqual(40 + 1, mb_strlen(strip_tags($out)));
        // No half word at the cut.
        $this->assertDoesNotMatchRegularExpression('/\bwor…$/', strip_tags($out));
    }

    public function testScriptBlocksAreRemovedNotExposed(): void
    {
        $html = '<p>Before</p><script>if (window.hljsLoader) { doSomething(); }</script><p>After</p>';
        $out = strip_tags(Excerpt::html($html, 280));

        $this->assertStringContainsString('Before', $out);
        $this->assertStringContainsString('After', $out);
        $this->assertStringNotContainsString('hljsLoader', $out);
        $this->assertStringNotContainsString('doSomething', $out);
    }

    public function testBlockTagsKeepWordBreaksAndEntitiesDecode(): void
    {
        // The excerpt re-encodes for HTML, so decode before comparing.
        $out = html_entity_decode(strip_tags(Excerpt::html('<p>one</p><p>two &amp; three</p>', 280)));

        $this->assertSame('one two & three', $out);
    }

    public function testPunctuationDoesNotGetAFloatingSpace(): void
    {
        $out = strip_tags(Excerpt::html('<p>Too large <strong>413</strong>.</p>', 280));

        $this->assertStringNotContainsString(' .', $out);
        $this->assertStringContainsString('413.', $out);
    }

    public function testOutputIsEscaped(): void
    {
        $out = Excerpt::html('<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>', 280);

        $this->assertStringContainsString('&lt;script&gt;', $out);
        $this->assertStringNotContainsString('<script>', $out);
    }

    public function testMarkupIsNotCarriedIntoTheTeaser(): void
    {
        $out = Excerpt::html('<p><a href="https://example.com">link</a> and <img src="x.png"></p>', 280);

        $this->assertStringNotContainsString('<a ', $out);
        $this->assertStringNotContainsString('<img', $out);
        $this->assertStringContainsString('link', $out);
    }

    public function testXmlKeepsAllowedTagsAndDropsTheRest(): void
    {
        $xml = '<r><H2><s>## </s>Title</H2>'."\n\n".'<p>Hi <URL url="https://e.com"><s>[</s>link<e>](https://e.com)</e></URL>.<br/>'."\n".'Next <ISPOILER><s>||</s>hidden<e>||</e></ISPOILER> <IMG src="x.png"></IMG>end</p></r>';
        $out = (string) Excerpt::xml($xml, 360);

        $this->assertStringContainsString('<H2>', $out);
        $this->assertStringContainsString('<URL url="https://e.com">', $out);
        $this->assertStringContainsString('<br/>', $out);
        $this->assertStringNotContainsString('hidden', $out);
        $this->assertStringNotContainsString('x.png', $out);
    }

    public function testXmlCutRemovesEverythingAfterIt(): void
    {
        $xml = '<r><p>'.str_repeat('alpha beta ', 50).'</p><p>TAIL</p></r>';
        $out = (string) Excerpt::xml($xml, 120);

        $this->assertStringNotContainsString('TAIL', $out);
        $this->assertStringContainsString('…</p>', $out);
        $this->assertLessThanOrEqual(121, mb_strlen(strip_tags($out)));
    }

    public function testXmlThatCannotBeReadFallsBack(): void
    {
        $this->assertNull(Excerpt::xml('<r><p>broken', 120));
    }
}
