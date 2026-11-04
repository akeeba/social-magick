# AGENTS.md

This file provides guidance to coding agents when working with code in this repository.

## Project Overview

> **Joomla version band:** 5.4 to 6.2 inclusive, not 4.4. The plugins rely on the strongly-typed event classes (e.g. `Joomla\CMS\Event\Application\AfterInitialiseEvent`) that only exist from Joomla 5.0 onward, so a 4.4 target is not feasible without removing the typed-event architecture. Always read application input with `$app->getInput()` (the `$app->input` magic property is removed in Joomla 7.0).
>
> **PHP version band:** 8.1 to 8.6 inclusive.

## Build System

The project uses **Phing** (PHP-based build tool). The build depends on shared buildfiles at `../buildfiles/phing/common.xml` (sibling directory).

There is a PHPUnit unit suite in `tests/Library` and a Dockerized end-to-end suite in `tests/integration` (see its README). PHPUnit must be installed globally via Composer (`composer global require phpunit/phpunit`) and the user-level Composer `bin` directory (`composer global config bin-dir --absolute`) must be in `$PATH`. Run both suites with `composer test` or `phing test` (which delegates to it); `composer test:unit` and `composer test:integration` run one suite each. There is no linter or CI pipeline configured.

## Architecture

### Request Flow (Frontend Image Generation)

1. **System plugin** (`plg_system_socialmagick`) subscribes to Joomla events via `SubscriberInterface`. On `onAfterInitialise` it loads all `socialmagick` group plugins.
2. On `onBeforeRender`, the system plugin dispatches custom events to content-type plugins to retrieve the current page's **title**, **description**, **image**, and **SocialMagick parameters**.
3. Content-type plugins (articles/categories/menus) extend `AbstractPlugin` from the component's Library and respond to these events. Each plugin knows its component's form context, data key (e.g. `attribs` for articles, `params` for others), and how to retrieve item data.
4. The system plugin passes collected data to `ImageGenerator`, which renders the OG image using the selected template.
5. `OGTagsHelper` injects the resulting `og:image` and other meta tags into the HTML document.

### Dormant until configured (intended behaviour)

A new installation emits **no** OpenGraph data until an administrator saves the component's Options
(detected by `generate_images` being present in the saved params; see `SiteDefaults`). Never "fix" this by
seeding the Options on install or making the code fall back to `config.xml`'s defaults: downstream consumers
(Facebook, iMessage, Slack, …) cache the first `og:image` they see, so switching every page on with the demo
template would leave sites with images they never chose, cached out of reach. Items, categories and menu items
with their own SocialMagick settings are an explicit choice and do apply; picking a template on one opts that
item in to an image. The Templates page and a post-installation message tell the administrator.

### Content-type plugins

Conventions for writing content-type plugins — the two-plugin category pattern, form field prefixes, and the properties to override — are in `plugins/socialmagick/AGENTS.md`.

### Key Data Keys

- Articles store SocialMagick params under the `attribs` JSON key (Joomla legacy from Mambo)
- All other content types use the standard `params` key
- Within either key, SocialMagick data lives under the `socialmagick` sub-key

## Code Conventions

- All PHP files start with `defined('_JEXEC') || die;` security guard
- Language files use Joomla INI format in `language/en-GB/`; overrides must be set for **both** backend and frontend
- File header: `@package socialmagick`, `@copyright`, `@license GPL-3.0-or-later`

## Git: commit and tag outside the sandbox

Commits and tags are always signed, with a key held in 1Password. The 1Password signing agent is reached
over a local socket that agent sandboxes do not expose, so a sandboxed `git commit` or `git tag` **always**
fails (e.g. `error: 1Password: Could not connect to socket. Is the agent running?`).

Run every `git commit` and `git tag` **outside the sandbox from the first attempt** — in Claude Code with
`dangerouslyDisableSandbox: true`, in other harnesses with their equivalent unsandboxed / escalated
execution. Do not try the sandboxed form first, do not diagnose the failure, and never work around it
with `--no-gpg-sign`, `-c commit.gpgsign=false` or unsigned tags.

> Verified 2026-09-30: in the Kimi Code harness the 1Password socket **is** reachable, so plain in-place
> `git commit`/`git rebase` sign normally (Good "git" signature, ED25519). The rule above still stands for
> any harness where the socket is not exposed — check `git log --show-signature -1` before assuming.

## Project memory

Project memory lives in `.claude/memory/`, committed with the code, so that it is shared across machines
and across agentic harnesses (Claude Code, Codex, Qwen Code, Kimi Code, Junie, …). Read the relevant file
**before** starting work that matches its trigger:

| Before you… | Read |
|---|---|
| Add a language, or add, change or translate language strings (INI files, glossaries, manifest `<languages>` entries) | `.claude/memory/translations.md` |
| Run or iterate on the Docker E2E suite (`tests/integration`), hot-patch the container, or fold fix-ups into local commits during a long remediation | `.claude/memory/e2e-iteration.md` |

### Recording new memories

This is the **default and only** place for project memory. Do not write memories for this project to a
harness's private memory store (such as Claude Code's auto-memory under `~/.claude/projects/`); write
them here instead:

- Add to the existing topic file when one fits; otherwise create a new kebab-case `.md` file named after
  the topic, and add a row for it to the table above with a concrete trigger.
- Plain Markdown, no frontmatter. State the rule, then **Why:** (the reason or incident behind it) and
  **How to apply:**. Link related files with relative Markdown links.
- Don't record what the code, Git history or an existing `AGENTS.md` already says — update that
  `AGENTS.md` instead when the rule belongs there. Remove or correct entries that turn out wrong.
- These files are committed: no secrets, credentials, customer data or personal details.
