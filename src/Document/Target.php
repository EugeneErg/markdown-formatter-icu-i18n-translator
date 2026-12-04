<?php

declare(strict_types=1);

namespace EugeneErg\MarkdownFormatterIcuI18nTranslator\Document;

/**
 * The target of a link outside a text: a link definition ("[guide]: /guide/") or a value of the front matter
 * that is a link (a button of VitePress's home page). It is not translated; a translation may lead it to the
 * pages of its language.
 */
final readonly class Target
{
    /**
     * @param string $raw the line as the document has it
     * @param string $before what comes before the target
     * @param string $url the target
     * @param string $after what comes after it, the line break included
     */
    public function __construct(
        public string $raw,
        public string $before,
        public string $url,
        public string $after,
    ) {
    }
}
