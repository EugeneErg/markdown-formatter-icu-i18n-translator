<?php

declare(strict_types=1);

namespace EugeneErg\MarkdownFormatterIcuI18nTranslator\Document;

use function array_pop;
use function html_entity_decode;
use function max;
use function preg_match;
use function preg_match_all;
use function str_repeat;
use function str_replace;
use function strlen;
use function substr;

use const ENT_QUOTES;
use const ENT_XML1;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

/**
 * The inline Markdown of a text as XML markup, which the translator keeps intact (MarkupFormatterInterface): a
 * provider gets only the words, with every tag a placeholder it must give back.
 *
 * - `code` (`<code>`) and what must stay as written — an escape (`\|`), an image, an autolink, an HTML tag —
 *   (`<m>`) are codes: their content is not text;
 * - a link is `<a href="…">` (`<a ref="…">` for a reference), strong `<b>`, emphasis `<i>`, strike-through
 *   `<s>`: their words are translated;
 * - a hard break is `<br/>`.
 *
 * "Run `make` and see [the log](/log)." is "Run <code>make</code> and see <a href="/log">the log</a>.".
 */
final class Markup
{
    private const INLINE = '/(?<code>(`+)(?:(?!\\2).)+?\\2)'
        . '|(?<escape>\\\\[!-\\/:-@\\[-`{-~])'
        . '|(?<break>\\\\\\n)'
        . '|(?<image>!\\[[^\\]]*\\]\\([^)]*\\))'
        . '|(?<link>\\[(?<label>(?:[^\\[\\]`]|`[^`]*`|\\[[^\\]]*\\])*)\\](?:\\((?<target>[^()\\s]*(?:\\([^()\\s]*\\)[^()\\s]*)?(?:\\s+"[^"]*")?)\\)|\\[(?<reference>[^\\]]*)\\]))'
        . '|(?<auto><(?:https?|mailto):[^>\\s]+>)'
        . '|(?<tag><\\/?[a-zA-Z][^>]*>)'
        . '|(?<strong>\\*\\*(?<strongText>(?=\\S)(?:(?!\\*\\*).)+?(?<=\\S))\\*\\*)'
        . '|(?<emphasis>(?<![\\w*])\\*(?<emphasisText>[^\\s*](?:[^*]*[^\\s*])?)\\*(?![\\w*]))'
        . '|(?<strike>~~(?<strikeText>(?=\\S)(?:(?!~~).)+?(?<=\\S))~~)/s';

    private const TOKEN = '/<(\\/?)(code|m|a|b|i|s|br)((?:\\s+[a-z]+="[^"]*")*)\\s*(\\/?)>|&(?:amp|lt|gt|quot|apos|#\\d+|#x[0-9a-fA-F]+);|[^<&]+|[<&]/';

    /**
     * The elements whose content is not text.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        return ['code', 'm'];
    }

    /**
     * A text of Markdown as markup.
     */
    public static function fromMarkdown(string $markdown): string
    {
        $markup = '';
        $position = 0;
        preg_match_all(self::INLINE, $markdown, $matches, PREG_SET_ORDER|PREG_OFFSET_CAPTURE);

        foreach ($matches as $match) {
            // the matches of preg_match_all() never overlap
            [$whole, $at] = $match[0];
            $markup .= self::escape(substr($markdown, $position, $at - $position)) . self::element($match);
            $position = $at + strlen($whole);
        }

        return $markup . self::escape(substr($markdown, $position));
    }

    /**
     * Markup as a text of Markdown; null for markup that is not of fromMarkdown(): an unknown or unclosed tag.
     */
    public static function toMarkdown(string $markup): string|null
    {
        preg_match_all(self::TOKEN, $markup, $tokens, PREG_SET_ORDER);

        /** @var list<array{string, string, string}> $open the name, the attributes and the Markdown before it */
        $open = [];
        $markdown = '';

        foreach ($tokens as $token) {
            $whole = $token[0];

            if (!isset($token[2]) || $token[2] === '') {
                if ($whole === '<' || $whole === '&') {
                    return null;
                }

                $markdown .= self::decode($whole);

                continue;
            }

            [$closing, $name, $attributes, $void] = [($token[1] ?? '') === '/', $token[2], $token[3] ?? '', ($token[4] ?? '') === '/'];

            if ($name === 'br' && $void && !$closing) {
                $markdown .= "\\\n";
            } elseif ($closing) {
                $last = array_pop($open);

                if ($last === null || $last[0] !== $name) {
                    return null;
                }

                $markdown = $last[2] . self::wrap($name, $last[1], $markdown);
            } elseif (!$void && $name !== 'br') {
                $open[] = [$name, $attributes, $markdown];
                $markdown = '';
            } else {
                return null;
            }
        }

        return $open === [] ? $markdown : null;
    }

    /**
     * Words as XML text: only what XML needs, so a translator reads "it's", not "it&apos;s".
     */
    private static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }

    private static function attribute(string $value): string
    {
        return str_replace('"', '&quot;', self::escape($value));
    }

    private static function decode(string $text): string
    {
        return html_entity_decode($text, ENT_XML1|ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param array<int|string, array{string, int}> $match
     */
    private static function element(array $match): string
    {
        $found = static fn (string $name): bool => isset($match[$name]) && $match[$name][1] !== -1;

        return match (true) {
            $found('code') => '<code>' . self::escape(substr($match['code'][0], strlen($match[2][0]), -strlen($match[2][0]))) . '</code>',
            $found('break') => '<br/>',
            $found('link') && $found('target') => '<a href="' . self::attribute($match['target'][0]) . '">' . self::fromMarkdown($match['label'][0]) . '</a>',
            $found('link') => '<a ref="' . self::attribute($match['reference'][0]) . '">' . self::fromMarkdown($match['label'][0]) . '</a>',
            $found('strong') => '<b>' . self::fromMarkdown($match['strongText'][0]) . '</b>',
            $found('emphasis') => '<i>' . self::fromMarkdown($match['emphasisText'][0]) . '</i>',
            $found('strike') => '<s>' . self::fromMarkdown($match['strikeText'][0]) . '</s>',
            default => '<m>' . self::escape($match[0][0]) . '</m>',
        };
    }

    /**
     * The Markdown of an element with its content.
     */
    private static function wrap(string $name, string $attributes, string $content): string
    {
        $attribute = static fn (string $key): string|null => preg_match('/\\s' . $key . '="([^"]*)"/', $attributes, $value) === 1 ? self::decode($value[1]) : null;

        return match ($name) {
            'code' => self::code($content),
            'm' => $content,
            'a' => $attribute('href') !== null ? '[' . $content . '](' . $attribute('href') . ')' : '[' . $content . '][' . ($attribute('ref') ?? '') . ']',
            'b' => '**' . $content . '**',
            'i' => '*' . $content . '*',
            default => '~~' . $content . '~~',
        };
    }

    /**
     * A code span of $content: fenced by one backtick more than the longest run in it.
     */
    private static function code(string $content): string
    {
        $longest = 0;
        preg_match_all('/`+/', $content, $runs);

        foreach ($runs[0] as $run) {
            $longest = max($longest, strlen($run));
        }

        $fence = str_repeat('`', $longest + 1);

        return $fence . $content . $fence;
    }
}
