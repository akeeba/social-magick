<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Akeeba\Component\SocialMagick\Administrator\Helper\VersionLimits;
use Akeeba\Plugin\SocialMagick\ContactCategories\Extension\ContactCategories;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;

return new class implements ServiceProviderInterface {
	public function register(Container $container)
	{
		// Only register the plugin in compatible environments
		if (!class_exists(VersionLimits::class) || !VersionLimits::isCompatible())
		{
			return;
		}

		// SocialMagick plugins cannot work without the SocialMagick component installed and enabled.
		if (!ComponentHelper::getComponent('com_socialmagick', true)->enabled)
		{
			return;
		}

		$container->set(
			PluginInterface::class,
			function (Container $container) {
				$config     = (array) PluginHelper::getPlugin('socialmagick', 'contactcategories');
				$dispatcher = $container->get(DispatcherInterface::class);
				$plugin     = version_compare(JVERSION, '5.4.0', 'gt')
					? new ContactCategories($config)
					: new ContactCategories($dispatcher, $config);

				$plugin->setApplication(Factory::getApplication());
				$plugin->setDatabase($container->get(DatabaseInterface::class));

				return $plugin;
			}
		);
	}
};
