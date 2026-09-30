<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever;

defined('_JEXEC') || die;

use Throwable;

trait ExtraImageFetchTrait
{
	/**
	 * Gets an image from an item. For example, the full article image from an article.
	 *
	 * @param   object|null  $item            The item which has the images.
	 * @param   string       $imagesProperty  The item property containing the images array.
	 * @param   string       $imageSource     The key in the image array containing the actual image.
	 *
	 * @return  string|null
	 * @since   3.0.0
	 */
	private function getImageFromItem(?object $item, string $imagesProperty = 'params', string $imageSource = 'image'): ?string
	{
		// Decode images
		$itemImages = $item?->{$imagesProperty} ?? [];
		$itemImages = is_string($itemImages) ? @json_decode($itemImages, true) : $itemImages;
		$itemImages = is_array($itemImages) ? $itemImages : [];

		return empty($itemImages)
			? null :
			(($itemImages[$imageSource] ?? null) ?: null);
	}

	/**
	 * Gets an image from an item's custom fields.
	 *
	 * The administrator content models used to load the item do not populate `jcfields`, so the
	 * field value is looked up directly in `#__fields_values` when the item carries no prepared
	 * fields. A media-type custom field stores its file in a JSON `imagefile` key; older fields and
	 * plain text fields store the path as-is. Either way the raw reference is returned for
	 * ImageResolver to turn into something the renderers can safely consume.
	 *
	 * @param   object|null  $contentObject    The item which has the custom fields.
	 * @param   string       $customFieldName  The name of the custom field.
	 * @param   string       $context          The custom fields context, e.g. `com_content.article`.
	 *
	 * @return  string|null
	 *
	 * @since   3.0.0
	 */
	private function getImageFromCustomField(?object $contentObject, string $customFieldName, string $context): ?string
	{
		if (empty($contentObject) || empty($customFieldName))
		{
			return null;
		}

		$rawValue = $this->getCustomFieldRawValue($contentObject, $customFieldName, $context);

		if ($rawValue === null || $rawValue === '')
		{
			return null;
		}

		$value = @json_decode($rawValue, true);

		if (is_array($value))
		{
			return trim($value['imagefile'] ?? '') ?: null;
		}

		return trim($rawValue) ?: null;
	}

	/**
	 * Get a custom field's raw stored value for an item.
	 *
	 * Uses the item's `jcfields` when a content model populated them; otherwise reads
	 * `#__fields_values` directly (this is the path taken for administrator-model items).
	 *
	 * @param   object  $contentObject    The item which has the custom fields.
	 * @param   string  $customFieldName  The name of the custom field.
	 * @param   string  $context          The custom fields context, e.g. `com_content.article`.
	 *
	 * @return  string|null
	 *
	 * @since   3.1.0
	 */
	private function getCustomFieldRawValue(object $contentObject, string $customFieldName, string $context): ?string
	{
		$jcFields = $contentObject->jcfields ?? [];

		if (is_string($jcFields))
		{
			$jcFields = @json_decode($jcFields);
		}

		foreach ((array) $jcFields as $fieldInfo)
		{
			if (!is_object($fieldInfo) || ($fieldInfo->name ?? null) !== $customFieldName)
			{
				continue;
			}

			$rawValue = $fieldInfo->rawvalue ?? ($fieldInfo->value ?? null);

			return is_scalar($rawValue) ? (string) $rawValue : null;
		}

		// The administrator content models do not run the fields preparation plugins, so jcfields is
		// empty here: look the value up straight in the fields tables.
		try
		{
			$db    = $this->getDatabase();
			$query = $db->getQuery(true)
				->select($db->quoteName('fv.value'))
				->from($db->quoteName('#__fields_values', 'fv'))
				->join(
					'INNER',
					$db->quoteName('#__fields', 'f'),
					$db->quoteName('f.id') . ' = ' . $db->quoteName('fv.field_id')
				)
				->where($db->quoteName('f.context') . ' = ' . $db->quote($context))
				->where($db->quoteName('f.name') . ' = ' . $db->quote($customFieldName))
				->where($db->quoteName('fv.item_id') . ' = ' . $db->quote((string) ($contentObject->id ?? '')));

			$value = $db->setQuery($query)->loadResult();
		}
		catch (Throwable)
		{
			return null;
		}

		return is_string($value) ? $value : null;
	}
}
