<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;

/**
 * The system plugin must never take a visitor's page down, but must not hide a failure from the site owner either.
 *
 * When the OpenGraph pipeline throws, the visitor gets their page without SocialMagick's additions, and the
 * reason lands in administrator/logs/socialmagick.log.php.
 *
 * The failure is provoked by putting a plain file where the generated images folder should be: the image
 * generator can neither use nor create it.
 *
 * @since 3.1.0
 */
class FailSilentLoggingTest extends AbstractE2ETestCase
{
	private const LOG = 'administrator/logs/socialmagick.log.php';

	private const GENERATED = '/var/www/html/' . self::GENERATED_DIR;

	protected function tearDown(): void
	{
		// Remove the obstacle; the folder is created again on demand.
		$this->cli()->run(['rm', '-rf', self::GENERATED]);

		parent::tearDown();
	}

	public function testAFailureInTheOpenGraphPipelineIsLoggedAndTheVisitorStillGetsThePage(): void
	{
		@unlink($this->sitePath(self::LOG));
		$this->cli()->run(['rm', '-rf', self::GENERATED]);
		$this->cli()->run(['touch', self::GENERATED]);

		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$this->assertSame(200, $page->code, 'The visitor did not get the page. ' . $page->summary());
		$this->assertStringContainsString('<title>', $page->body);
		$this->assertNull($this->meta($page, 'og:image'), 'Setup: the failure was not provoked, so the log assertion below proves nothing.');

		$log = is_file($this->sitePath(self::LOG)) ? (string) file_get_contents($this->sitePath(self::LOG)) : '';

		$this->assertStringContainsString('com_socialmagick', $log, 'The swallowed failure was not logged.');
		$this->assertStringContainsString('WARNING', $log);
	}

	public function testAHealthyPageLogsNothing(): void
	{
		@unlink($this->sitePath(self::LOG));

		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$this->assertNotEmpty($this->meta($page, 'og:image'), $this->ogSummary($page));
		$this->assertFileDoesNotExist($this->sitePath(self::LOG), 'A healthy request logged a failure.');
	}
}
