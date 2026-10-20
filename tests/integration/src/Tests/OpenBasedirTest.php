<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;
use Akeeba\SocialMagick\IntegrationTest\Concerns\GeneratedFolderScenarios;

/**
 * SocialMagick on a PHP with open_basedir set, as on cPanel shared hosting.
 *
 * Joomla's Folder::create() refuses any relative path under open_basedir, so a relative path that merely
 * creates a stray folder on a regular PHP is a fatal error here: a 500 on the front-end, a failed save in the
 * back-end.
 *
 * The docker stack has a second PHP-FPM service, php-open-basedir, identical to php but for that INI setting.
 * Apache sends every request to php. Each test here drops an .htaccess into the site root which hands
 * *.php to php-open-basedir instead, and tearDown() removes it again — pass or fail — so no other test ever
 * sees the restricted PHP. If a run is killed before tearDown(), the next run starts from a freshly
 * provisioned site, so a stale .htaccess cannot leak.
 *
 * @since 3.1.0
 */
class OpenBasedirTest extends AbstractE2ETestCase
{
	use GeneratedFolderScenarios;

	private const PROBE = 'e2e-open-basedir-probe.php';

	/** Content of an .htaccess that existed before the test, or null if there was none. */
	private ?string $originalHtaccess = null;

	protected function setUp(): void
	{
		parent::setUp();

		$htaccess = $this->sitePath('.htaccess');

		$this->originalHtaccess = is_file($htaccess) ? file_get_contents($htaccess) : null;

		// The FilesMatch must be repeated: the vhost's own FilesMatch would otherwise win over a bare
		// SetHandler, because <Files> sections are merged after .htaccess directives.
		$rules = <<< 'HTACCESS'
# Written by OpenBasedirTest; removed in tearDown().
<FilesMatch \.php$>
    SetHandler "proxy:fcgi://php-open-basedir:9000"
</FilesMatch>

HTACCESS;

		file_put_contents($htaccess, $rules . ($this->originalHtaccess ?? ''));
		file_put_contents($this->sitePath(self::PROBE), '<?php header("Content-Type: text/plain"); echo (string) ini_get("open_basedir");');
	}

	protected function tearDown(): void
	{
		@unlink($this->sitePath(self::PROBE));

		if ($this->originalHtaccess === null)
		{
			@unlink($this->sitePath('.htaccess'));
		}
		else
		{
			file_put_contents($this->sitePath('.htaccess'), $this->originalHtaccess);
		}

		parent::tearDown();
	}

	public function testThePhpHandlingTheRequestsHasOpenBasedirSet(): void
	{
		$response = $this->newBrowser()->get(self::PROBE);

		$this->assertSame(200, $response->code, $response->summary());
		$this->assertStringContainsString(
			'/var/www/html',
			$response->body,
			'The .htaccess did not route PHP requests to the php-open-basedir service.'
		);
	}

	public function testABackendSaveCreatesTheGeneratedFolderAtTheSiteRootOnly(): void
	{
		$this->assertBackendSaveCreatesTheGeneratedFolderAtTheSiteRootOnly();
	}

	public function testAFrontendPageCreatesTheGeneratedFolder(): void
	{
		$this->assertFrontendPageCreatesTheGeneratedFolder();
	}
}
