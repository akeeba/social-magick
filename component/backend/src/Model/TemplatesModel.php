<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Model;

\defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;

/**
 * An MVC Model for the templates list view.
 *
 * @since   3.0.0
 */
class TemplatesModel extends ListModel
{
	/**
	 * The columns a list view may order by.
	 *
	 * @var   string[]
	 * @since 3.1.0
	 */
	private const ORDERING_WHITELIST = ['id', 'title', 'ordering', 'enabled'];

	public function __construct($config = [], ?MVCFactoryInterface $factory = null)
	{
		$config['filter_fields'] = array_merge(
			$config['filter_fields'] ?? [],
			self::ORDERING_WHITELIST
		);

		parent::__construct($config, $factory);
	}

	/**
	 * Returns a list of all enabled templates.
	 *
	 * This is used by SocialmagicktemplateField to get a very quick list of templates without using too much memory.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	public function listEnabledTemplates(): array
	{
		/** @var DatabaseDriver $db */
		$db = $this->getDatabase();
		$query = $db->createQuery()
			->select([
				$db->quoteName('id'),
				$db->quoteName('title'),
			])
			->from($db->quoteName('#__socialmagick_templates'))
			->where($db->quoteName('enabled') . ' = 1');

		try
		{
			return $db->setQuery($query)->loadAssocList('id', 'title') ?: [];
		}
		catch (\Exception $e)
		{
			return [];
		}
	}

	protected function populateState($ordering = 'ordering', $direction = 'asc')
	{
		$app = Factory::getApplication();

		// If we're under CLI there's nothing to populate
		if ($app->isClient('cli'))
		{
			return;
		}

		$search = $app->getUserStateFromRequest($this->context . 'filter.search', 'filter_search', '', 'string');
		$this->setState('filter.search', $search);

		parent::populateState($ordering, $direction);
	}

	protected function getStoreId($id = '')
	{
		$id .= ':' . $this->getState('filter.search');

		return parent::getStoreId($id);
	}

	protected function getListQuery()
	{
		/** @var DatabaseDriver $db */
		$db = $this->getDatabase();
		$query = $db->createQuery()
			->select('*')
			->from($db->quoteName('#__socialmagick_templates'));;

		$search = $this->getState('filter.search');

		if (!empty($search))
		{
			if (substr($search, 0, 3) === 'id:')
			{
				$id = (int) substr($search, 3);

				$query->where($db->quoteName('id') . ' = :id')
					->bind(':id', $id, ParameterType::INTEGER);
			}
			else
			{
				$search = '%' . $search . '%';

				$query->where($db->quoteName('title') . ' LIKE :search')
					->bind(':search', $search);
			}
		}

		// List ordering clause: the column must be a real, allow-listed column (a bad value
		// previously became an unknown-column DB error that persisted in the user state), and
		// the direction is restricted to ASC/DESC (security.md L16).
		$orderCol  = $this->state->get('list.ordering', 'ordering');
		$orderDirn = $this->state->get('list.direction', 'asc');

		if (!in_array($orderCol, self::ORDERING_WHITELIST, true))
		{
			$orderCol = 'ordering';
		}

		if (!in_array(strtolower((string) $orderDirn), ['asc', 'desc'], true))
		{
			$orderDirn = 'asc';
		}

		$query->order($db->quoteName($orderCol) . ' ' . strtoupper((string) $orderDirn));

		return $query;
	}
}