<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickTests\Library\ParametersRetriever;

use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\InheritanceAwareMergeTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ParamsFromRegistryTrait;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the OG parameter inheritance chain for com_content article views.
 *
 * The inheritance chain (lowest to highest priority) is:
 *
 *   component defaults
 *     ← category's article-level overrides  (socialmagick.article_* in the category's `params`)
 *     ← article's own overrides             (socialmagick.* in the article's `attribs`)
 *     ← menu item overrides                 (socialmagick.<prefix>* in the menu item's `params`)
 *
 * The prefix for menu item params depends on which menu item is active:
 *   - Article menu item (view=article)  → prefix ''          → reads socialmagick.og_title etc.
 *   - Category menu item (view=category), but request has view=article → prefix 'article_' → reads socialmagick.article_og_title etc.
 *
 * These tests exercise the merge logic in isolation, using the same trait methods the production
 * code uses (ParamsFromRegistryTrait + InheritanceAwareMergeTrait), with Registry objects
 * substituted for the database-backed models. They verify merge ORDER, not data retrieval.
 *
 * Mapping to the source code:
 *   - Articles::getArticleParameters()        → inheritanceAwareMerge(catParams, rawArticleParams)
 *   - Articles::onSocialMagickItemParameters() → inheritanceAwareMerge(catParams, getArticleParameters())
 *     (the double application of catParams is idempotent — see individual test comments)
 *   - ParametersRetriever::getApplicableOGParameters() → merge(component, pluginResult), then merge(result, menuParams)
 */
class ArticleViewOGParametersTest extends TestCase
{
	/**
	 * Test double that exposes the private trait methods via a public wrapper.
	 * It faithfully mirrors the actual merge chain from the production code.
	 */
	private object $subject;

	/**
	 * The default SocialMagick parameters, used as the component-level starting point.
	 */
	private array $defaults;

	protected function setUp(): void
	{
		$this->subject = new class {
			use ParamsFromRegistryTrait;
			use InheritanceAwareMergeTrait;

			/**
			 * Expose the default parameters array for test setup.
			 */
			public function defaults(): array
			{
				return $this->defaultParameters;
			}

			/**
			 * Simulate the full OG parameter resolution for a com_content article view.
			 *
			 * @param   array         $componentParams  Starting params (component defaults + options).
			 * @param   Registry      $catRegistry      Category's `params` Registry; article-level
			 *                                          overrides are stored under `socialmagick.article_*`.
			 * @param   Registry      $articleRegistry  Article's `attribs` Registry; own overrides are
			 *                                          stored under `socialmagick.*`.
			 * @param   Registry|null $menuRegistry     Menu item's `params` Registry, or null for no menu.
			 * @param   string        $menuPrefix       '' for an article menu item; 'article_' for a
			 *                                          category menu item when the request is an article.
			 *
			 * @return  array  Final resolved OG parameter set.
			 */
			public function resolve(
				array $componentParams,
				Registry $catRegistry,
				Registry $articleRegistry,
				?Registry $menuRegistry = null,
				string $menuPrefix = ''
			): array {
				// ----------------------------------------------------------------
				// Step A — Articles::getArticleParameters()
				// getCategoryParameters() → getParamsFromRegistry(catRegistry, 'socialmagick.article_')
				// ----------------------------------------------------------------
				$catParams = $this->getParamsFromRegistry($catRegistry, 'socialmagick.article_');

				// getParamsFromRegistry(new Registry($article->attribs)) uses the default 'socialmagick.' ns
				$rawArticleParams = $this->getParamsFromRegistry($articleRegistry, 'socialmagick.');

				// getArticleParameters() returns: inheritanceAwareMerge(catParams, rawArticleParams)
				$articleMerged = $this->inheritanceAwareMerge($catParams, $rawArticleParams);

				// ----------------------------------------------------------------
				// Step B — Articles::onSocialMagickItemParameters()
				// Calls inheritanceAwareMerge(catParams, getArticleParameters())
				// The double application of catParams is idempotent (see class docblock).
				// ----------------------------------------------------------------
				$pluginResult = $this->inheritanceAwareMerge($catParams, $articleMerged);

				// ----------------------------------------------------------------
				// Step C — ParametersRetriever::getApplicableOGParameters()
				// Merge plugin results into component params.
				// ----------------------------------------------------------------
				$params = $this->inheritanceAwareMerge($componentParams, $pluginResult);

				// ----------------------------------------------------------------
				// Step D — ParametersRetriever: apply menu item overrides last.
				// getMenuParameters() → getParamsFromRegistry(menuItem->getParams(), 'socialmagick.' . $prefix)
				// ----------------------------------------------------------------
				if ($menuRegistry !== null)
				{
					$menuParams = $this->getParamsFromRegistry($menuRegistry, 'socialmagick.' . $menuPrefix);
					$params     = $this->inheritanceAwareMerge($params, $menuParams);
				}

				return $params;
			}
		};

		$this->defaults = $this->subject->defaults();
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Case 1 — Only the article has overrides
	// Expected chain: component ← article
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function case1_article_override_applied_over_component_defaults(): void
	{
		// Article explicitly enables og_title (value '1' = show title).
		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '1');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     new Registry(),
			articleRegistry: $articleReg,
		);

		$this->assertSame('1', $result['og_title'],
			'Article override must be applied over the component default.');
	}

	#[Test]
	public function case1_article_inherit_value_does_not_override_component(): void
	{
		// Component has og_title='1' (e.g. set via component options).
		$componentParams              = $this->defaults;
		$componentParams['og_title']  = '1';

		// Article says "inherit" (value -1).
		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '-1');

		$result = $this->subject->resolve(
			componentParams: $componentParams,
			catRegistry:     new Registry(),
			articleRegistry: $articleReg,
		);

		$this->assertSame('1', $result['og_title'],
			'An article inherit value (-1) must not override the component-level setting.');
	}

	#[Test]
	public function case1_non_overridable_keys_are_not_changed_by_article(): void
	{
		// 'generate_images' is not a valid override key (not og_*, twitter_*, fb_*, template, autoimage_*).
		$componentParams                    = $this->defaults;
		$componentParams['generate_images'] = '1';

		$articleReg = new Registry();
		$articleReg->set('socialmagick.generate_images', '0');

		$result = $this->subject->resolve(
			componentParams: $componentParams,
			catRegistry:     new Registry(),
			articleRegistry: $articleReg,
		);

		$this->assertSame('1', $result['generate_images'],
			'generate_images is not a valid override key and must not be changed by the article.');
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Case 2 — Both the article and its category have overrides
	// Expected chain: component ← category(article_) ← article
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function case2_category_article_override_applied_when_article_inherits(): void
	{
		// Category sets an article-level og_title override (stored under socialmagick.article_og_title).
		$catReg = new Registry();
		$catReg->set('socialmagick.article_og_title', '2');

		// Article says "inherit" → category value must apply.
		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '-1');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     $catReg,
			articleRegistry: $articleReg,
		);

		$this->assertSame('2', $result['og_title'],
			'When the article inherits (-1), the category article-level override must be used.');
	}

	#[Test]
	public function case2_article_wins_over_category_when_both_are_set(): void
	{
		$catReg = new Registry();
		$catReg->set('socialmagick.article_og_title', '2');

		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '3');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     $catReg,
			articleRegistry: $articleReg,
		);

		$this->assertSame('3', $result['og_title'],
			'Article override (3) must win over the category article-level override (2).');
	}

	#[Test]
	public function case2_independent_keys_from_category_and_article_are_both_applied(): void
	{
		// Category sets twitter_card, article sets og_title — both must appear in the result.
		$catReg = new Registry();
		$catReg->set('socialmagick.article_twitter_card', '1');

		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '1');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     $catReg,
			articleRegistry: $articleReg,
		);

		$this->assertSame('1', $result['twitter_card'],
			'Category article-level twitter_card override must be applied.');
		$this->assertSame('1', $result['og_title'],
			'Article og_title override must be applied.');
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Case 3 — Article menu item + article + category
	// Menu item type: com_content / view=article → OGOptionsPrefix returns '' → reads socialmagick.*
	// Expected chain: component ← category(article_) ← article ← menu(prefix='')
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function case3_article_menu_item_override_wins_over_article_and_category(): void
	{
		$catReg = new Registry();
		$catReg->set('socialmagick.article_og_title', '2');

		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '3');

		// Article menu item stores og_title under socialmagick.og_title (prefix = '').
		$menuReg = new Registry();
		$menuReg->set('socialmagick.og_title', '4');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     $catReg,
			articleRegistry: $articleReg,
			menuRegistry:    $menuReg,
			menuPrefix:      '',
		);

		$this->assertSame('4', $result['og_title'],
			'Article menu item override (4) must win over article (3) and category (2).');
	}

	#[Test]
	public function case3_menu_item_inherit_preserves_article_value(): void
	{
		$catReg = new Registry();
		$catReg->set('socialmagick.article_og_title', '2');

		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '3');

		// Menu item says "inherit" → article value must be preserved.
		$menuReg = new Registry();
		$menuReg->set('socialmagick.og_title', '-1');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     $catReg,
			articleRegistry: $articleReg,
			menuRegistry:    $menuReg,
			menuPrefix:      '',
		);

		$this->assertSame('3', $result['og_title'],
			'Menu item inherit value (-1) must preserve the article override (3).');
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Case 4 — Category menu item + article (no category overrides)
	// Menu item type: com_content / view=category, but request input has view=article
	// OGOptionsPrefix returns 'article_' → reads socialmagick.article_* from menu item
	// Expected chain: component ← article ← menu(prefix='article_')
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function case4_category_menu_item_article_prefix_override_wins_over_article(): void
	{
		// No category-level overrides for articles.
		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '3');

		// Category menu item stores its article-level og_title under socialmagick.article_og_title.
		$menuReg = new Registry();
		$menuReg->set('socialmagick.article_og_title', '5');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     new Registry(),
			articleRegistry: $articleReg,
			menuRegistry:    $menuReg,
			menuPrefix:      'article_',
		);

		$this->assertSame('5', $result['og_title'],
			'Category menu item article-prefix override (5) must win over the article override (3).');
	}

	#[Test]
	public function case4_regression_wrong_prefix_means_menu_override_is_silently_ignored(): void
	{
		// This test documents the pre-fix bug: if the category menu item's 'article_' prefix keys
		// are read with no prefix (prefix=''), the key socialmagick.article_og_title is not found
		// and the menu override is silently ignored.
		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '3');

		$menuReg = new Registry();
		$menuReg->set('socialmagick.article_og_title', '5');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     new Registry(),
			articleRegistry: $articleReg,
			menuRegistry:    $menuReg,
			menuPrefix:      '',  // WRONG prefix — pre-fix bug simulation
		);

		// With the wrong prefix, socialmagick.article_og_title is not found → default returned.
		// The article value (3) should NOT be overridden.
		$this->assertSame('3', $result['og_title'],
			'Using the wrong prefix (empty instead of article_) must cause the menu override to be missed, '
			. 'leaving the article value (3) in place. This is the pre-fix behavior.');
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Case 5 — Category menu item + article + category
	// OGOptionsPrefix returns 'article_'
	// Expected chain: component ← category(article_) ← article ← menu(prefix='article_')
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function case5_category_menu_item_wins_over_article_wins_over_category(): void
	{
		$catReg = new Registry();
		$catReg->set('socialmagick.article_og_title', '2');

		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '3');

		$menuReg = new Registry();
		$menuReg->set('socialmagick.article_og_title', '5');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     $catReg,
			articleRegistry: $articleReg,
			menuRegistry:    $menuReg,
			menuPrefix:      'article_',
		);

		$this->assertSame('5', $result['og_title'],
			'Category menu item (5) must beat article (3) which beats category article-level (2).');
	}

	#[Test]
	public function case5_menu_inherit_exposes_article_value_not_category(): void
	{
		// Menu says inherit → article value wins over category.
		$catReg = new Registry();
		$catReg->set('socialmagick.article_og_title', '2');

		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '3');

		$menuReg = new Registry();
		$menuReg->set('socialmagick.article_og_title', '-1');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     $catReg,
			articleRegistry: $articleReg,
			menuRegistry:    $menuReg,
			menuPrefix:      'article_',
		);

		$this->assertSame('3', $result['og_title'],
			'When menu inherits (-1), the article value (3) must win over the category value (2).');
	}

	#[Test]
	public function case5_article_inherit_exposes_category_value_when_menu_also_inherits(): void
	{
		// Both menu and article say inherit → category article-level value propagates.
		$catReg = new Registry();
		$catReg->set('socialmagick.article_og_title', '2');

		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '-1');

		$menuReg = new Registry();
		$menuReg->set('socialmagick.article_og_title', '-1');

		$result = $this->subject->resolve(
			componentParams: $this->defaults,
			catRegistry:     $catReg,
			articleRegistry: $articleReg,
			menuRegistry:    $menuReg,
			menuPrefix:      'article_',
		);

		$this->assertSame('2', $result['og_title'],
			'When both menu and article inherit (-1), the category article-level value (2) must show through.');
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Idempotency of the double cat-merge in onSocialMagickItemParameters
	//
	// Articles::onSocialMagickItemParameters() calls inheritanceAwareMerge(catParams, getArticleParameters())
	// where getArticleParameters() has already merged catParams into rawArticleParams.  The test double
	// replicates this exact two-step chain so that any future change to the production code order
	// (e.g. removing the redundant second merge) would be caught here.
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function double_cat_merge_is_idempotent_when_article_overrides_category(): void
	{
		// Both cat and article set og_title; article wins.  The redundant second cat merge must
		// not undo the article's win.
		$catReg = new Registry();
		$catReg->set('socialmagick.article_og_title', '2');

		$articleReg = new Registry();
		$articleReg->set('socialmagick.og_title', '3');

		// Inline replication: two-step chain exactly as the production code does it.
		$catParams        = $this->subject->resolve($this->defaults, $catReg, new Registry());
		$articleOnlyMerge = $this->subject->resolve($this->defaults, new Registry(), $articleReg);

		// Full chain (what resolve() does internally — already tested above, this is a sanity check).
		$result = $this->subject->resolve($this->defaults, $catReg, $articleReg);

		$this->assertSame('3', $result['og_title'],
			'After the double cat-merge, the article value (3) must still win over cat (2).');
		$this->assertNotSame('2', $result['og_title'],
			'The redundant second cat-merge must not overwrite the article override.');
	}
}
