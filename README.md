# markdown-formatter-icu-i18n-translator

Markdown documents for [eugene-erg/icu-i18n-translator](https://github.com/EugeneErg/icu-i18n-translator), translated
as [po4a](https://po4a.org) translates them: a document in the source language is read into its texts, and a
translation is that document with each text translated. Code, HTML and the rest of the markup stay as they are.
Made for documentation: GitHub READMEs, VitePress sites.

```bash
composer require eugene-erg/markdown-formatter-icu-i18n-translator
```

```php
use EugeneErg\MarkdownFormatterIcuI18nTranslator\MarkdownFormatter;
use EugeneErg\PoFormatterIcuI18nTranslator\PoFormatter;

$formatters = ['markdown' => new MarkdownFormatter(), 'po' => new PoFormatter()];

// the texts of the English page
$translator->addFile('markdown', 'guide/setup', file_get_contents('docs/guide/setup.md'), 'en');

// the catalog a person checks and corrects, in Poedit or on GitHub
file_put_contents('i18n/ru/guide/setup.po', $translator->getFile('po', 'guide/setup', 'ru'));

// the Russian page: the English one with its texts in Russian
file_put_contents('docs/ru/guide/setup.md', $translator->updateFile('markdown', 'guide/setup', file_get_contents('docs/guide/setup.md'), 'ru'));
```

Requires `ext-intl`.

## Texts

A document is read as CommonMark and GitHub read its blocks. These are texts:

- headings, paragraphs, items of lists (a task's `[x]` stays), quotes, cells of tables;
- the titles of VitePress containers (`::: tip Good to know`);
- the values of the front matter named, as paths (`*` for every item of a list):

  ```php
  new MarkdownFormatter(['title', 'hero.text', 'hero.tagline', 'hero.actions.*.text', 'features.*.title', 'features.*.details']);
  ```

Fenced and indented code, HTML blocks, rules, GitHub alerts (`> [!NOTE]`), link definitions and a text with no words
— a table cell of code only — are markup. The lines of a paragraph are one text; a hard break stays as `\`. A text
says what it is as the note of its message (`heading`, `table cell`, `front matter hero.tagline`), which a PO
catalog shows as `#.` and a language model reads.

The key of a text is the text itself: a catalog that knows a message by its text, as gettext PO does, gives it back,
and the same text twice is translated once. Changing a text makes a new one; the old translation is not used for it.

### Inline markup

Inline Markdown is XML markup in a message, which the translator keeps intact (`MarkupFormatterInterface`): a
provider gets only the words, every tag a placeholder it must give back, so it cannot break code or a link —
Google Translate, for one, drops backticks.

| Markdown | In the message |
|---|---|
| `` `make` `` | `<code>make</code>` — code, not words to translate |
| `[the log](/log)`, `[the log][log]` | `<a href="/log">the log</a>`, `<a ref="log">the log</a>` |
| `**strong**`, `*emphasis*`, `~~strike~~` | `<b>…</b>`, `<i>…</i>`, `<s>…</s>` |
| a hard break | `<br/>` |
| `\|`, an image, an autolink, an HTML tag | `<m>…</m>` — kept as written |

A PO catalog shows the message so: `Run <code>make</code> and see <a href="/log">the log</a>.`. Only `&`, `<` and `>`
are escaped in words.

The markup is kept by a translation made through this formatter (`getFile()` or `updateFile()` of `markdown`); one
made for a catalog's format is not checked by the translator, as that format has no markup. Translate through it
first — [sync-icu-i18n-translator](https://github.com/EugeneErg/sync-icu-i18n-translator) does for a source in
another format.

## Translations

`updateFile()` over the source document — not over a translation — writes the translation, in one language:

- a text with a translation is written on one line in it; one without stays in the source language;
- a translation must be markup of this formatter and have the code (`` `…` ``), link targets (`](…)`) and HTML tags
  of its text, all of them and no more; one that lost, changed or added any — a person's edit in a catalog too — is
  not written, and the text stays in the source language: a page with an English paragraph is better than one with
  broken code or a dead link;
- a value of the front matter is written as YAML: plain when it can be, else in double quotes.

A translated document is not read back: its texts are those of the source document, its translations those of the
catalog. Correct a translation in the catalog; the page is written anew from it.

### VitePress

```php
new MarkdownFormatter(
    frontmatter: ['hero.text', 'hero.tagline', 'hero.actions.*.text', 'features.*.title', 'features.*.details'],
    links: ['hero.actions.*.link'],
    anchors: true,
    link: static fn (string $url, string $locale): string => str_starts_with($url, '/') ? '/' . $locale . $url : $url,
    machine: 'machineTranslated',
);
```

- `anchors` — a translated heading keeps the id VitePress gives the source one (`## Установка {#installation}`), as
  VitePress slugs it, `-1` for the second of a name: links to it from other pages and languages still work.
- `link` — leads links to the pages of the language: those of texts, of link definitions (`[guide]: /guide/`) and the
  values of the front matter named in `links`. A link of HTML is markup and stays.
- `machine` — a key of the front matter set to `true` when a text of the page is a provider's translation still to
  be checked by a person (fuzzy in PO): the theme can show a notice for it.

## Development

```bash
composer check     # pint, phpstan (max), phpunit
composer coverage
```

The tests read every kind of block and give the document back byte for byte, translate a page, and take it
through a PO catalog — a person's correction there reaches the page.

## Supported versions

| Version | Since | Bug fixes | Security fixes |
|---|---|---|---|
| 1.x — LTS | 2026-12-04 | until 2.0 | until 2028-12-04 |

What the rows promise, and how to report a vulnerability: the [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md) and the [security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md).

What changed in each version: [releases](https://github.com/EugeneErg/markdown-formatter-icu-i18n-translator/releases).

## License

MIT
