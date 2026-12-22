<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Markup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class MarkupTest extends TestCase
{
    #[Test]
    #[DataProvider('provideInlineMarkdownIsMarkupAndBackCases')]
    public function inlineMarkdownIsMarkupAndBack(string $markdown, string $markup): void
    {
        $this->assertSame($markup, Markup::fromMarkdown($markdown));
        $this->assertSame($markdown, Markup::toMarkdown($markup));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInlineMarkdownIsMarkupAndBackCases(): iterable
    {
        yield 'code' => ['Run `make`.', 'Run <code>make</code>.'];

        yield 'code with a backtick' => ['Use `` `$p` `` here', 'Use <code> `$p` </code> here'];

        yield 'code with XML' => ['The `<note>` & `a&b`', 'The <code>&lt;note&gt;</code> &amp; <code>a&amp;b</code>'];

        yield 'a link' => ['See [the *log*](/log "Log") now', 'See <a href="/log &quot;Log&quot;">the <i>log</i></a> now'];

        yield 'a reference' => ['See [the log][log]', 'See <a ref="log">the log</a>'];

        yield 'strong, emphasis, strike' => ['**One**, *two* and ~~three~~', '<b>One</b>, <i>two</i> and <s>three</s>'];

        yield 'what stays as written' => ['A \\| B ![x](a.png) <https://x.y> <kbd>K</kbd>', 'A <m>\\|</m> B <m>![x](a.png)</m> <m>&lt;https://x.y&gt;</m> <m>&lt;kbd&gt;</m>K<m>&lt;/kbd&gt;</m>'];

        yield 'a hard break' => ["One\\\nTwo", 'One<br/>Two'];

        yield 'words with an apostrophe' => ["It's 5 > 3", "It's 5 &gt; 3"];

        yield 'snake_case is not emphasis' => ['a_b_c and 2 * 3 * 4', 'a_b_c and 2 * 3 * 4'];
    }

    #[Test]
    #[DataProvider('provideMarkupNotOfMarkdownIsNoneCases')]
    public function markupNotOfMarkdownIsNone(string $markup): void
    {
        $this->assertNull(Markup::toMarkdown($markup));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideMarkupNotOfMarkdownIsNoneCases(): iterable
    {
        yield 'unknown tag' => ['A <u>b</u>'];

        yield 'not closed' => ['A <b>b'];

        yield 'closed in another order' => ['<b><i>a</b></i>'];

        yield 'closed and never opened' => ['a</b>'];

        yield 'a bare <' => ['a < b'];

        yield 'a bare &' => ['a & b'];

        yield 'a break that is not empty' => ['a<br>b'];

        yield 'an empty element that is no break' => ['a<b/>b'];
    }

    #[Test]
    public function codesAreThoseWithoutText(): void
    {
        $this->assertSame(['code', 'm'], Markup::codes());
    }
}
