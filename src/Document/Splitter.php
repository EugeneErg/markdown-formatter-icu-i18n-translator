<?php

declare(strict_types=1);

namespace EugeneErg\MarkdownFormatterIcuI18nTranslator\Document;

use function array_key_last;
use function array_pop;
use function count;
use function implode;
use function in_array;
use function is_string;
use function json_decode;
use function ltrim;
use function preg_match;
use function preg_replace;
use function preg_split;
use function rtrim;
use function str_contains;
use function str_ends_with;
use function str_repeat;
use function str_replace;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

use const PREG_SPLIT_NO_EMPTY;

/**
 * A Markdown document as its texts and the markup around them, as CommonMark and GitHub read its blocks:
 * headings, paragraphs, items of lists, quotes, tables, the containers of VitePress (::: tip) and the values
 * of the front matter named. Code, HTML, rules and link definitions are markup.
 *
 * The parts written one after another give the document back as it was, but for "\r\n", which is "\n".
 */
final readonly class Splitter
{
    private const FENCE = '/\\A( {0,3})(`{3,}|~{3,})/';

    private const HEADING = '/\\A( {0,3}#{1,6}[ \\t]+)(.*?)((?:[ \\t]+\\{#[^}]*\\})?(?:[ \\t]+#+)?[ \\t]*)\\z/';

    private const UNDERLINE = '/\\A {0,3}=+[ \\t]*\\z/';

    private const RULE = '/\\A {0,3}([-*_])(?:[ \\t]*\\1){2,}[ \\t]*\\z/';

    private const HTML = '/\\A {0,3}<(?:[a-zA-Z][\\w-]*|\\/[a-zA-Z]|!--)/';

    private const CONTAINER = '/\\A( {0,3}:{3,}[ \\t]*[\\w-]*[ \\t]*)(.*?)([ \\t]*)\\z/';

    private const ITEM = '/\\A([ \\t]*(?:[-*+]|\\d{1,9}[.)])[ \\t]+(?:\\[[ xX]\\][ \\t]+)?)(.*)\\z/';

    private const QUOTE = '/\\A( {0,3}>[ ]?)(.*)\\z/';

    private const ALERT = '/\\A\\[![A-Z]+\\]\\s*\\z/';

    private const DEFINITION = '/\\A( {0,3}\\[[^\\]]+\\]:[ \\t]*)(\\S+)(.*)\\z/';

    private const SEPARATOR = '/\\A[ \\t]*\\|?[ \\t]*:?-+:?[ \\t]*(?:\\|[ \\t]*:?-+:?[ \\t]*)*\\|?[ \\t]*\\z/';

    private const KEY = '/\\A([ ]*)(- )?([\\w-]+):(?:([ \\t]+)(.*?))?[ \\t]*\\z/';

    /**
     * @param list<string> $frontmatter the values of the front matter to translate, as paths: "title",
     *                                  "hero.tagline", "features.*.details" (* for every item of a list)
     * @param list<string> $links the values of the front matter that are links: "hero.actions.*.link"
     */
    public function __construct(private array $frontmatter = [], private array $links = [])
    {
    }

    /**
     * Whether a text has words to translate, not only code, links and markup.
     */
    public static function hasWords(string $text): bool
    {
        $words = (string) preg_replace(['/`+[^`]*`+/', '/\\]\\([^)]*\\)/', '/<[^>]*>/', '/\\{#[^}]*\\}/'], ' ', $text);

        return preg_match('/\\p{L}/u', $words) === 1;
    }

    /**
     * A segment, or the line as markup when it has no words.
     */
    private static function segment(string $raw, string $before, string $text, string $after, string $kind, string $indent = ''): Segment|string
    {
        return self::hasWords($text) ? new Segment($raw, $before, $text, $after, $kind, $indent) : $raw;
    }

    /**
     * Whether a line starts a block, so it ends the paragraph before it.
     */
    private static function startsBlock(string $line): bool
    {
        return trim($line) === ''
            || preg_match(self::FENCE, $line) === 1
            || preg_match(self::HEADING, $line) === 1
            || preg_match(self::RULE, $line) === 1
            || preg_match(self::UNDERLINE, $line) === 1
            || preg_match(self::HTML, $line) === 1
            || preg_match(self::QUOTE, $line) === 1
            || preg_match(self::ITEM, $line) === 1
            || preg_match('/\\A {0,3}:{3,}/', $line) === 1
            || str_starts_with(ltrim($line), '|');
    }

    /**
     * @param list<string> $lines
     */
    private static function isTable(array $lines, int $at): bool
    {
        return str_starts_with(ltrim($lines[$at]), '|')
            && isset($lines[$at + 1])
            && str_contains($lines[$at + 1], '-')
            && preg_match(self::SEPARATOR, rtrim($lines[$at + 1])) === 1;
    }

    /**
     * The text of a line of a paragraph: a hard break ("  " or "\" at its end) stays as "\".
     */
    private static function text(string $line): string
    {
        if (str_ends_with($line, '  ')) {
            return trim($line) . '\\';
        }

        return trim($line);
    }

    /**
     * @param list<array{int, string}> $path
     */
    private static function name(array $path): string
    {
        $names = [];

        foreach ($path as [, $name]) {
            $names[] = $name;
        }

        return implode('.', $names);
    }

    /**
     * The text of a one-line YAML scalar: plain, '…' or "…"; null for anything else (a block, a list, a map).
     */
    private static function scalar(string $value): string|null
    {
        if ($value === '' || in_array($value[0], ['|', '>', '[', '{', '&', '*', '!'], true)) {
            return null;
        }

        if ($value[0] === "'") {
            return preg_match("/\\A'((?:[^']|'')*)'\\z/", $value, $match) === 1 ? str_replace("''", "'", $match[1]) : null;
        }

        if ($value[0] === '"') {
            $text = json_decode($value);

            return is_string($text) ? $text : null;
        }

        return $value;
    }

    /**
     * @return list<Segment|string|Target> the markup, the texts and the targets of links, in their order
     */
    public function split(string $markdown): array
    {
        $lines = preg_split('/(?<=\\n)/', str_replace("\r\n", "\n", $markdown), -1, PREG_SPLIT_NO_EMPTY);
        $lines = $lines === false ? [] : $lines;
        $parts = [];
        $at = 0;

        if (isset($lines[0]) && rtrim($lines[0]) === '---') {
            $at = $this->frontmatter($lines, $parts);
        }

        $list = false;
        $blank = true;

        while ($at < count($lines)) {
            $line = rtrim($lines[$at], "\n");
            $break = substr($lines[$at], strlen($line));

            if (trim($line) === '') {
                $parts[] = $lines[$at++];
                $blank = true;

                continue;
            }

            if (preg_match(self::FENCE, $line, $fence) === 1) {
                $at = $this->fenced($lines, $at, $fence[2], $parts);
            } elseif (($blank && !$list && preg_match('/\\A(?: {4}|\\t)/', $line) === 1) || preg_match(self::RULE, $line) === 1 || preg_match(self::UNDERLINE, $line) === 1) {
                $parts[] = $lines[$at++];
            } elseif (preg_match(self::DEFINITION, $line, $definition) === 1) {
                $parts[] = new Target($lines[$at++], $definition[1], $definition[2], $definition[3] . $break);
            } elseif (preg_match(self::HTML, $line) === 1) {
                $at = $this->html($lines, $at, $parts);
            } elseif (preg_match(self::HEADING, $line, $heading) === 1) {
                $parts[] = self::segment($line . $break, $heading[1], $heading[2], $heading[3] . $break, 'heading');
                ++$at;
                $list = false;
            } elseif (preg_match(self::CONTAINER, $line, $container) === 1) {
                $parts[] = self::segment($line . $break, $container[1], $container[2], $container[3] . $break, 'title of a box');
                ++$at;
            } elseif (self::isTable($lines, $at)) {
                $at = $this->table($lines, $at, $parts);
                $list = false;
            } elseif (preg_match(self::QUOTE, $line) === 1) {
                $at = $this->quote($lines, $at, $parts);
                $list = false;
            } elseif (preg_match(self::ITEM, $line, $item) === 1) {
                $at = $this->paragraph($lines, $at, $item[1], $item[2], 'list item', $parts);
                $list = true;
            } else {
                $indent = substr($line, 0, strlen($line) - strlen(ltrim($line)));
                $at = $this->paragraph($lines, $at, $indent, ltrim($line), 'paragraph', $parts);
                $list = $list && $indent !== '';
            }

            $blank = false;
        }

        return $parts;
    }

    /**
     * A paragraph, or an item of a list: its first line and those that go on it.
     *
     * @param list<string> $lines
     * @param list<Segment|string|Target> $parts
     */
    private function paragraph(array $lines, int $at, string $before, string $first, string $kind, array &$parts): int
    {
        $raw = $lines[$at];
        $texts = [self::text($first)];

        while (isset($lines[$at + 1]) && !self::startsBlock(rtrim($lines[$at + 1], "\n"))) {
            $raw .= $lines[++$at];
            $texts[] = self::text(rtrim($lines[$at], "\n"));
        }

        $text = '';

        foreach ($texts as $index => $line) {
            $text .= ($index === 0 ? '' : (str_ends_with($text, '\\') ? "\n" : ' ')) . $line;
        }

        $parts[] = self::segment($raw, $before, $text, str_ends_with($raw, "\n") ? "\n" : '', $kind, str_repeat(' ', strlen($before)));

        return $at + 1;
    }

    /**
     * A quote: its paragraphs, a GitHub alert ("> [!NOTE]") is markup.
     *
     * @param list<string> $lines
     * @param list<Segment|string|Target> $parts
     */
    private function quote(array $lines, int $at, array &$parts): int
    {
        while (isset($lines[$at]) && preg_match(self::QUOTE, rtrim($lines[$at], "\n"), $quote) === 1) {
            if (trim($quote[2]) === '' || preg_match(self::ALERT, $quote[2]) === 1) {
                $parts[] = $lines[$at++];

                continue;
            }

            $raw = $lines[$at];
            $text = self::text($quote[2]);

            while (isset($lines[$at + 1])
                && preg_match(self::QUOTE, rtrim($lines[$at + 1], "\n"), $next) === 1
                && trim($next[2]) !== ''
                && preg_match(self::ALERT, $next[2]) !== 1) {
                $raw .= $lines[++$at];
                $text .= (str_ends_with($text, '\\') ? "\n" : ' ') . self::text($next[2]);
            }

            $parts[] = self::segment($raw, $quote[1], $text, str_ends_with($raw, "\n") ? "\n" : '', 'quote', $quote[1]);
            ++$at;
        }

        return $at;
    }

    /**
     * A table: its cells, the separator line is markup.
     *
     * @param list<string> $lines
     * @param list<Segment|string|Target> $parts
     */
    private function table(array $lines, int $at, array &$parts): int
    {
        $row = 0;

        while (isset($lines[$at]) && str_starts_with(ltrim($lines[$at]), '|')) {
            if ($row++ === 1) {
                $parts[] = $lines[$at++];

                continue;
            }

            $line = rtrim($lines[$at], "\n");
            $cell = '';
            $code = false;

            for ($index = 0, $length = strlen($line); $index < $length; ++$index) {
                $char = $line[$index];

                if ($char === '`') {
                    $code = !$code;
                } elseif ($char === '\\' && $index + 1 < $length) {
                    $cell .= $char . $line[++$index];

                    continue;
                } elseif ($char === '|' && !$code) {
                    $this->cell($cell, $parts);
                    $parts[] = '|';
                    $cell = '';

                    continue;
                }

                $cell .= $char;
            }

            $this->cell($cell, $parts);
            $parts[] = substr($lines[$at++], strlen($line));
        }

        return $at;
    }

    /**
     * @param list<Segment|string|Target> $parts
     */
    private function cell(string $cell, array &$parts): void
    {
        if ($cell === '') {
            return;
        }

        $text = trim($cell);
        $before = substr($cell, 0, strlen($cell) - strlen(ltrim($cell)));
        $parts[] = self::segment($cell, $before, $text, substr($cell, strlen($before) + strlen($text)), 'table cell');
    }

    /**
     * Fenced code, to its closing fence.
     *
     * @param list<string> $lines
     * @param list<Segment|string|Target> $parts
     */
    private function fenced(array $lines, int $at, string $fence, array &$parts): int
    {
        $raw = $lines[$at++];

        while (isset($lines[$at])) {
            $raw .= $lines[$at];

            if (preg_match('/\\A {0,3}' . $fence[0] . '{' . strlen($fence) . ',}[ \\t]*\\z/', rtrim($lines[$at++], "\n")) === 1) {
                break;
            }
        }

        $parts[] = $raw;

        return $at;
    }

    /**
     * An HTML block, to a blank line.
     *
     * @param list<string> $lines
     * @param list<Segment|string|Target> $parts
     */
    private function html(array $lines, int $at, array &$parts): int
    {
        do {
            $parts[] = $lines[$at++];
        } while (isset($lines[$at]) && trim($lines[$at]) !== '');

        return $at;
    }

    /**
     * The front matter, to its closing "---": the values named are texts.
     *
     * @param list<string> $lines
     * @param list<Segment|string|Target> $parts
     */
    private function frontmatter(array $lines, array &$parts): int
    {
        $closing = null;

        for ($at = 1; $at < count($lines); ++$at) {
            if (rtrim($lines[$at]) === '---') {
                $closing = $at;

                break;
            }
        }

        if ($closing === null) {
            return 0;
        }

        $parts[] = $lines[0];

        /** @var list<array{int, string}> $path */
        $path = [];

        for ($at = 1; $at < $closing; ++$at) {
            $line = rtrim($lines[$at], "\n");

            if (preg_match(self::KEY, $line, $key) !== 1) {
                $parts[] = $lines[$at];

                continue;
            }

            $indent = strlen($key[1]);

            if ($key[2] !== '') {
                while ($path !== [] && $path[array_key_last($path)][0] >= $indent) {
                    array_pop($path);
                }

                $path[] = [$indent, '*'];
                $indent += 2;
            }

            while ($path !== [] && $path[array_key_last($path)][0] >= $indent) {
                array_pop($path);
            }

            $path[] = [$indent, $key[3]];
            $value = $key[5] ?? '';
            $text = self::scalar($value);

            $before = substr($line, 0, strlen($line) - strlen($value) - (strlen($line) - strlen(rtrim($line))));
            $after = substr($line, strlen($before) + strlen($value)) . substr($lines[$at], strlen($line));

            if ($text !== null && self::hasWords($text) && in_array(self::name($path), $this->frontmatter, true)) {
                $parts[] = new Segment($lines[$at], $before, $text, $after, 'front matter ' . self::name($path), '', 'yaml');
            } elseif ($text !== null && $text === $value && in_array(self::name($path), $this->links, true)) {
                $parts[] = new Target($lines[$at], $before, $value, $after);
            } else {
                $parts[] = $lines[$at];
            }
        }

        $parts[] = $lines[$closing];

        return $closing + 1;
    }
}
