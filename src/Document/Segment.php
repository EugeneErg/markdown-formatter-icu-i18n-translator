<?php

declare(strict_types=1);

namespace EugeneErg\MarkdownFormatterIcuI18nTranslator\Document;

/**
 * A text of a document to translate: a heading, a paragraph, an item of a list, a cell of a table, the title
 * of a container or a value of the front matter, with the markup around it.
 *
 * Its lines are joined into one: a translation is written on one line, after $before; a hard line break of
 * the text stays a "\n" in it, and a translation's lines after the first are indented by $indent.
 */
final readonly class Segment
{
    /**
     * @param string $raw the text as the document has it, written back when there is no translation
     * @param string $before the markup before the text: "## ", "- ", "> ", "| "
     * @param string $text the text, its lines joined
     * @param string $after the markup after the text, its line break included
     * @param string $kind what it is, for a translator: "heading", "list item", "front matter hero.tagline"…
     * @param string $indent what the lines of a translation after the first start with
     * @param string|null $quote how a value of the front matter is written: null in the text, else as YAML
     */
    public function __construct(
        public string $raw,
        public string $before,
        public string $text,
        public string $after,
        public string $kind,
        public string $indent = '',
        public string|null $quote = null,
    ) {
    }

    public function isHeading(): bool
    {
        return $this->kind === 'heading';
    }
}
