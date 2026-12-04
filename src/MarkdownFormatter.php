<?php

declare(strict_types=1);

namespace EugeneErg\MarkdownFormatterIcuI18nTranslator;

use Closure;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MarkupFormatterInterface;
use EugeneErg\IcuI18nTranslator\MergingFormatterInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Inline;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Markup as InlineMarkup;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Segment;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Splitter;
use EugeneErg\MarkdownFormatterIcuI18nTranslator\Document\Target;

use function array_search;
use function array_slice;
use function array_splice;
use function implode;
use function is_string;
use function json_encode;
use function preg_match;
use function rtrim;
use function str_contains;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Markdown documents, as po4a translates them: a document in the source language is read into its texts —
 * headings, paragraphs, items of lists, quotes, cells of tables, titles of VitePress containers and the values
 * of the front matter named — and a translation is that document with each text translated (updateFile() over
 * the source document). Code, HTML and the rest of the markup stay as they are.
 *
 * - The key of a text is the text: a catalog that knows a message by its text (gettext PO) gives it back.
 * - Inline code, links, emphasis and HTML are XML markup in a message (Document\Markup): providers get only the
 *   words, and code is never theirs to translate.
 * - A translation keeps the code, link targets and tags of its text, or the text stays untranslated: a page
 *   with a text in the source language is better than one with broken code or links.
 * - A translated document is in one language; its texts are read from the source document, not from it.
 */
final readonly class MarkdownFormatter implements MarkupFormatterInterface, MergingFormatterInterface
{
    private Splitter $splitter;

    /**
     * @param list<string> $frontmatter the values of the front matter to translate, as paths: "title",
     *                                  "hero.tagline", "features.*.details" (* for every item of a list)
     * @param list<string> $links the values of the front matter that are links, which $link leads to the pages
     *                            of the language: "hero.actions.*.link"
     * @param bool $anchors whether a translated heading keeps the id VitePress gives the source one
     *                      ("## Установка {#installation}"), so links to it still work
     * @param (Closure(string $url, string $locale): string)|null $link the target of a link in a language,
     *                                                                  "/guide/" → "/ru/guide/": of the links of texts,
     *                                                                  of link definitions and of $links
     * @param string|null $machine the key of the front matter set to true when a text is a provider's translation
     *                             still to be checked by a person (to show a notice on the page)
     */
    public function __construct(
        array $frontmatter = [],
        array $links = [],
        private bool $anchors = false,
        private Closure|null $link = null,
        private string|null $machine = null,
        private Parser $parser = new Parser(),
    ) {
        $this->splitter = new Splitter($frontmatter, $links);
    }

    /**
     * The words of a message of texts only; null for one with arguments, which no text of a document has.
     */
    private static function plain(Types $types): string|null
    {
        $text = '';

        foreach ($types->types as $type) {
            if (!$type instanceof Pattern && !$type instanceof Text) {
                return null;
            }

            $text .= $type->value;
        }

        return $text;
    }

    /**
     * A value of the front matter as YAML writes it: plain when it can be, else in double quotes.
     */
    private static function yaml(string $text): string
    {
        $plain = preg_match('/\\A[^\\s\'"\\[\\]{}>|*&!%@`#,?:\\-][^\\n]*\\z/u', $text) === 1
            && !str_contains($text, ': ')
            && !str_contains($text, ' #')
            && rtrim($text) === $text
            && !str_contains($text, ":\n");

        return $plain && preg_match('/:\\z/', $text) !== 1 ? $text : json_encode($text, JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    }

    public function languages(): FileLanguages
    {
        return FileLanguages::One;
    }

    public function markup(): Markup
    {
        return new Markup(InlineMarkup::codes());
    }

    /**
     * The texts of a document, each its own key, with what it is as a note: "heading", "table cell"….
     */
    public function parse(string $content, string $locale): TranslationFile
    {
        $messages = [];

        foreach ($this->splitter->split($content) as $part) {
            $key = $part instanceof Segment ? InlineMarkup::fromMarkdown($part->text) : null;

            if ($part instanceof Segment && $key !== null && !isset($messages[$key])) {
                $messages[$key] = new Message($this->parser->parse($this->parser->quote($key)), note: $part->kind);
            }
        }

        return TranslationFile::single($locale, new FilePathContainer($messages));
    }

    /**
     * Without its document, the texts one after another as paragraphs: write a translation over the source
     * document with updateFile().
     */
    public function format(TranslationFile $file): string
    {
        $texts = [];

        foreach ($file->first()->children as $message) {
            if ($message instanceof Message) {
                $plain = self::plain($message->types);
                $texts[] = $plain === null ? (string) $message->types : InlineMarkup::toMarkdown($plain) ?? $plain;
            }
        }

        return implode("\n\n", $texts) . "\n";
    }

    /**
     * The document $base — the source one — with each text in the language of $file.
     */
    public function formatOver(TranslationFile $file, string $base): string
    {
        $locale = $file->firstLocale();
        $translations = $file->first()->children;
        $parts = $this->splitter->split($base);
        $taken = [];
        $machine = false;
        $written = [];

        foreach ($parts as $part) {
            if (is_string($part)) {
                $written[] = $part;

                continue;
            }

            if ($part instanceof Target) {
                $written[] = $this->link === null ? $part->raw : $part->before . ($this->link)($part->url, $locale) . $part->after;

                continue;
            }

            $key = InlineMarkup::fromMarkdown($part->text);
            $message = $translations[$key] ?? null;
            $markup = $message instanceof Message ? self::plain($message->types) : null;
            $translation = $markup === null ? null : InlineMarkup::toMarkdown($markup);
            $provided = $message instanceof Message && $message->machine === true;
            // code spans as the markup writes them, to compare with the translation
            $source = InlineMarkup::toMarkdown($key) ?? $part->text;

            if ($translation !== null && ($markup === $key || !Inline::keeps($source, $translation))) {
                $translation = null;
            }

            $text = $translation ?? $part->text;
            $machine = $machine || ($translation !== null && $provided);

            if ($this->link !== null && $part->quote === null) {
                $link = $this->link;
                $text = Inline::links($text, static fn (string $url): string => $link($url, $locale));
            }

            $after = $part->after;

            if ($part->isHeading()) {
                $slug = Inline::unique(Inline::slug($part->text), $taken);
                $taken[] = $slug;

                if ($this->anchors && $translation !== null && !str_contains($after, '{#')) {
                    $after = ' {#' . $slug . '}' . $after;
                }
            }

            $written[] = $translation === null && $text === $part->text
                ? $part->raw
                : $part->before . ($part->quote === null ? Inline::indent($text, $part->indent) : self::yaml($text)) . $after;
        }

        if ($machine && $this->machine !== null) {
            $this->flag($written);
        }

        return implode('', $written);
    }

    /**
     * The key of the front matter that says the document has a provider's translations, the front matter
     * made when there is none.
     *
     * @param list<string> $written
     */
    private function flag(array &$written): void
    {
        $line = $this->machine . ": true\n";

        if (($written[0] ?? null) === "---\n") {
            $closing = array_search("---\n", array_slice($written, 1), true);

            if ($closing !== false) {
                array_splice($written, $closing + 1, 0, [$line]);

                return;
            }
        }

        array_splice($written, 0, 0, ["---\n", $line, "---\n\n"]);
    }
}
