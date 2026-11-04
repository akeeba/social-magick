<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var  \Akeeba\Component\SocialMagick\Administrator\View\Templates\HtmlView $this */

$returnUrl = base64_encode('index.php?option=com_socialmagick&view=' . $this->getName());

?>

<?php if(!$this->pluginExists): ?>
	<div class="alert alert-danger small">
		<span class="fa fa-circle-exclamation" aria-hidden="true"></span>
		<?=Text::_('COM_SOCIALMAGICK_COMMON_ERR_PLUGIN_NOT_EXIST'); ?>
	</div>
<?php elseif(!$this->pluginActive): ?>
	<div class="alert alert-danger small">
		<p>
			<span class="fa fa-circle-exclamation" aria-hidden="true"></span>
			<?=Text::_('COM_SOCIALMAGICK_COMMON_ERR_PLUGIN_INACTIVE'); ?>
		</p>
	</div>
<?php endif; ?>

<?php if (!$this->isConfigured): ?>
	<div class="alert alert-warning" id="socialMagickNotConfigured">
		<h3 class="alert-heading">
			<span class="fa fa-moon" aria-hidden="true"></span>
			<?= Text::_('COM_SOCIALMAGICK_POSTINSTALL_CONFIGURE_TITLE'); ?>
		</h3>
		<p><?= Text::_('COM_SOCIALMAGICK_POSTINSTALL_CONFIGURE_DESCRIPTION'); ?></p>
		<?php if ($this->canConfigure): ?>
			<a class="btn btn-primary"
			   href="<?= Route::_('index.php?option=com_config&view=component&component=com_socialmagick&return=' . urlencode($returnUrl)); ?>">
				<span class="fa fa-cog" aria-hidden="true"></span>
				<?= Text::_('COM_SOCIALMAGICK_POSTINSTALL_CONFIGURE_ACTION'); ?>
			</a>
		<?php endif; ?>
	</div>
<?php endif; ?>
