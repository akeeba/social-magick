<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\OpenGraphTags;

defined('_JEXEC') || die;

use Joomla\Application\ApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Uri\Uri;
use Throwable;

final class OGTagsHelper
{
	/**
	 * Query parameters added by ad networks, social networks and mailing tools to track a click.
	 *
	 * They are removed from `og:url`, together with every `utm_*` parameter, so that shares of the same
	 * page are counted together.
	 *
	 * @since 3.1.0
	 */
	private const TRACKING_PARAMETERS = [
		'fbclid', 'gclid', 'gclsrc', 'gbraid', 'wbraid', 'dclid', 'msclkid', 'yclid', 'twclid', 'ttclid',
		'li_fat_id', 'igshid', 'mc_cid', 'mc_eid', '_ga', '_gl',
	];

	public function __construct(private readonly ApplicationInterface $application)
	{
	}

	/**
	 * Adds the `prefix="og: http://ogp.me/ns#"` declaration to the `<html>` root tag.
	 *
	 * @return  void
	 *
	 * @since   3.0.0
	 */
	public function addOgPrefixToHtmlDocument(): void
	{
		// Make sure I am in the front-end, and I'm doing HTML output
		/** @var SiteApplication $app */
		$app = $this->application;

		if (!$app instanceof SiteApplication)
		{
			return;
		}

		try
		{
			if ($app->getDocument()->getType() !== 'html')
			{
				return;
			}
		}
		catch (Throwable)
		{
			return;
		}

		$html = $app->getBody();

		$hasDeclaration = function (string $html): bool {
			$detectPattern = '/<html.*prefix\s?="(.*)\s?:(.*)".*>/iU';
			$count         = preg_match_all($detectPattern, $html, $matches);

			if ($count === 0)
			{
				return false;
			}

			for ($i = 0; $i < $count; $i++)
			{
				if (trim($matches[1][$i]) == 'og')
				{
					return true;
				}
			}

			return false;
		};

		if ($hasDeclaration($html))
		{
			return;
		}

		$replacePattern = '/<html(.*)>/iU';

		/** @noinspection HttpUrlsUsage */
		$app->setBody(preg_replace($replacePattern, '<html$1 prefix="og: http://ogp.me/ns#">', $html, 1));
	}

	/**
	 * Apply OpenGraph tags
	 *
	 * @param   array  $params  Applicable parameters for OpenGraph tag generation.
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	public function applyOpenGraphTags(array $params): void
	{
		$this->applyOpenGraphTitle($params);
		$this->applyOpenGraphDescription($params);
		$this->applyOpenGraphURL($params);
		$this->applyOpenGraphSiteName($params);
		$this->applyFacebookAppID($params);
		$this->applyTwitterTags($params);
	}

	/**
	 * Apply an HTML meta-attribute if it doesn't already exist.
	 *
	 * @param   string  $name       The name of the meta to add.
	 * @param   mixed   $value      The value of the meta to apply.
	 * @param   string  $attribute  The meta-attribute, default is 'property', could also be 'name'
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function conditionallyApplyMeta(string $name, $value, string $attribute = 'property', bool $force = false): void
	{
		/** @var HtmlDocument $doc */
		$doc      = $this->application->getDocument();
		$existing = $doc->getMetaData($name, $attribute);

		if (!$force && !empty($existing))
		{
			return;
		}

		$doc->setMetaData($name, $value, $attribute);
	}

	/**
	 * Should SocialMagick's tags replace the ones already on the page?
	 *
	 * Only an explicit "Yes" counts: a `(bool)` cast would turn the "inherit" value `-1` into true.
	 *
	 * @param   array  $params  The applicable OpenGraph parameters.
	 *
	 * @return  bool
	 * @since   3.1.0
	 */
	private function isForced(array $params): bool
	{
		return ($params['og_force'] ?? 0) == 1;
	}

	/**
	 * Does the document carry any `og:` property meta tag?
	 *
	 * @return  bool
	 * @since   3.1.0
	 */
	public function documentHasOpenGraphTags(): bool
	{
		try
		{
			$document = $this->application->getDocument();
		}
		catch (Throwable)
		{
			return false;
		}

		if (!$document instanceof HtmlDocument)
		{
			return false;
		}

		foreach ($document->_metaTags['property'] ?? [] as $property => $content)
		{
			// Empty values are stored, but never rendered.
			if (str_starts_with((string) $property, 'og:') && trim((string) $content) !== '')
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Apply the `og:title` meta tag.
	 *
	 * @param   array  $params  The applicable OpenGraph parameters.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function applyOpenGraphTitle(array $params): void
	{
		// Apply OpenGraph Title
		switch ($params['og_title'] ?? 1)
		{
			case 0:
				break;

			case 1:
				$this->conditionallyApplyMeta('og:title', $this->application->getDocument()->getTitle(), force: $this->isForced($params));
				break;

			case 2:
				$this->conditionallyApplyMeta('og:title', $params['og_title_custom'] ?? $this->application->getDocument()->getTitle(), force: $this->isForced($params));
				break;
		}
	}

	/**
	 * Apply the `og:description` meta tag.
	 *
	 * @param   array  $params  The applicable OpenGraph parameters.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function applyOpenGraphDescription(array $params): void
	{
		// Apply OpenGraph Description
		switch ($params['og_description'] ?? 1)
		{
			case 0:
				break;

			case 1:
				$this->conditionallyApplyMeta('og:description', $this->application->getDocument()->getDescription(), force: $this->isForced($params));
				break;

			case 2:
				$this->conditionallyApplyMeta('og:description', $params['og_description_custom'] ?? $this->application->getDocument()->getDescription(), force: $this->isForced($params));
				break;
		}
	}

	/**
	 * Apply the `og:url` meta tag.
	 *
	 * @param   array  $params  The applicable OpenGraph parameters.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function applyOpenGraphURL(array $params): void
	{
		// Apply OpenGraph URL
		if (($params['og_url'] ?? 1) != 1)
		{
			return;
		}

		$url = $this->getPageUrl();

		if (empty($url))
		{
			return;
		}

		$this->conditionallyApplyMeta('og:url', $url, force: $this->isForced($params));
	}

	/**
	 * The absolute URL of the current page, for `og:url`.
	 *
	 * The page's `rel="canonical"` link wins when a component, an SEO extension or Joomla's SEF plugin
	 * has set one; otherwise it is the requested path and query. The scheme, host and port come from
	 * the site root, so that a `live_site` behind a proxy is honoured.
	 *
	 * Note: this used to be `HtmlDocument::getBase()`, which is the `<base href>` — empty on Joomla 4+
	 * unless a template sets one, so `og:url` was never emitted.
	 *
	 * @return  string|null  NULL when it cannot be determined.
	 * @since   3.1.0
	 */
	private function getPageUrl(): ?string
	{
		try
		{
			$document = $this->application->getDocument();
			$prefix   = Uri::getInstance(Uri::root())->toString(['scheme', 'host', 'port']);
			$url      = null;

			if ($document instanceof HtmlDocument)
			{
				foreach ($document->_links as $href => $link)
				{
					if (($link['relation'] ?? '') === 'canonical' && ($link['relType'] ?? 'rel') === 'rel')
					{
						// Head link URLs may be stored HTML-escaped (Joomla's SEF plugin does that).
						$url = html_entity_decode((string) $href, ENT_QUOTES | ENT_HTML5, 'UTF-8');

						break;
					}
				}
			}

			$url ??= Uri::getInstance()->toString(['path', 'query']);

			return self::normaliseUrl($url, $prefix);
		}
		catch (Throwable)
		{
			return null;
		}
	}

	/**
	 * Make a page URL absolute and strip the tracking parameters from it.
	 *
	 * The query string is filtered segment by segment, never decoded and rebuilt, so that everything
	 * else in it (order, encoding, array notation) is kept exactly as it was. The fragment is dropped.
	 *
	 * @param   string  $url     An absolute, protocol-relative or root-relative URL.
	 * @param   string  $prefix  The scheme, host and port to use for a root-relative URL.
	 *
	 * @return  string|null  NULL if the URL is empty or not an HTTP(S) URL.
	 * @since   3.1.0
	 */
	public static function normaliseUrl(string $url, string $prefix): ?string
	{
		$url = trim($url);

		if ($url === '')
		{
			return null;
		}

		if (str_starts_with($url, '//'))
		{
			$url = (parse_url($prefix, PHP_URL_SCHEME) ?: 'https') . ':' . $url;
		}
		elseif (!preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url))
		{
			$url = rtrim($prefix, '/') . '/' . ltrim($url, '/');
		}

		if (!preg_match('#^https?://[^/?\#]+#i', $url))
		{
			return null;
		}

		// Drop the fragment.
		$url = explode('#', $url, 2)[0];

		if (!str_contains($url, '?'))
		{
			return $url;
		}

		[$base, $query] = explode('?', $url, 2);

		$segments = array_filter(
			explode('&', $query),
			static function (string $segment): bool {
				if ($segment === '')
				{
					return false;
				}

				$key = strtolower(urldecode(explode('=', $segment, 2)[0]));

				return !str_starts_with($key, 'utm_') && !in_array($key, self::TRACKING_PARAMETERS, true);
			}
		);

		return $segments === [] ? $base : ($base . '?' . implode('&', $segments));
	}

	/**
	 * Apply the `og:site_name` meta tag.
	 *
	 * @param   array  $params  The applicable OpenGraph parameters.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function applyOpenGraphSiteName(array $params): void
	{
		// Apply OpenGraph Site Name
		if (($params['og_site_name'] ?? 1) == 1)
		{
			$this->conditionallyApplyMeta('og:site_name', $this->application->get('sitename', ''), force: $this->isForced($params));
		}
	}

	/**
	 * Apply the `fb:app_id` meta tag.
	 *
	 * @param   array  $params  The applicable OpenGraph parameters.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function applyFacebookAppID(array $params): void
	{
		// Apply Facebook App ID
		$fbAppId = trim($params['fb_app_id'] ?? '');

		if (!empty($fbAppId))
		{
			$this->conditionallyApplyMeta('fb:app_id', $fbAppId, force: $this->isForced($params));
		}
	}

	/**
	 * Apply the `twitter:*` meta tags.
	 *
	 * @param   array  $params  The applicable OpenGraph parameters.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function applyTwitterTags(array $params): void
	{
		// Apply Twitter options, of there is a Twitter card type
		$twitterCard    = trim($params['twitter_card'] ?? '');
		$twitterSite    = trim($params['twitter_site'] ?? '');
		$twitterCreator = trim($params['twitter_creator'] ?? '');

		switch ($twitterCard)
		{
			case 0:
				// Nothing further to do with Twitter.
				return;

			case 1:
				$this->conditionallyApplyMeta('twitter:card', 'summary', 'name', force: $this->isForced($params));
				break;

			case 2:
				$this->conditionallyApplyMeta('twitter:card', 'summary_large_image', 'name', force: $this->isForced($params));
				break;
		}

		if (!empty($twitterSite))
		{
			$twitterSite = (substr($twitterSite, 0, 1) == '@') ? $twitterSite : ('@' . $twitterSite);
			$this->conditionallyApplyMeta('twitter:site', $twitterSite, 'name', force: $this->isForced($params));
		}

		if (!empty($twitterCreator))
		{
			$twitterCreator = (substr($twitterCreator, 0, 1) == '@') ? $twitterCreator : ('@' . $twitterCreator);
			$this->conditionallyApplyMeta('twitter:creator', $twitterCreator, 'name', force: $this->isForced($params));
		}

		// Transcribe OpenGraph properties to Twitter meta
		/** @var HtmlDocument $doc */
		$doc = $this->application->getDocument();

		$transcribes = [
			'title'       => $doc->getMetaData('og:title', 'property'),
			'description' => $doc->getMetaData('og:description', 'property'),
			'image'       => $doc->getMetaData('og:image', 'property'),
			'image:alt'   => $doc->getMetaData('og:image:alt', 'property'),
		];

		foreach ($transcribes as $key => $value)
		{
			$value = trim($value ?? '');

			if (empty($value))
			{
				continue;
			}

			$this->conditionallyApplyMeta('twitter:' . $key, $value, 'name', force: $this->isForced($params));
		}
	}
}