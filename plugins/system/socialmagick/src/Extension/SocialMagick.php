<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\SocialMagick\Extension;

defined('_JEXEC') || die();

use Akeeba\Component\SocialMagick\Administrator\Library\OpenGraphTags\OGTagsHelper;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\SiteDefaults;
use Akeeba\Plugin\System\SocialMagick\Extension\Traits\ImageGeneratorHelperTrait;
use Akeeba\Plugin\System\SocialMagick\Extension\Traits\ParametersRetrieverTrait;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Application\AfterInitialiseEvent;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\Event;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Throwable;

/**
 * System plugin to automatically generate OpenGraph images
 *
 * @since        1.0.0
 *
 * @noinspection PhpUnused
 */
class SocialMagick extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
{
	use DatabaseAwareTrait;
	use ImageGeneratorHelperTrait;
	use ParametersRetrieverTrait;
	use Feature\FormTabs;

	/**
	 * Does the system meet the requirements for using this plugin?
	 *
	 * @var   bool
	 * @since 3.0.0
	 */
	private bool $enabled;

	private string $previewHtml;

	/** @inheritDoc */
	public static function getSubscribedEvents(): array
	{
		return [
			'onAfterInitialise'    => ['onAfterInitialise', Priority::ABOVE_NORMAL],
			'onAfterRender'        => 'onAfterRender',
			'onBeforeRender'       => 'onBeforeRender',
			'onContentBeforeSave'  => 'onContentBeforeSave',
			'onContentPrepareData' => 'onContentPrepareData',
			'onContentPrepareForm' => 'onContentPrepareForm',
		];
	}

	public function onAfterInitialise(AfterInitialiseEvent $event): void
	{
		// Load the SocialMagick plugins so that they can handle extension-specific events.
		PluginHelper::importPlugin('socialmagick');
	}

	/**
	 * Runs before Joomla renders the HTML document.
	 *
	 * This is the main event where SocialMagick evaluates whether to apply an OpenGraph image to the document.
	 *
	 * SocialMagick is decorative: whatever happens in here must never take the visitor's page down.
	 * Every failure — a missing key, a broken image, a future regression — is swallowed so the page
	 * the visitor asked for is the page the visitor gets (security.md M3).
	 *
	 * @param   Event  $event
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function onBeforeRender(Event $event): void
	{
		// Should I proceed?
		if (!$this->isEnabled())
		{
			return;
		}

		// Error pages (404, 403, ...) must carry no SocialMagick tags and cause no image renders:
		// the item the visitor was refused must leave no trace on the page built from the refusal.
		if ($this->getApplication()->getResponse()->getStatusCode() !== 200)
		{
			return;
		}

		try
		{
			$parametersRetriever = $this->getParamsRetriever();
			$imageGenerator      = $this->getImageGenerator();
			$activeMenuItem      = $this->getApplication()->getMenu()->getActive();
			$input               = $this->getApplication()->getInput();
			$ogTagsHelper        = new OGTagsHelper($this->getApplication());

			// Get the applicable parameters
			$params  = $parametersRetriever->getApplicableOGParameters($activeMenuItem, $input);
			$cParams = ComponentHelper::getParams('com_socialmagick');

			// Generate an OpenGraph image if supported and if we are requested to do so.
			if ($params['generate_images'] == 1 && $imageGenerator->isAvailable())
			{
				$arguments = $parametersRetriever->getOpenGraphImageGeneratorArguments($params, $activeMenuItem, $input);

				$imageGenerator->applyOGImage(...$arguments);
			}

			// Apply additional OpenGraph tags
			$ogTagsHelper->applyOpenGraphTags($params);

			if ($cParams->get('debuglink', 0))
			{
				$allowedAccessLevel   = (int) $cParams->get('fepreview_accesslevel', 3);
				$user                 = $this->getApplication()->getIdentity();
				$authorisedViewLevels = $user?->getAuthorisedViewLevels() ?? [];

				if (in_array($allowedAccessLevel, $authorisedViewLevels, true))
				{
					$this->preparePreviewButton();
				}
			}
		}
		catch (Throwable $e)
		{
			// Fail silent towards the visitor, but leave a trace for the site administrator. See the method docblock.
			$this->logFailure($e);
		}
	}

	/**
	 * Runs after rendering the document but before outputting it to the browser.
	 *
	 * Used to add the OpenGraph declaration to the document head and apply the debug image link.
	 *
	 * @param   Event  $event
	 *
	 * @return  void
	 * @since        1.0.0
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function onAfterRender(Event $event): void
	{
		if (!$this->isEnabled())
		{
			return;
		}

		$ogTagsHelper = new OGTagsHelper($this->getApplication());
		$cParams      = ComponentHelper::getParams('com_socialmagick');

		/**
		 * An unconfigured site gets the og: prefix only on pages which carry og: tags anyway (from an
		 * item override, or another extension). Nothing else about the page changes until the Options
		 * are saved; see SiteDefaults.
		 */
		$addDeclaration = $cParams->get('add_og_declaration', 1)
			&& (SiteDefaults::isConfigured($cParams) || $ogTagsHelper->documentHasOpenGraphTags());

		if ($addDeclaration)
		{
			$ogTagsHelper->addOgPrefixToHtmlDocument();
		}

		if (!empty($this->previewHtml ?? ''))
		{
			$body = $this->getApplication()->getBody();
			$body = str_replace('</body', $this->previewHtml . '</body', $body);
			$this->getApplication()->setBody($body);
		}
	}

	/**
	 * Prepares the OpenGraph preview button.
	 *
	 * This loads all the necessary CSS and JavaScript, and stashes the OpenGraph preview HTML in the `previewHtml`
	 * property. The HTML needs to be pushed to the bottom of the document in the onAfterRender event handler.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function preparePreviewButton(): void
	{
		/**
		 * @var HtmlDocument    $document Joomla's HTML document
		 * @var WebAssetManager $wam      The WebAssetManager
		 */
		$document = $this->getApplication()->getDocument();
		$wam      = $document->getWebAssetManager();

		// Load JavaScript and CSS
		$wam->getRegistry()->addExtensionRegistryFile('plg_system_socialmagick');
		$wam->usePreset('plg_system_socialmagick.preview');

		// Load the language
		$this->loadLanguage('plg_system_socialmagick', JPATH_ADMINISTRATOR);

		// Get the OpenGraph preview information
		$imageLink   = $document->getMetaData('og:image', 'property')
			?: $document->getMetaData('twitter:image', 'property')
				?: null;
		$title       = $document->getMetaData('og:title', 'property')
			?: $document->getTitle()
				?: $this->getApplication()->get('sitename');
		$description = $document->getMetaData('og:description', 'property')
			?: $document->getDescription()
				?: $this->getApplication()->get('MetaDesc')
					?: '';

		// Load the HTML template
		@ob_start();
		@include_once PluginHelper::getLayoutPath('system', 'socialmagick', 'preview');
		$this->previewHtml = @ob_get_clean() ?: '';
	}

	/**
	 * Does the environment meet the requirements to generate OpenGraph tags and images?
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	private function isEnabled(): bool
	{
		if (isset($this->enabled))
		{
			return $this->enabled;
		}

		$this->enabled = false;

		try
		{
			// Is com_socialmagick installed and enabled on this site?
			if (!ComponentHelper::getComponent('com_socialmagick', true)?->enabled)
			{
				return false;
			}

			// Is this the frontend HTML application?
			$app = $this->getApplication();

			if (!($app instanceof SiteApplication) || $app->getDocument()->getType() != 'html')
			{
				return false;
			}

			// Make sure there *IS* an active menu item.
			$activeMenuItem = $app->getMenu()->getActive();

			if (empty($activeMenuItem))
			{
				return false;
			}
		}
		catch (Throwable $e)
		{
			$this->logFailure($e);

			return false;
		}

		return $this->enabled = true;
	}

	/**
	 * Records a swallowed failure in Joomla's log, in `socialmagick.log.php` under the configured log folder.
	 *
	 * Failing silent keeps the visitor's page intact, but would otherwise leave the site administrator with
	 * missing OpenGraph tags and nothing to debug from. Logging must never itself break the page.
	 *
	 * @param   Throwable  $e  The failure that was swallowed.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	private function logFailure(Throwable $e): void
	{
		try
		{
			Log::addLogger(['text_file' => 'socialmagick.log.php'], Log::ALL, ['com_socialmagick']);

			Log::add(
				sprintf('%s: %s in %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()),
				Log::WARNING,
				'com_socialmagick'
			);
		}
		catch (Throwable)
		{
			// Nothing sensible left to do.
		}
	}

	/**
	 * Returns the first non-empty event result, if any, after calling the event.
	 *
	 * @param   Event  $event  The event to call.
	 *
	 * @return  mixed
	 * @since   3.0.0
	 */
	private function getFirstNonEmptyEventResult(Event $event): mixed
	{
		PluginHelper::importPlugin('socialmagick');

		$results = $this->getApplication()->getDispatcher()->dispatch($event->getName(), $event)['result'];

		return array_reduce($results ?: [], fn($carry, $result) => $carry ?? $result, null);
	}
}