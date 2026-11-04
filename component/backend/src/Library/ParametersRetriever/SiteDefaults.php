<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever;

defined('_JEXEC') || die;

use Joomla\Registry\Registry;

/**
 * The site-wide starting point of the OpenGraph parameters, before item and menu overrides.
 *
 * SocialMagick stays dormant until an administrator saves its Options: an unconfigured site emits no
 * OpenGraph data of its own. This is deliberate. Downstream consumers (Facebook, iMessage, Slack, …)
 * cache the first og:image they see for a URL, so switching every page on with the demo template the
 * moment the extension is installed would leave sites with images they never chose, cached elsewhere.
 *
 * On an unconfigured site, item and menu overrides still apply: they are an explicit choice for that
 * item. An item which picks its own template opts in to an image for that item.
 *
 * @since 3.1.0
 */
final class SiteDefaults
{
	/**
	 * The Options key whose presence tells that the Options have been saved.
	 *
	 * The Options form always submits it, and it exists in every 3.x config.xml.
	 *
	 * @since 3.1.0
	 */
	public const CONFIGURED_MARKER = 'generate_images';

	/**
	 * Site-wide values on a configured site, for keys its saved Options lack.
	 *
	 * A key is missing when the Options were saved before it was introduced (e.g. `og_force`, added in
	 * 3.0.2). These mirror config.xml's defaults — what the Options page shows for them — and a unit
	 * test keeps them in sync.
	 *
	 * @since 3.1.0
	 */
	public const CONFIGURED = [
		'generate_images'       => '1',
		'og_force'              => '0',
		'og_title'              => '1',
		'og_title_custom'       => '',
		'og_description'        => '1',
		'og_description_custom' => '',
		'og_url'                => '1',
		'og_site_name'          => '1',
		'twitter_card'          => '2',
		'twitter_site'          => '',
		'twitter_creator'       => '',
		'fb_app_id'             => '',
	];

	/**
	 * Site-wide values on an unconfigured site: every feature explicitly off.
	 *
	 * Each value must read as "off" where it is used: `twitter_card` must be 0, because anything else
	 * which matches no `case` still runs the og: → twitter: copying in OGTagsHelper.
	 *
	 * @since 3.1.0
	 */
	public const DORMANT = [
		'generate_images'       => '0',
		'template'              => '',
		'og_force'              => '0',
		'og_title'              => '0',
		'og_title_custom'       => '',
		'og_description'        => '0',
		'og_description_custom' => '',
		'og_url'                => '0',
		'og_site_name'          => '0',
		'twitter_card'          => '0',
		'twitter_site'          => '',
		'twitter_creator'       => '',
		'fb_app_id'             => '',
	];

	/**
	 * Have the component's Options been saved?
	 *
	 * @param   array|Registry  $componentParams  com_socialmagick's parameters.
	 *
	 * @return  bool
	 * @since   3.1.0
	 */
	public static function isConfigured(array|Registry $componentParams): bool
	{
		$componentParams = $componentParams instanceof Registry ? $componentParams->toArray() : $componentParams;

		return array_key_exists(self::CONFIGURED_MARKER, $componentParams);
	}

	/**
	 * The site-wide parameters item and menu overrides are merged over.
	 *
	 * @param   array  $hardDefaults     The item-level defaults (`ParamsFromRegistryTrait::$defaultParameters`).
	 * @param   array  $componentParams  com_socialmagick's saved parameters.
	 *
	 * @return  array
	 * @since   3.1.0
	 */
	public static function base(array $hardDefaults, array $componentParams): array
	{
		if (!self::isConfigured($componentParams))
		{
			return array_merge($hardDefaults, self::DORMANT);
		}

		return array_merge($hardDefaults, self::CONFIGURED, $componentParams);
	}

	/**
	 * Apply the "an item which picks a template opts in to an image" rule of unconfigured sites.
	 *
	 * Must run on the merged parameters BEFORE the default template is filled in, which would otherwise
	 * make every page look like it picked one.
	 *
	 * @param   array  $params      The parameters after the item and menu overrides.
	 * @param   bool   $configured  Have the component's Options been saved?
	 *
	 * @return  array
	 * @since   3.1.0
	 */
	public static function applyItemTemplateOptIn(array $params, bool $configured): array
	{
		if ($configured)
		{
			return $params;
		}

		$template = $params['template'] ?? '';

		if (is_numeric($template) && (int) $template > 0)
		{
			$params['generate_images'] = '1';
		}

		return $params;
	}
}
