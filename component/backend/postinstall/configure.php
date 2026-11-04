<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Post-installation message: SocialMagick does nothing on the front-end until its Options are saved.
 *
 * Registered by UpgradeModel::addPostInstallationMessages(). It is an "action" message whose action
 * opens the Options, because core's "link" type cannot be registered: MessagesModel::
 * addPostInstallationMessage() strips the `link` option as an unknown key, then requires it.
 */

defined('_JEXEC') || die;

use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\SiteDefaults;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;

/**
 * Show the message while com_socialmagick's Options have never been saved.
 *
 * @return  bool
 * @since   3.1.0
 */
function com_socialmagick_postinstall_configure_condition(): bool
{
	try
	{
		return !SiteDefaults::isConfigured(ComponentHelper::getParams('com_socialmagick'));
	}
	catch (Throwable)
	{
		return false;
	}
}

/**
 * Open com_socialmagick's Options.
 *
 * @return  void
 * @since   3.1.0
 */
function com_socialmagick_postinstall_configure_action(): void
{
	Factory::getApplication()->redirect(
		Route::_('index.php?option=com_config&view=component&component=com_socialmagick', false)
	);
}
