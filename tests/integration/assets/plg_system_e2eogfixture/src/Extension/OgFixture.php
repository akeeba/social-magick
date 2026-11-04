<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickE2E\Plugin\System\OgFixture\Extension;

defined('_JEXEC') || die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Event;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;

/**
 * TEST FIXTURE: sets OpenGraph tags on every front-end HTML page, as a template or an SEO extension would.
 *
 * It runs on onBeforeRender at a priority above SocialMagick's system plugin, so its tags are already on
 * the document when SocialMagick decides whether to add its own. The tags come from the plugin's `tags`
 * parameter (property => content, written as `<meta property>`) and `names` parameter (name => content,
 * written as `<meta name>`, as Twitter tags are), which SiteProvisioner::setOgFixtureEnabled() writes; tests
 * enable it only for as long as they need it, and provisioning installs it disabled.
 *
 * @since 3.1.0
 */
final class OgFixture extends CMSPlugin implements SubscriberInterface
{
	public static function getSubscribedEvents(): array
	{
		return [
			'onBeforeRender' => ['onBeforeRender', Priority::HIGH],
		];
	}

	public function onBeforeRender(Event $event): void
	{
		$app = $this->getApplication();

		if (!$app->isClient('site'))
		{
			return;
		}

		$document = $app->getDocument();

		if (!$document instanceof HtmlDocument)
		{
			return;
		}

		foreach ((array) $this->params->get('tags', []) as $property => $content)
		{
			$document->setMetaData((string) $property, (string) $content, 'property');
		}

		foreach ((array) $this->params->get('names', []) as $name => $content)
		{
			$document->setMetaData((string) $name, (string) $content, 'name');
		}
	}
}
