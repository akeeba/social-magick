<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\SocialMagick\Contacts\Extension;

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
use Exception;
use Joomla\CMS\Menu\MenuItem;
use Joomla\Component\Contact\Administrator\Model\ContactModel;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use function defined;

final class Contacts extends AbstractPlugin
{
	use ParamsFromRegistryTrait;
	use InheritanceAwareMergeTrait;
	use CategoryRetrievalTrait;
	use ExtraImageFetchTrait;
	use ItemVisibilityTrait;

	/**
	 * Contact objects per contact ID
	 *
	 * @var   array<object>
	 * @since 3.0.0
	 */
	private array $contactsById = [];

	/**
	 * A cached copy of com_contact's ContactModel
	 *
	 * @var   ContactModel
	 * @since 3.0.0
	 */
	private ContactModel $contactModel;

	public function __construct($config = [])
	{
		$this->supportedComponent    = 'com_contact';
		$this->itemInjectedForms     = [
			'com_contact.contact'                => 'socialmagick_contact',
			'com_categories.categorycom_contact' => 'socialmagick_contact_category',
		];
		$this->itemDataKey           = 'params';
		$this->menuItemInjectedForms = [
			'categories' => 'socialmagick_menu_contact_category',
			'category'   => 'socialmagick_menu_contact_category',
			'*'          => 'socialmagick_menu_contact',
		];

		parent::__construct($config);
	}

	/** @inheritDoc */
	public function onSocialMagickItemImage(ItemImageEvent $event): void
	{
		$menuItem  = $event->getMenuItem();
		$input     = $event->getInput();
		$params    = $event->getParams();
		$contactId = $this->getContactIdFromMenuItem($menuItem, $input);

		if (empty($contactId))
		{
			return;
		}

		$contentObject = $this->getContactById($contactId);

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
		$menuItem  = $event->getMenuItem();
		$input     = $event->getInput();
		$params    = $event->getParams();
		$contactId = $this->getContactIdFromMenuItem($menuItem, $input);

		if (empty($contactId))
		{
			return;
		}

		$contentObject = $this->getContactById($contactId);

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

		$event->addResult($contentObject->name);
	}

	/** @inheritDoc */
	public function onSocialMagickItemDescription(ItemDescriptionEvent $event): void
	{
		$menuItem  = $event->getMenuItem();
		$input     = $event->getInput();
		$params    = $event->getParams();
		$contactId = $this->getContactIdFromMenuItem($menuItem, $input);

		if (empty($contactId))
		{
			return;
		}

		$contentObject = $this->getContactById($contactId);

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
		$menuItem  = $event->getMenuItem();
		$input     = $event->getInput();
		$contactId = $this->getContactIdFromMenuItem($menuItem, $input);

		if (empty($contactId))
		{
			return;
		}

		$event->addResult($this->getContactParameters($contactId));
	}

	/**
	 * Gets the additional image to apply to the contact
	 *
	 * For contacts, the intro and full-text image both map to the contact's own image. Custom field support is also
	 * provided.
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

			case 'fullintro':
			case 'introfull':
			case 'intro':
			case 'fulltext':
				// Contacts have a single image field; all article image source types map to it.
				$image = trim($contentObject?->image ?? '');

				return $image ?: null;

			case 'customfullintro':
			case 'customintrofull':
				return $this->getExtraImage('custom', $contentObject, $customFieldName)
					?? $this->getExtraImage('intro', $contentObject);

			case 'custom':
				return $this->getImageFromCustomField($contentObject, $customFieldName ?? '', 'com_contact.contact');
		}
	}

	/**
	 * Returns a contact record given a contact ID.
	 *
	 * @param   int|null  $id  The contact ID.
	 *
	 * @return  object|null
	 *
	 * @since   3.0.0
	 */
	private function getContactById(?int $id): ?object
	{
		if (isset($this->contactsById[$id]))
		{
			return $this->contactsById[$id];
		}

		try
		{
			$contact = $id === null
				? null
				: ($this->getContactModel()->getItem($id) ?: null);

			// Never hand out a contact the current visitor could not see on the front-end: its
			// name, image and settings end up in public meta tags and public image files.
			if (is_object($contact) && !$this->isItemVisibleToCurrentVisitor($contact))
			{
				$contact = null;
			}

			$this->contactsById[$id] = $contact;
		}
		catch (Exception)
		{
			$this->contactsById[$id] = null;
		}

		return $this->contactsById[$id];
	}

	/**
	 * Get the numeric contact ID from the Joomla menu item, and the current request.
	 *
	 * @param   MenuItem|null  $activeMenuItem  The Joomla! menu item to handle.
	 * @param   Input|null     $input           The Joomla! input object
	 *
	 * @return  int|null
	 * @since   3.0.0
	 */
	private function getContactIdFromMenuItem(?MenuItem $activeMenuItem = null, ?Input $input = null): ?int
	{
		$menuOption    = $activeMenuItem?->query['option'] ?? '';
		$currentOption = $input?->getCmd('option', $menuOption) ?? $menuOption;

		if (empty($menuOption) && !empty($currentOption))
		{
			$menuOption = $currentOption;
		}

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
			'contact' => $input?->getInt('id', $activeMenuItem->query['id'] ?? null),
			default => null,
		};
	}

	/**
	 * Get the SocialMagick parameters for a contact.
	 *
	 * Merges category-level contact defaults (contact_ prefix) with the contact's own parameters, following the same
	 * inheritance pattern as articles.
	 *
	 * @param   int  $id  The contact ID.
	 *
	 * @return  array
	 *
	 * @since   3.0.0
	 */
	private function getContactParameters(int $id): array
	{
		$contact = $this->getContactById($id);

		if (empty($contact))
		{
			return [];
		}

		$contactParams = $this->getParamsFromRegistry(new Registry($contact->params));
		$catId         = $contact?->catid;

		if ($catId > 0)
		{
			$catParams = $this->getCategoryParameters($catId, 'contact_');
		}

		return $this->inheritanceAwareMerge($catParams ?? [], $contactParams);
	}

	/**
	 * Retrieves the contact model instance.
	 *
	 * @return  ContactModel  The contact model instance.
	 * @throws  Exception
	 * @since   3.0.0
	 */
	private function getContactModel(): ContactModel
	{
		$factory = $this->getApplication()->bootComponent('com_contact')->getMVCFactory();

		return $this->contactModel ??= $factory->createModel('Contact', 'Administrator', ['ignore_request' => true]);
	}
}
