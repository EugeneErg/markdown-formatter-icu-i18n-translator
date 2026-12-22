<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\ImportMode;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Markup;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\MarkdownFormatter;
use EugeneErg\PoFormatterIcuI18nTranslator\PoFormatter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_keys;
use function array_map;
use function array_values;
use function file_get_contents;
use function in_array;
use function str_replace;
use function str_starts_with;

/**
 * @internal
 */
final class MarkdownFormatterTest extends TestCase
{
    private const FRONTMATTER = ['hero.name', 'hero.tagline', 'hero.actions.*.text', 'features.*.title', 'features.*.details'];

    private const RUSSIAN = [
        'Shop' => 'Магазин',
        "Sell what you make: it's easy" => 'Продавайте то, что делаете: это просто',
        'Get started' => 'Начать',
        'Fast' => 'Быстро',
        'Pages load at once' => 'Страницы открываются сразу',
        'Getting started' => 'Начало работы',
        "Install the package with `composer require shop/shop` and read the [guide](/guide/setup) first.\\\nA second line, after a hard break." => "Установите пакет командой `composer require shop/shop` и сначала прочтите [руководство](/guide/setup).\\\nВторая строка, после переноса.",
        'Setup' => 'Настройка',
        'Copy `.env.example` to `.env`.' => 'Скопируйте `.env.example` в `.env`.',
        'Set the key: it goes into `SHOP_KEY`.' => 'Задайте ключ: он попадает в `SHOP_KEY`.',
        'Nested step' => 'Вложенный шаг',
        'Done' => 'Готово',
        // a code span the source has not: the quote stays in English
        'Keep the key out of the repository.' => 'Не храните ключ в `репозитории`.',
        'Good to know' => 'Полезно знать',
        'Run it twice.' => 'Запустите дважды.',
        'Option' => 'Параметр',
        'What it does' => 'Что делает',
        'Writes nothing \\| prints the plan' => 'Ничего не пишет \\| показывает план',
    ];

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/' . $name);
    }

    private static function formatter(): MarkdownFormatter
    {
        return new MarkdownFormatter(
            self::FRONTMATTER,
            ['hero.actions.*.link'],
            anchors: true,
            link: static fn (string $url, string $locale): string => str_starts_with($url, '/') ? '/' . $locale . $url : $url,
            machine: 'machineTranslated',
        );
    }

    /**
     * @param array<string, string> $texts
     * @param list<string> $machine the keys of texts a provider translated
     */
    private static function file(array $texts, array $machine = []): TranslationFile
    {
        $parser = new Parser();
        $messages = [];

        // keys and translations as Markdown, kept as the markup of a message
        foreach ($texts as $key => $text) {
            $messages[Markup::fromMarkdown($key)] = new Message($parser->parse($parser->quote(Markup::fromMarkdown($text))), machine: in_array($key, $machine, true));
        }

        return TranslationFile::single('ru', new FilePathContainer($messages));
    }

    #[Test]
    public function aDocumentIsReadIntoItsTexts(): void
    {
        $file = self::formatter()->parse(self::fixture('page.md'), 'en');

        $this->assertSame(FileLanguages::One, self::formatter()->languages());
        $this->assertSame('en', $file->firstLocale());
        $this->assertSame(
            ['front matter hero.name', 'front matter hero.tagline', 'front matter hero.actions.*.text', 'front matter features.*.title', 'front matter features.*.details', 'heading', 'paragraph', 'heading', 'list item', 'list item', 'list item', 'list item', 'quote', 'title of a box', 'paragraph', 'table cell', 'table cell', 'table cell'],
            array_map(static fn (FilePathContainer|Message $message): string|null => $message instanceof Message ? $message->note : null, array_values($file->first()->children)),
            'code, HTML, the alert, the rule, a link definition and a cell of code only are not texts; "Setup" twice is one',
        );
        $this->assertSame(array_map(Markup::fromMarkdown(...), array_keys(self::RUSSIAN)), array_map('strval', array_keys($file->first()->children)), 'inline Markdown as markup');
        $tagline = $file->first()->children["Sell what you make: it's easy"] ?? null;
        $this->assertInstanceOf(Message::class, $tagline);
        $this->assertSame("Sell what you make: it's easy", (string) $tagline->types, 'an apostrophe is a letter, not ICU quoting');
    }

    #[Test]
    public function aTranslationIsTheSourceDocumentWithItsTexts(): void
    {
        $this->assertSame(
            self::fixture('page.ru.md'),
            self::formatter()->formatOver(self::file(self::RUSSIAN, ['Fast']), self::fixture('page.md')),
            'ids for the translated headings ("setup-1" the second), links to the pages of the language, the front matter in YAML, the flag of a provider\'s text',
        );
    }

    #[Test]
    public function withoutTranslationsTheDocumentIsAsItWas(): void
    {
        $this->assertSame(
            str_replace("\r\n", "\n", self::fixture('page.md')),
            (new MarkdownFormatter(self::FRONTMATTER))->formatOver(self::file([]), self::fixture('page.md')),
        );
    }

    #[Test]
    public function aTranslationThatLosesCodeOrALinkIsNotWritten(): void
    {
        $formatter = new MarkdownFormatter();
        $source = "Run `make` and see [the log](/log).\n";

        $this->assertSame($source, $formatter->formatOver(self::file(['Run `make` and see [the log](/log).' => 'Запустите make и посмотрите [журнал](/log).']), $source), 'code lost');
        $this->assertSame($source, $formatter->formatOver(self::file(['Run `make` and see [the log](/log).' => 'Запустите `make` и посмотрите [журнал](/журнал).']), $source), 'a link changed');
        $this->assertSame("Запустите `make` и посмотрите [журнал](/log).\n", $formatter->formatOver(self::file(['Run `make` and see [the log](/log).' => 'Запустите `make` и посмотрите [журнал](/log).']), $source));
    }

    #[Test]
    public function aFrontMatterIsMadeForTheFlag(): void
    {
        $this->assertSame(
            "---\nmachine: true\n---\n\n# Привет\n",
            (new MarkdownFormatter(machine: 'machine'))->formatOver(self::file(['Hello' => 'Привет'], ['Hello']), "# Hello\n"),
        );
        $this->assertSame("# Привет\n", (new MarkdownFormatter(machine: 'machine'))->formatOver(self::file(['Hello' => 'Привет']), "# Hello\n"), 'a person\'s translation needs no notice');
    }

    #[Test]
    public function withoutItsDocumentTheTextsAreParagraphs(): void
    {
        $this->assertSame("Начало\n\nКонец\n", (new MarkdownFormatter())->format(self::file(['Start' => 'Начало', 'End' => 'Конец'])));
    }

    #[Test]
    public function signsOfIcuAreText(): void
    {
        // braces, apostrophes, "#" and "%" are words of a document: through PO and back as they are
        $page = "Use `{locale}`: it's {domain}-{locale}.po, 50% # off\n\nKeep {n, plural, one {#} other {#}} as is.\n";
        $memory = new InMemoryTranslator(['markdown' => new MarkdownFormatter(), 'po' => new PoFormatter(printf: 'php-format')]);
        $memory->translator->addFile('markdown', 'page', $page, 'en');
        $po = $memory->translator->getFile('po', 'page', 'ru');

        $this->assertStringContainsString("#, fuzzy\nmsgid \"Use <code>{locale}</code>: it's {domain}-{locale}.po, 50% # off\"\n", $po, 'no php-format: a text has no arguments');
        $memory->translator->importTranslations('po', 'page', str_replace(['msgstr "Use', 'msgstr "Keep', "#, fuzzy\n"], ['msgstr "Возьмите', 'msgstr "Оставьте', ''], $po), 'ru', mode: ImportMode::Changes);

        $this->assertSame(
            "Возьмите `{locale}`: it's {domain}-{locale}.po, 50% # off\n\nОставьте {n, plural, one {#} other {#}} as is.\n",
            $memory->translator->updateFile('markdown', 'page', $page, 'ru'),
        );
    }

    #[Test]
    public function aDocumentIsTranslatedThroughAPoCatalog(): void
    {
        $memory = new InMemoryTranslator(['markdown' => self::formatter(), 'po' => new PoFormatter()], self::RUSSIAN);
        $memory->translator->addFile('markdown', 'page', self::fixture('page.md'), 'en');
        $po = $memory->translator->getFile('po', 'page', 'ru');

        // the catalog a person edits: the texts as msgids, what each is as a note, a provider's texts fuzzy
        $this->assertStringContainsString("#. heading\n#, fuzzy\nmsgid \"Getting started\"\nmsgstr \"Начало работы\"\n", $po);
        $edited = str_replace("#, fuzzy\nmsgid \"Getting started\"\nmsgstr \"Начало работы\"", "msgid \"Getting started\"\nmsgstr \"Как начать\"", $po);
        $memory->translator->importTranslations('po', 'page', $edited, 'ru', mode: ImportMode::Changes);

        $page = $memory->translator->updateFile('markdown', 'page', self::fixture('page.md'), 'ru');

        $this->assertStringContainsString("# Как начать {#getting-started}\n", $page, 'what the person wrote');
        $this->assertStringContainsString('msgid "Install the package with <code>composer require shop/shop</code> and read the <a href=\\"/guide/setup\\">guide</a> first.<br/>A second line', $po, 'inline Markdown as markup in the catalog');
        $this->assertStringContainsString("machineTranslated: true\n", $page);
    }
}
