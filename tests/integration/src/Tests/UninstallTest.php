<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;
use RuntimeException;

/**
 * Uninstalling the package, then putting it back.
 *
 * Done through Joomla's own console (`extension:remove`), exactly like an administrator would. The
 * package is reinstalled from the same release ZIP run.sh installed and the fixtures are provisioned
 * again afterwards, so the rest of the suite is unaffected whatever order PHPUnit runs the classes in.
 *
 * @since 3.1.0
 */
class UninstallTest extends AbstractE2ETestCase
{
	public function testUninstallingThePackageRemovesEverything(): void
	{
		$packageId = (int) $this->db()->value("SELECT extension_id FROM #__extensions WHERE type = 'package' AND element = 'pkg_socialmagick'");

		$this->assertGreaterThan(0, $packageId, 'pkg_socialmagick is not installed.');

		$postInstallMessages = "SELECT COUNT(*) FROM #__postinstall_messages WHERE language_extension = 'com_socialmagick'";

		$this->assertGreaterThan(0, (int) $this->db()->value($postInstallMessages), 'No post-installation message to clean up.');

		try
		{
			[$exitCode, $output] = $this->cli()->joomla(['extension:remove', (string) $packageId, '-n']);

			$this->assertSame(0, $exitCode, $output);

			$left = $this->db()->column(
				"SELECT CONCAT(type, ':', folder, ':', element) FROM #__extensions
				 WHERE element IN ('pkg_socialmagick', 'com_socialmagick')
				    OR (type = 'plugin' AND (element = 'socialmagick' OR folder = 'socialmagick'))"
			);

			$this->assertSame([], $left, 'Extensions were left behind.');
			$this->assertDirectoryDoesNotExist($this->sitePath('administrator/components/com_socialmagick'));

			$this->assertSame(0, (int) $this->db()->value($postInstallMessages), 'Post-installation messages were left behind.');

			$table = $this->db()->value(
				'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
				[static::$config->getDbPrefix() . 'socialmagick_templates']
			);

			$this->assertOrKnownIssue(
				(int) $table === 0,
				9,
				'Uninstalling leaves #__socialmagick_templates behind: component/socialmagick.xml\'s <uninstall> runs install.mysql.utf8.sql '
				. '(CREATE TABLE IF NOT EXISTS …) instead of uninstall.mysql.utf8.sql.'
			);
		}
		finally
		{
			$this->reinstall();
		}
	}

	/**
	 * Put the package back exactly as run.sh installed it, then re-provision.
	 *
	 * @return  void
	 */
	private function reinstall(): void
	{
		// Clean up after an uninstall that left the table, so the reinstall starts from the state a
		// working uninstall would have produced.
		$this->db()->query(sprintf('DROP TABLE IF EXISTS `%ssocialmagick_templates`', static::$config->getDbPrefix()));

		$packages = glob(\dirname(__DIR__, 4) . '/release/pkg_socialmagick-*.zip') ?: [];

		usort($packages, fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));

		if ($packages === [])
		{
			throw new RuntimeException('No pkg_socialmagick-*.zip in release/ to reinstall from.');
		}

		$target = $this->sitePath('e2e-reinstall-package.zip');

		copy($packages[0], $target);

		try
		{
			$this->cli()->joomlaOrFail(['extension:install', '--path=/var/www/html/e2e-reinstall-package.zip']);
		}
		finally
		{
			@unlink($target);
		}

		static::$fixtures->provision();
	}
}
