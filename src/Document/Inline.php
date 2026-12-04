<?php

declare(strict_types=1);

namespace EugeneErg\MarkdownFormatterIcuI18nTranslator\Document;

use Closure;
use Normalizer;

use function array_count_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function ksort;
use function ltrim;
use function mb_strtolower;
use function normalizer_normalize;
use function preg_match_all;
use function preg_replace;
use function preg_replace_callback;
use function trim;

/**
 * What a text holds that a translation must keep as it is — code, link targets, HTML — and the slug VitePress
 * makes of a heading.
 */
final class Inline
{
    private const CODE = '/(`+)(?:(?!\\1).)+?\\1/s';

    private const TARGET = '/\\]\\(\\s*(<[^>]*>|[^)\\s]*)(?:\\s+(?:"[^"]*"|\'[^\']*\'))?\\s*\\)/';

    private const AUTOLINK = '/<(?:https?|mailto):[^>\\s]+>/';

    private const TAG = '/<\\/?[a-zA-Z][^>]*>/';

    /**
     * The code, link targets and tags of a text, each as often as it is there.
     *
     * @return array<string, int>
     */
    public static function kept(string $text): array
    {
        $kept = [];

        foreach ([self::CODE, self::TARGET, self::AUTOLINK, self::TAG] as $pattern) {
            preg_match_all($pattern, $text, $matches);
            $kept = [...$kept, ...$matches[0]];
            $text = (string) preg_replace($pattern, ' ', $text);
        }

        return array_count_values($kept);
    }

    /**
     * Whether a translation has the code, link targets and tags of its source: none lost, changed or added.
     */
    public static function keeps(string $source, string $translation): bool
    {
        $wanted = self::kept($source);
        $given = self::kept($translation);
        ksort($wanted);
        ksort($given);

        return $wanted === $given;
    }

    /**
     * The text with the targets of its links ("](…)") given by $link.
     *
     * @param Closure(string): string $link
     */
    public static function links(string $text, Closure $link): string
    {
        $code = [];
        // code is not a link: put it aside first
        $text = (string) preg_replace_callback(self::CODE, static function (array $match) use (&$code): string {
            $code[] = $match[0];

            return "\u{E000}" . (count($code) - 1) . "\u{E001}";
        }, $text);
        $text = (string) preg_replace_callback(
            '/\\]\\(\\s*([^)\\s<>]+)/',
            static fn (array $match): string => '](' . $link($match[1]),
            $text,
        );

        return (string) preg_replace_callback("/\u{E000}(\\d+)\u{E001}/u", static fn (array $match): string => $code[(int) $match[1]] ?? '', $text);
    }

    /**
     * The id VitePress gives a heading: its words as markdown-it-anchor slugs them.
     */
    public static function slug(string $heading): string
    {
        $text = (string) preg_replace(['/`+([^`]*)`+/', '/!?\\[([^\\]]*)\\]\\([^)]*\\)/', self::TAG, '/(\\*\\*|__|\\*|_|~~)(.+?)\\1/'], ['$1', '$1', '', '$2'], $heading);
        $text = (string) normalizer_normalize(trim($text), Normalizer::FORM_KD);
        $text = (string) preg_replace(['/[\\x{0300}-\\x{036F}]/u', '/[\\x00-\\x1f]/', '/[\\s~`!@#$%^&*()\\-_+=[\\]{}|\\\\;:"\'“”‘’<>,.?\\/]+/u', '/-{2,}/', '/\\A-+|-+\\z/', '/\\A(\\d)/'], ['', '', '-', '-', '', '_$1'], $text);

        return mb_strtolower($text);
    }

    /**
     * Slugs made unique as markdown-it-anchor does: the second "setup" is "setup-1".
     *
     * @param list<string> $taken
     */
    public static function unique(string $slug, array $taken): string
    {
        $unique = $slug;

        for ($index = 1; in_array($unique, $taken, true); ++$index) {
            $unique = $slug . '-' . $index;
        }

        return $unique;
    }

    /**
     * A line of a translation after the first, indented as its block wants it.
     */
    public static function indent(string $text, string $indent): string
    {
        $lines = explode("\n", $text);

        foreach ($lines as $index => $line) {
            $lines[$index] = $index === 0 ? $line : $indent . ltrim($line);
        }

        return implode("\n", $lines);
    }
}
