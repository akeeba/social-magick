# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

> **Joomla version band:** 5.4 to 6.2 inclusive, not 4.4. The plugins rely on the strongly-typed event classes (e.g. `Joomla\CMS\Event\Application\AfterInitialiseEvent`) that only exist from Joomla 5.0 onward, so a 4.4 target is not feasible without removing the typed-event architecture. Always read application input with `$app->getInput()` (the `$app->input` magic property is removed in Joomla 7.0).
>
> **PHP version band:** 8.1 to 8.6 inclusive.

## Build System

The project uses **Phing** (PHP-based build tool). The build depends on shared buildfiles at `../buildfiles/phing/common.xml` (sibling directory).

There is a PHPUnit test suite in `tests/`. PHPUnit must be installed globally via Composer (`composer global require phpunit/phpunit`) and the user-level Composer `bin` directory (`~/.config/composer/vendor/bin`) must be in `$PATH`. Run tests with `phpunit` or `~/.config/composer/vendor/bin/phpunit` from the project root. There is no linter or CI pipeline configured.

## Architecture

### Request Flow (Frontend Image Generation)

1. **System plugin** (`plg_system_socialmagick`) subscribes to Joomla events via `SubscriberInterface`. On `onAfterInitialise` it loads all `socialmagick` group plugins.
2. On `onBeforeRender`, the system plugin dispatches custom events to content-type plugins to retrieve the current page's **title**, **description**, **image**, and **SocialMagick parameters**.
3. Content-type plugins (articles/categories/menus) extend `AbstractPlugin` from the component's Library and respond to these events. Each plugin knows its component's form context, data key (e.g. `attribs` for articles, `params` for others), and how to retrieve item data.
4. The system plugin passes collected data to `ImageGenerator`, which renders the OG image using the selected template.
5. `OGTagsHelper` injects the resulting `og:image` and other meta tags into the HTML document.

### Content-type plugins

Conventions for writing content-type plugins — the two-plugin category pattern, form field prefixes, and the properties to override — are in `plugins/socialmagick/CLAUDE.md`.

### Key Data Keys

- Articles store SocialMagick params under the `attribs` JSON key (Joomla legacy from Mambo)
- All other content types use the standard `params` key
- Within either key, SocialMagick data lives under the `socialmagick` sub-key

## Code Conventions

- All PHP files start with `defined('_JEXEC') || die;` security guard
- Language files use Joomla INI format in `language/en-GB/`; overrides must be set for **both** backend and frontend
- File header: `@package socialmagick`, `@copyright`, `@license GPL-3.0-or-later`
