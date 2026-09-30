<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;
use Akeeba\SocialMagick\IntegrationTest\SiteProvisioner;

/**
 * Proves the harness itself before anything else relies on it.
 *
 * A leak test that passes because the "secret" article was never actually hidden from guests, or an
 * ACL test that passes because the fixture granted the wrong thing, is worse than no test. These pin
 * what every other test takes for granted.
 *
 * @since 3.1.0
 */
class HarnessTest extends AbstractE2ETestCase
{
	public function testTheComponentAndEveryPluginAreInstalledAndEnabled(): void
	{
		$this->assertSame(
			1,
			(int) $this->db()->value("SELECT enabled FROM #__extensions WHERE type = 'component' AND element = 'com_socialmagick'"),
			'com_socialmagick is not installed and enabled.'
		);

		foreach (SiteProvisioner::PLUGINS as $plugin)
		{
			[$folder, $element] = explode('/', $plugin);

			$this->assertSame(
				1,
				(int) $this->db()->value(
					"SELECT enabled FROM #__extensions WHERE type = 'plugin' AND folder = ? AND element = ?",
					[$folder, $element]
				),
				sprintf('plg_%s_%s is not installed and enabled.', $folder, $element)
			);
		}
	}

	public function testTheProvisionedJoomlaVersionIsTheOneConfigured(): void
	{
		$identity = $this->session->probeIdentity($this->newBrowser());

		$this->assertIsArray($identity, 'The identity probe did not answer.');
		$this->assertSame(static::$config->getJoomlaVersion(), $identity['joomla']);
	}

	public function testBothImageRenderersAreAvailableInThePhpContainer(): void
	{
		[$exitCode, $output] = $this->cli()->run([
			'php', '-r',
			'echo json_encode(["imagick" => class_exists("Imagick"), "gd" => function_exists("imagettftext"), "php" => PHP_VERSION]);',
		]);

		$this->assertSame(0, $exitCode, $output);

		$info = json_decode($output, true);

		$this->assertTrue($info['imagick'] ?? false, 'Imagick is missing; the Imagick renderer would go untested.');
		$this->assertTrue($info['gd'] ?? false, 'GD with FreeType is missing; the GD renderer would go untested.');
		$this->assertStringStartsWith(static::$config->getPhpVersion() . '.', $info['php']);
	}

	public function testTheProbeSeesAGuestAndAPasswordLogin(): void
	{
		$this->assertNull($this->session->getCurrentUsername($this->newBrowser()));
		$this->assertSame('alice', $this->session->getCurrentUsername($this->frontendAs('alice')));
	}

	public function testTheViewerHoldsCoreManageOnSocialMagickAndNothingElse(): void
	{
		$actions  = ['core.manage', 'core.create', 'core.edit', 'core.delete', 'core.edit.state', 'core.admin', 'core.options'];
		$identity = $this->session->probeIdentity($this->frontendAs('smviewer'), ['com_socialmagick'], $actions);

		$this->assertIsArray($identity);

		$granted = array_keys(array_filter($identity['authorise']['com_socialmagick']));

		$this->assertSame(['core.manage'], $granted, 'The SocialMagick Viewer fixture grants the wrong actions.');
		$this->assertTrue($this->session->isLoggedInBackend($this->backendAs('smviewer')));
	}

	public function testTheManagerCanUseTheBackendButNotSocialMagick(): void
	{
		$identity = $this->session->probeIdentity(
			$this->frontendAs('manager'), ['com_content', 'com_socialmagick'], ['core.manage', 'core.admin']
		);

		// Stock Joomla: Manager's rights are granted per component, and nothing grants any on
		// com_socialmagick. That makes the Manager the "back-end user who must be kept out" fixture.
		$this->assertTrue($identity['authorise']['com_content']['core.manage']);
		$this->assertFalse($identity['authorise']['com_socialmagick']['core.manage']);
		$this->assertFalse($identity['authorise']['com_socialmagick']['core.admin']);
		$this->assertTrue($this->session->isLoggedInBackend($this->backendAs('manager')));
	}

	public function testComContentItselfHidesEverySecretFixtureFromAGuest(): void
	{
		// The public article is reachable…
		$public = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$this->assertSame(200, $public->code, $public->summary());
		$this->assertStringContainsString('E2E Public Article', $public->body);

		// …and com_content refuses every secret one outright. The leak tests only mean something if
		// this holds: SocialMagick must not reveal what com_content itself would not show.
		foreach (['unpublished', 'registered', 'hiddencat'] as $article)
		{
			$response = $this->frontendPage($this->newBrowser(), $this->articleQuery($article));

			$this->assertGreaterThanOrEqual(400, $response->code, sprintf('The %s article is visible to a guest.', $article));
		}
	}

	public function testTheArticleImageFixtureExists(): void
	{
		$this->assertFileExists($this->sitePath($this->fixture('images', 'articleFull')));
	}
}
