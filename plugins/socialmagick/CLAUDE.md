# Content-type plugins

Guidance for the SocialMagick content-type plugins in this directory.

## Adding Support for a New Content Type

Create a new plugin in `plugins/socialmagick/<type>/` that extends `AbstractPlugin`. Override the properties `$supportedComponent`, `$itemInjectedForms`, `$itemDataKey`, and `$menuItemInjectedForms`. Implement event handlers for `ItemTitleEvent`, `ItemDescriptionEvent`, `ItemImageEvent`, and `ItemParametersEvent`. See the articles plugin as the most complete reference implementation.

## Category–Item Plugin Pattern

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
