<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever;

\defined('_JEXEC') || die;

/**
 * Decides whether a content item may be described to the current visitor.
 *
 * SocialMagick turns an item's title, image and settings into public meta tags and public image
 * files, so it must only ever describe an item the visitor is actually allowed to see: a crafted
 * request (e.g. a list view handed the id of an unpublished article) must not publish the hidden
 * item's data. The checks mirror what the core site models enforce for a visitor without edit
 * privileges: the item must be published, inside its publication window, within the visitor's
 * view access levels and — for items living in a category — in a published, accessible category.
 *
 * Requires CategoryRetrievalTrait for the item's category lookup.
 *
 * @since 3.1.0
 */
trait ItemVisibilityTrait
{
	/**
	 * Bypass for the visibility checks, set while an authorised user deliberately saves content.
	 *
	 * The save path computes the parameters of the item being saved, which the front-end visitor
	 * may not be able to see yet: the row in the database has not been written when
	 * onContentBeforeSave fires.
	 *
	 * @since 3.1.0
	 */
	private bool $bypassItemVisibilityCheck = false;

	/**
	 * Is this content item visible to the current visitor on the front-end?
	 *
	 * @param   object  $item        The item record (article, contact or category).
	 * @param   bool    $isCategory  Is the record a category? Categories have no publication window.
	 *
	 * @return  bool
	 *
	 * @since   3.1.0
	 */
	private function isItemVisibleToCurrentVisitor(object $item, bool $isCategory = false): bool
	{
		if ($this->bypassItemVisibilityCheck)
		{
			return true;
		}

		// The archived state (2) is only reachable through the Archive list view, which SocialMagick
		// does not attach items to, so only the published state (1) counts here.
		$state = (int) ($item->state ?? $item->published ?? 0);

		if ($state !== 1)
		{
			return false;
		}

		if (!$isCategory && !$this->isWithinPublicationWindow($item))
		{
			return false;
		}

		$access = (int) ($item->access ?? 1);

		if (!in_array($access, $this->getCurrentVisitorViewLevels()))
		{
			return false;
		}

		$categoryId = $isCategory ? 0 : (int) ($item->catid ?? 0);

		if ($categoryId > 0)
		{
			$category = $this->getCategoryById($categoryId);

			if (!is_object($category) || !$this->isItemVisibleToCurrentVisitor($category, true))
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Is the item inside its publication window (publish up/down dates)?
	 *
	 * @param   object  $item  The item record.
	 *
	 * @return  bool
	 *
	 * @since   3.1.0
	 */
	private function isWithinPublicationWindow(object $item): bool
	{
		$now = time();

		foreach (['publish_up', 'publish_down'] as $field)
		{
			$value = $item->{$field} ?? null;

			// Empty values, and the legacy zero datetime, mean "not set".
			if (!is_string($value)
				|| str_starts_with($value, '0000-00-00')
				|| !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', $value))
			{
				continue;
			}

			$timestamp = strtotime($value);

			if ($timestamp === false)
			{
				continue;
			}

			if ($field === 'publish_up' && $timestamp > $now)
			{
				return false;
			}

			if ($field === 'publish_down' && $timestamp < $now)
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * The view access levels the current visitor belongs to.
	 *
	 * @return  int[]
	 *
	 * @since   3.1.0
	 */
	private function getCurrentVisitorViewLevels(): array
	{
		$identity = $this->getApplication()->getIdentity();

		return $identity?->getAuthorisedViewLevels() ?? [1];
	}
}
