# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**SocialMagick** is a Joomla 5.4–7.0 extension that automatically generates OpenGraph images for website content. It superimposes text and graphics over image/colour backgrounds using GD or ImageMagick. The extension is a package containing a backend component, a system plugin, a task scheduler plugin, and three content-type plugins (articles, categories, menus).

**Requirements**: PHP 8.1+, Joomla 5.4 to 7.0 inclusive, ext-imagick or ext-gd.

> **Joomla version band:** The minimum is Joomla 5.4, not 4.4. The plugins rely on the strongly-typed event classes (e.g. `Joomla\CMS\Event\Application\AfterInitialiseEvent`) that only exist from Joomla 5.0 onward, so a 4.4 target is not feasible without removing the typed-event architecture. Always read application input with `$app->getInput()` (the `$app->input` magic property is removed in Joomla 7.0).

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
| plg_socialmagick_contacts | `plugins/socialmagick/contacts/` | `Akeeba\Plugin\SocialMagick\Contacts` |
| plg_socialmagick_contactcategories | `plugins/socialmagick/contactcategories/` | `Akeeba\Plugin\SocialMagick\ContactCategories` |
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

### Category–Item Plugin Pattern

Components that use Joomla categories (e.g. com_content, com_contact) require **two** SocialMagick plugins working in tandem:

1. **Items plugin** (e.g. `plg_socialmagick_articles`, `plg_socialmagick_contacts`) — handles individual content items. Responsible for:
   - Injecting the OpenGraph form when editing items (`com_<component>.<item>` context) AND when editing the component's categories (`com_categories.categorycom_<component>` context).
   - Injecting menu item forms. `menuItemInjectedForms` must distinguish category views from item views: `'category' => 'socialmagick_menu_<type>_category'`, `'categories' => 'socialmagick_menu_<type>_category'`, `'*' => 'socialmagick_menu_<type>'`.
   - Using `CategoryRetrievalTrait` to read category-level defaults with the item prefix (e.g. `getCategoryParameters($catId, 'contact_')`) and merging them with the item's own parameters via `inheritanceAwareMerge`.

2. **Categories plugin** (e.g. `plg_socialmagick_categories`, `plg_socialmagick_contactcategories`) — handles category pages on the frontend. Responsible for:
   - Providing title, description, image, and parameters when viewing a category page.
   - Implementing `onSocialMagickGetOGOptionsPrefix` to return `'category_'` when viewing a category, and `'<item>_'` (e.g. `'article_'`, `'contact_'`) when viewing an item from a category menu item.

**Form field prefixes**: Category forms (both for category editing and category menu items) must have **two sections** with different field name prefixes:
- `category_*` fields (e.g. `category_template`, `category_og_title`) — OG settings applied when viewing the category itself.
- `<item>_*` fields (e.g. `article_template`, `contact_og_title`) — default OG settings for items within that category.

Item-level forms (for editing items and for non-category menu items) use **unprefixed** field names (e.g. `template`, `og_title`).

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
