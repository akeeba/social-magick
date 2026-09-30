<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Controller;

\defined('_JEXEC') || die;

use Akeeba\Component\SocialMagick\Administrator\Mixin\ControllerEvents;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Router\Route;
use Joomla\Input\Input;

/**
 * MVC Controller for the Template form (edit / add) view.
 *
 * @since 3.0.0
 */
class TemplateController extends FormController
{
	use ControllerEvents;

	protected $text_prefix = 'COM_SOCIALMAGICK_TEMPLATE';

	public function __construct(
		$config = [],
		?MVCFactoryInterface $factory = null,
		?CMSApplication $app = null,
		?Input $input = null,
		?FormFactoryInterface $formFactory = null
	)
	{
		parent::__construct($config, $factory, $app, $input, $formFactory);

		// Core's FormController::batch() is only usable from a posted batch form; reaching it
		// as a standalone task (template.batch) calls it without arguments and fatals. The
		// component has no batch UI, so the task has no business existing (security.md L15).
		$this->unregisterTask('batch');
	}

	/**
	 * Display the template form only to whoever may actually use it.
	 *
	 * Editing an existing template requires its edit id (registered through the edit task, as
	 * core does); adding one requires core.create. A user with only core.manage can still open
	 * the list, but the form view — which renders the template's parameters, paths and preview
	 * JavaScript — must not open for them (security.md L2).
	 *
	 * @param   bool   $cachable
	 * @param   array  $urlparams
	 *
	 * @return  void
	 *
	 * @since   3.1.0
	 */
	public function display($cachable = false, $urlparams = []): void
	{
		$id = (int) $this->input->getInt('id');

		if ($id > 0 && !$this->checkEditId('com_socialmagick.edit.template', $id))
		{
			$this->setRedirect(Route::_('index.php?option=' . $this->option . '&view=' . $this->view_list, false));

			return;
		}

		if ($id <= 0 && !$this->app?->getIdentity()?->authorise('core.create', $this->option))
		{
			$this->setRedirect(Route::_('index.php?option=' . $this->option . '&view=' . $this->view_list, false));

			return;
		}

		parent::display($cachable, $urlparams);
	}
}
