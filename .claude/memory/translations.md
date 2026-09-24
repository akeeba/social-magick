# Translations

## Machine translation flow

The canonical source language is **en-GB**. All translations are machine-generated from the en-GB INI
files. Target languages added on 2026-06-17: el-GR, fr-FR, de-DE, es-ES, it-IT, pt-PT.

**Glossaries** live at `build/glossaries/<lang-code>.md`. Every translation run must read the target
language's glossary if it exists, create it if it doesn't, and add any new terms discovered during the
run.

**Source files** (17 in total), each under a `language/en-GB/` directory and replicated to
`language/<code>/` per target language:

| Source path | Notes |
|---|---|
| `build/templates/language/en-GB/pkg_socialmagick.sys.ini` | Package manifest strings |
| `component/backend/language/en-GB/com_socialmagick.ini` | **Large (~40 KB, ~380 lines)** — translate in chunks |
| `component/backend/language/en-GB/com_socialmagick.sys.ini` | Component sys strings |
| `plugins/socialmagick/articles/language/en-GB/plg_socialmagick_articles.ini` | |
| `plugins/socialmagick/articles/language/en-GB/plg_socialmagick_articles.sys.ini` | |
| `plugins/socialmagick/categories/language/en-GB/plg_socialmagick_categories.ini` | |
| `plugins/socialmagick/categories/language/en-GB/plg_socialmagick_categories.sys.ini` | |
| `plugins/socialmagick/contacts/language/en-GB/plg_socialmagick_contacts.ini` | |
| `plugins/socialmagick/contacts/language/en-GB/plg_socialmagick_contacts.sys.ini` | |
| `plugins/socialmagick/contactcategories/language/en-GB/plg_socialmagick_contactcategories.ini` | |
| `plugins/socialmagick/contactcategories/language/en-GB/plg_socialmagick_contactcategories.sys.ini` | |
| `plugins/socialmagick/menus/language/en-GB/plg_socialmagick_menus.ini` | |
| `plugins/socialmagick/menus/language/en-GB/plg_socialmagick_menus.sys.ini` | |
| `plugins/system/socialmagick/language/en-GB/plg_system_socialmagick.ini` | |
| `plugins/system/socialmagick/language/en-GB/plg_system_socialmagick.sys.ini` | |
| `plugins/task/socialmagick/language/en-GB/plg_task_socialmagick.ini` | |
| `plugins/task/socialmagick/language/en-GB/plg_task_socialmagick.sys.ini` | |

**Chunking:** process `com_socialmagick.ini` in ~10 KB chunks ending on whole lines (four chunks of
about 96 lines each at its 2026-06 size) to stay within output token limits.

**Manifest updates:** after creating translation files, add them to the `<languages>` section of:

1. `component/socialmagick.xml`
2. `component/backend/socialmagick.xml` (gitignored development copy — update it only if present locally)
3. `build/templates/pkg_socialmagick.xml`
4. `plugins/socialmagick/articles/articles.xml`
5. `plugins/socialmagick/categories/categories.xml`
6. `plugins/socialmagick/contacts/contacts.xml`
7. `plugins/socialmagick/contactcategories/contactcategories.xml`
8. `plugins/socialmagick/menus/menus.xml`
9. `plugins/system/socialmagick/socialmagick.xml`
10. `plugins/task/socialmagick/socialmagick.xml`

One block per new language, inserted after the en-GB entries:

```xml
<language tag="el-GR">el-GR/filename.sys.ini</language>
<language tag="el-GR">el-GR/filename.ini</language>
```

**Translation rules:**

- Keys (left of `=`) are never changed.
- Do not translate: SocialMagick, SocialMagic, Joomla, OpenGraph, og:*, GD, ImageMagick, WebP, JPEG,
  PNG, Facebook, Twitter, X, AWS, Google, Rekognition, PHP, URL, HTML, API, ID, Super User, Media.
- Preserve HTML tags and entities exactly: `<code>`, `<strong>`, `<em>`, `<hr/>`, `&lt;`, `&gt;`.
- Preserve `%d` and `%s` placeholders exactly.
- Formal register; natural, fluent translations rather than word-for-word.

**Why:** Joomla won't install or use translation files that aren't listed in the XML manifests, the
glossaries keep terminology consistent between runs, and the main component INI file is too large to
translate in one response.

**How to apply:** Follow this flow for every translation run, whether adding a language or updating
existing translations after en-GB strings change.
