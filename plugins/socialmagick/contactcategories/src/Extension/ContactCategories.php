<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\SocialMagick\ContactCategories\Extension;

defined('_JEXEC') || die;

use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\ImageGenerator;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\CategoryRetrievalTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ExtraImageFetchTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\InheritanceAwareMergeTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ItemVisibilityTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ParamsFromRegistryTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\AbstractPlugin;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event\ItemDescriptionEvent;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event\ItemImageEvent;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event\ItemParametersEvent;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event\ItemTitleEvent;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event\OGOptionsPrefix;
use Joomla\CMS\Menu\MenuItem;
use Joomla\Input\Input;
use function defined;

final class ContactCategories extends AbstractPlugin
{
	use ParamsFromRegistryTrait;
	use InheritanceAwareMergeTrait;
	use CategoryRetrievalTrait;
	use ExtraImageFetchTrait;
	use ItemVisibilityTrait;

	public function __construct($config = [])
	{
		$this->supportedComponent = 'com_categories';
		$this->itemDataKey        = 'params';

		parent::__construct($config);
	}

	/** @inheritDoc */
	public function onSocialMagickItemImage(ItemImageEvent $event): void
	{
		$menuItem   = $event->getMenuItem();
		$input      = $event->getInput();
		$params     = $event->getParams();
		$categoryId = $this->getCategoryIdFromMenuItem($menuItem, $input);

		if (empty($categoryId))
		{
			return;
		}

		$contentObject = $this->getVisibleCategoryById($categoryId, 'com_contact');

		if (empty($contentObject))
		{
			return;
		}

		$template = $params->get('template');

		if (empty($template))
		{
			return;
		}

		$templateOptions = (new ImageGenerator($this->getComponentParams(), $this->getDatabase()))
			->getTemplateOptions($template);
		$imageSource     = $templateOptions['image_source'] ?? 'customfullintro';
		$customFieldName = $templateOptions['image_field'] ?? 'ogimage';

		$extraImage = $this->getExtraImage($imageSource, $contentObject, $customFieldName);

		if (!$extraImage)
		{
			return;
		}

		$event->addResult($extraImage);
	}

	/** @inheritDoc */
	public function onSocialMagickItemTitle(ItemTitleEvent $event): void
	{
		$menuItem   = $event->getMenuItem();
		$input      = $event->getInput();
		$params     = $event->getParams();
		$categoryId = $this->getCategoryIdFromMenuItem($menuItem, $input);

		if (empty($categoryId))
		{
			return;
		}

		$contentObject = $this->getVisibleCategoryById($categoryId, 'com_contact');

		if (empty($contentObject))
		{
			return;
		}

		$template = $params->get('template');

		if (empty($template))
		{
			return;
		}

		$templateOptions = (new ImageGenerator($this->getComponentParams(), $this->getDatabase()))
			->getTemplateOptions($template);
		$useArticle      = ($templateOptions['use_article'] ?? 1) == 1;

		if (!$useArticle)
		{
			return;
		}

		$event->addResult($contentObject->title);
	}

	/** @inheritDoc */
	public function onSocialMagickItemDescription(ItemDescriptionEvent $event): void
	{
		$menuItem   = $event->getMenuItem();
		$input      = $event->getInput();
		$params     = $event->getParams();
		$categoryId = $this->getCategoryIdFromMenuItem($menuItem, $input);

		if (empty($categoryId))
		{
			return;
		}

		$contentObject = $this->getVisibleCategoryById($categoryId, 'com_contact');

		if (empty($contentObject))
		{
			return;
		}

		$metaDesc = trim($contentObject->metadesc ?: '');

		if (empty($metaDesc))
		{
			return;
		}

		$event->addResult($metaDesc);
	}

	/** @inheritDoc */
	public function onSocialMagickItemParameters(ItemParametersEvent $event): void
	{
		$menuItem   = $event->getMenuItem();
		$input      = $event->getInput();
		$categoryId = $this->getCategoryIdFromMenuItem($menuItem, $input);

		if (empty($categoryId))
		{
			return;
		}

		// A category the current visitor cannot see must contribute nothing at all.
		if (empty($this->getVisibleCategoryById($categoryId, 'com_contact')))
		{
			return;
		}

		$event->addResult($this->getCategoryParameters($categoryId));
	}

	/**
	 * Determines the prefix for Open Graph options based on the current view context and menu state.
	 *
	 * @param   OGOptionsPrefix  $event  The event received during menu item processing.
	 *
	 * @return  void  Returns the prefix using the event's `addResult()` method.
	 */
	public function onSocialMagickGetOGOptionsPrefix(OGOptionsPrefix $event): void
	{
		$result = $this->arguments['result'] ?? null;

		// First come, first served approach. This is strictly not necessary. It acts as a fail-safe.
		if (is_array($result) && !empty($result))
		{
			return;
		}

		// Get the active menu item and the application input from the event
		try
		{
			$activeMenuItem = $event->getContext();
			$input          = $event->getInput();
		}
		catch (\Throwable)
		{
			return;
		}

		$menuOption    = $activeMenuItem?->query['option'] ?? '';
		$currentOption = $input?->getCmd('option', $menuOption) ?? $menuOption;
		$menuView      = $activeMenuItem?->query['view'] ?? '';
		$currentView   = $input?->getCmd('view', $menuView) ?? $menuView;

		if ($currentOption !== 'com_contact')
		{
			return;
		}

		if (in_array($currentView, ['category', 'categories'], true))
		{
			// Viewing a contact category
			$event->addResult('category_');
			$event->stopPropagation();

			/** @noinspection PhpUnnecessaryStopStatementInspection */
			return;
		}

		if ($currentView === 'contact' && in_array($menuView, ['category', 'categories'], true))
		{
			// Viewing a contact while the closest menu item is a contact category item
			$event->addResult('contact_');
			$event->stopPropagation();

			/** @noinspection PhpUnnecessaryStopStatementInspection */
			return;
		}

		// Fall-through: no-op.
	}

	/**
	 * Gets the additional image to apply to the contact category
	 *
	 * @param   string|null  $imageSource      The image source type
	 * @param   object|null  $contentObject    The content item where the image data and custom fields are.
	 * @param   string|null  $customFieldName  The name of the Joomla! Custom Field when `$imageSource` is `custom`.
	 *
	 * @return  string|null  The (hopefully relative) image path. NULL if no image is found or applicable.
	 *
	 * @since   3.0.0
	 */
	private function getExtraImage(?string $imageSource, ?object $contentObject = null, ?string $customFieldName = null): ?string
	{
		switch ($imageSource)
		{
			default:
				return null;

			case 'customcategory':
				return $this->getExtraImage('custom', $contentObject)
					?? $this->getExtraImage('category', $contentObject);

			case 'category':
				return $this->getImageFromItem($contentObject, 'params', 'image');

			case 'custom':
				return $this->getImageFromCustomField($contentObject, $customFieldName, 'com_categories.category');
		}
	}

	/**
	 * Get the numeric category ID from the Joomla menu item, and the current request.
	 *
	 * @param   MenuItem|null  $activeMenuItem  The Joomla! menu item to handle.
	 * @param   Input|null     $input           The Joomla! input object
	 *
	 * @return  int|null
	 * @since   3.0.0
	 */
	private function getCategoryIdFromMenuItem(?MenuItem $activeMenuItem = null, ?Input $input = null): ?int
	{
		if (empty($activeMenuItem))
		{
			return null;
		}

		$menuOption    = $activeMenuItem?->query['option'] ?? '';
		$currentOption = $input?->getCmd('option', $menuOption) ?? $menuOption;

		if (!empty($menuOption) && ($menuOption !== $currentOption))
		{
			$menuOption = $currentOption;
		}

		// We can only handle com_contact menu items here.
		if ($menuOption != 'com_contact')
		{
			return null;
		}

		$task        = $input?->getCmd('task', $activeMenuItem->query['task'] ?? '')
			?? $activeMenuItem->query['task'];
		$defaultView = '';

		if (strpos($task, '.') !== false)
		{
			[$defaultView,] = explode('.', $task);
		}

		$view = $input?->getCmd('view', ($activeMenuItem->query['view'] ?? '') ?: $defaultView);

		return match ($view)
		{
			// Only the single-category view displays the category named by `id`; the categories list
			// view ignores it, so reading it here would attach a different (possibly hidden)
			// category's OpenGraph data to the list page.
			'category' => $input?->getInt('id', $activeMenuItem->query['id'] ?? null),
			default => null,
		};
	}

	/**
	 * Returns a category record the current visitor may see, belonging to the given extension.
	 *
	 * @param   int|null  $id         The category ID.
	 * @param   string    $extension  The extension the category must belong to (e.g. `com_contact`).
	 *
	 * @return  object|null
	 *
	 * @since   3.1.0
	 */
	private function getVisibleCategoryById(?int $id, string $extension): ?object
	{
		$category = $this->getCategoryById($id);

		if (!is_object($category)
			|| ($category->extension ?? '') !== $extension
			|| !$this->isItemVisibleToCurrentVisitor($category, true))
		{
			return null;
		}

		return $category;
	}
}
