<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Segment;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Splitter;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Target;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\MarkdownFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_map;
use function array_values;
use function implode;
use function is_string;

/**
 * @internal
 */
final class SplitterTest extends TestCase
{
    /**
     * @param list<string> $texts
     */
    #[Test]
    #[DataProvider('provideADocumentIsItsPartsAndItsTextsCases')]
    public function aDocumentIsItsPartsAndItsTexts(string $markdown, array $texts): void
    {
        $parts = (new Splitter(['title', 'hero.text', 'features.*.title']))->split($markdown);
        $raw = implode('', array_map(static fn (Segment|string|Target $part): string => is_string($part) ? $part : $part->raw, $parts));

        $this->assertSame(str_replace("\r\n", "\n", $markdown), $raw, 'the parts give the document back');
        $this->assertSame($texts, array_values(array_map(static fn (Segment $segment): string => $segment->text, array_filter($parts, static fn (Segment|string|Target $part): bool => $part instanceof Segment))));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideADocumentIsItsPartsAndItsTextsCases(): iterable
    {
        yield 'a front matter not closed is a rule and text' => ["---\ntitle: Hi\n", ['title: Hi']];

        yield 'comments and lists of a front matter' => [
            "---\n# a comment\nfeatures:\n  - title: One\n  - title: Two\n    more:\n      - title: Deep\n---\nText\n",
            ['One', 'Two', 'Text'],
        ];

        yield 'blocks and lists of YAML are not translated' => ["---\ntitle: |\n  Block\nlist: [a]\n---\n", []];

        yield 'quoted values' => ["---\ntitle: 'It''s'\nhero:\n  text: \"Say \\\"hi\\\"\"\n---\n", ["It's", 'Say "hi"']];

        yield 'CRLF' => ["# Title\r\n\r\nText\r\n", ['Title', 'Text']];

        yield 'indented code after a paragraph, not after a list' => ["Text\n\n    code\n\n- item\n\n    more of the item\n", ['Text', 'item', 'more of the item']];

        yield 'HTML to a blank line' => ["<details>\n<summary>Hi</summary>\n</details>\n\nText\n", ['Text']];

        yield 'a setext heading' => ["Title\n=====\n\nSub\n---\n", ['Title', 'Sub']];

        yield 'a heading with its id' => ["## Install {#setup}\n", ['Install']];

        yield 'a cell of code only' => ["| `a` | Text |\n|---|---|\n| `b` | |\n", ['Text']];

        yield 'a line ending the document without a break' => ['Text', ['Text']];
    }

    #[Test]
    #[DataProvider('provideAValueOfTheFrontMatterIsWrittenAsYamlCases')]
    public function aValueOfTheFrontMatterIsWrittenAsYaml(string $translation, string $written): void
    {
        $parser = new Parser();
        $file = TranslationFile::single('ru', new FilePathContainer(['Hello' => new Message($parser->parse($parser->quote($translation)))]));

        $this->assertSame("---\ntitle: {$written}\n---\n", (new MarkdownFormatter(['title']))->formatOver($file, "---\ntitle: Hello\n---\n"));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideAValueOfTheFrontMatterIsWrittenAsYamlCases(): iterable
    {
        yield 'plain' => ['Привет', 'Привет'];

        yield 'with ": "' => ['Это: просто', '"Это: просто"'];

        yield 'with " #"' => ['Шаг #1', '"Шаг #1"'];

        yield 'ending with ":"' => ['Итак:', '"Итак:"'];

        yield 'starting with a sign of YAML' => ['- пункт', '"- пункт"'];

        yield 'with a quote' => ['"Да"', '"\\"Да\\""'];
    }

    #[Test]
    public function aTranslationWithArgumentsIsNotWritten(): void
    {
        $parser = new Parser();
        $file = TranslationFile::single('ru', new FilePathContainer(['Hello' => new Message($parser->parse('Привет, {name}'))]));

        $this->assertSame("Hello\n", (new MarkdownFormatter())->formatOver($file, "Hello\n"), 'no text of a document has arguments');
        $this->assertSame("Привет, {name}\n", (new MarkdownFormatter())->format($file));
    }

    #[Test]
    public function aGroupIsNoTranslation(): void
    {
        $file = TranslationFile::single('ru', new FilePathContainer(['Hello' => new FilePathContainer()]));

        $this->assertSame("Hello\n", (new MarkdownFormatter())->formatOver($file, "Hello\n"));
        $this->assertSame("\n", (new MarkdownFormatter())->format($file));
    }

    #[Test]
    public function linksOutsideTextsWithoutALink(): void
    {
        $this->assertSame("[a]: /a\n", (new MarkdownFormatter())->formatOver(TranslationFile::single('ru', new FilePathContainer()), "[a]: /a\n"));
    }
}
