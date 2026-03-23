# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**SocialMagick** is a Joomla 5.3+ extension that automatically generates OpenGraph images for website content. It superimposes text and graphics over image/colour backgrounds using GD or ImageMagick. The extension is a package containing a backend component, a system plugin, a task scheduler plugin, and three content-type plugins (articles, categories, menus).

**Requirements**: PHP 8.1+, Joomla 5.3+, ext-imagick or ext-gd.

## Build System

The project uses **Phing** (PHP-based build tool). The build depends on shared buildfiles at `../buildfiles/phing/common.xml` (sibling directory).

- `phing` — default target (`git`), builds the installable package
- `phing documentation` — generates EPUB documentation from DocBook XML
- Build properties are in `build/build.properties`
- Release artifacts go to `release/`

There is a PHPUnit test suite in `tests/`. PHPUnit must be installed globally via Composer (`composer global require phpunit/phpunit`) and the user-level Composer `bin` directory (`~/.config/composer/vendor/bin`) must be in `$PATH`. Run tests with `phpunit` or `~/.config/composer/vendor/bin/phpunit` from the project root. There is no linter or CI pipeline configured.

## Architecture

### Extension Components

| Extension | Location | Namespace Root |
|-----------|----------|----------------|
| com_socialmagick (backend component) | `component/backend/` | `Akeeba\Component\SocialMagick\Administrator` |
| plg_system_socialmagick | `plugins/system/socialmagick/` | `Akeeba\Plugin\System\SocialMagick` |
| plg_task_socialmagick | `plugins/task/socialmagick/` | `Akeeba\Plugin\Task\SocialMagick` |
| plg_socialmagick_articles | `plugins/socialmagick/articles/` | `Akeeba\Plugin\SocialMagick\Articles` |
| plg_socialmagick_categories | `plugins/socialmagick/categories/` | `Akeeba\Plugin\SocialMagick\Categories` |
| plg_socialmagick_menus | `plugins/socialmagick/menus/` | `Akeeba\Plugin\SocialMagick\Menus` |
| pkg_socialmagick (package) | root `pkg_socialmagick.xml` | — |

### Request Flow (Frontend Image Generation)

1. **System plugin** (`plg_system_socialmagick`) subscribes to Joomla events via `SubscriberInterface`. On `onAfterInitialise` it loads all `socialmagick` group plugins.
2. On `onBeforeRender`, the system plugin dispatches custom events to content-type plugins to retrieve the current page's **title**, **description**, **image**, and **SocialMagick parameters**.
3. Content-type plugins (articles/categories/menus) extend `AbstractPlugin` from the component's Library and respond to these events. Each plugin knows its component's form context, data key (e.g. `attribs` for articles, `params` for others), and how to retrieve item data.
4. The system plugin passes collected data to `ImageGenerator`, which renders the OG image using the selected template.
5. `OGTagsHelper` injects the resulting `og:image` and other meta tags into the HTML document.

### Core Libraries (`component/backend/src/Library/`)

- **ImageGenerator/** — Orchestrates image generation. Uses the **Adapter pattern**: `AdapterInterface` → `AbstractAdapter` → `GDAdapter` / `ImagickAdapter`. Handles caching, file output, and template rendering.
- **Plugin/** — `AbstractPlugin` base class and custom event classes (`ItemTitleEvent`, `ItemDescriptionEvent`, `ItemImageEvent`, `ItemParametersEvent`, etc.) that form the plugin communication protocol.
- **OpenGraphTags/** — `OGTagsHelper` manages injection of `og:*` meta tags into the Joomla document.
- **FaceDetect/** — Viola-Jones cascade classifier for face detection used in smart image cropping. Optional Amazon Rekognition integration.
- **JoomlaMedia/** — Bridges to Joomla's Media Manager for multi-provider storage support.
- **ParametersRetriever/** — Traits for extracting and merging SocialMagick configuration from menu items, categories, and articles with inheritance support.
- **FileDistributor/** — Manages generated image file storage and distribution.

### Adding Support for a New Content Type

Create a new plugin in `plugins/socialmagick/<type>/` that extends `AbstractPlugin`. Override the properties `$supportedComponent`, `$itemInjectedForms`, `$itemDataKey`, and `$menuItemInjectedForms`. Implement event handlers for `ItemTitleEvent`, `ItemDescriptionEvent`, `ItemImageEvent`, and `ItemParametersEvent`. See the articles plugin as the most complete reference implementation.

### Key Data Keys

- Articles store SocialMagick params under the `attribs` JSON key (Joomla legacy from Mambo)
- All other content types use the standard `params` key
- Within either key, SocialMagick data lives under the `socialmagick` sub-key

## Code Conventions

- All PHP files start with `defined('_JEXEC') || die;` security guard
- PHP 8.1+ features used throughout (typed properties, enums, union types, named arguments)
- Heavy use of **traits** for code reuse across controllers, models, views, and plugins
- Standard Joomla MVC pattern in the backend component with DI container (`services/provider.php`)
- Database schemas in `component/backend/sql/` with separate MySQL and PostgreSQL variants
- Language files use Joomla INI format in `language/en-GB/`; overrides must be set for **both** backend and frontend
- File header: `@package socialmagick`, `@copyright`, `@license GPL-3.0-or-later`

## Database

Single main table: `#__socialmagick_templates` — stores image generation templates with JSON `params` column containing composition settings (dimensions, colours, fonts, text positioning, image effects).
