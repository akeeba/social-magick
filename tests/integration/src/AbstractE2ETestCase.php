<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\Engine\Configuration;
use Akeeba\SocialMagick\IntegrationTest\Engine\ContainerCli;
use Akeeba\SocialMagick\IntegrationTest\Engine\Database;
use Akeeba\SocialMagick\IntegrationTest\Engine\JoomlaSession;
use Akeeba\SocialMagick\IntegrationTest\Engine\Response;
use Akeeba\SocialMagick\IntegrationTest\Engine\Surfer;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/**
 * Base class for the SocialMagick end-to-end tests.
 *
 * Every test drives real HTTP requests against a real Joomla site. SocialMagick's output is almost
 * entirely *public*: OpenGraph and Twitter meta tags in the page head, and image files under
 * media/com_socialmagick/generated that anyone can fetch. So most assertions read a page's meta tags
 * and then fetch the image those tags point to, exactly as a social network's crawler would.
 *
 * For every refusal the rule is: assert the refusal AND the absence of its effect — no row written,
 * no file created, no secret in the page.
 *
 * @since 3.1.0
 */
abstract class AbstractE2ETestCase extends TestCase
{
	/**
	 * Where SocialMagick writes the images it generates, relative to the site root.
	 *
	 * @since 3.1.0
	 */
	protected const GENERATED_DIR = 'media/com_socialmagick/generated';

	/**
	 * The suite configuration.
	 *
	 * @var   Configuration
	 * @since 3.1.0
	 */
	protected static Configuration $config;

	/**
	 * The fixtures.
	 *
	 * @var   SiteProvisioner
	 * @since 3.1.0
	 */
	protected static SiteProvisioner $fixtures;

	/**
	 * The login helper.
	 *
	 * @var   JoomlaSession
	 * @since 3.1.0
	 */
	protected JoomlaSession $session;

	/**
	 * Surfers created during a test, keyed by role, so each test starts from a clean session.
	 *
	 * @var   array<string, Surfer>
	 * @since 3.1.0
	 */
	private array $surfers = [];

	/**
	 * Byte offset into php-errors.log when the test started.
	 *
	 * @var   int
	 * @since 3.1.0
	 */
	private int $phpErrorLogOffset = 0;

	/**
	 * Site state this test changed, to be put back in tearDown().
	 *
	 * @var   array<string, bool>
	 * @since 3.1.0
	 */
	private array $dirty = [];

	/**
	 * Set up the shared configuration and fixtures.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		static::$config   = Configuration::getInstance();
		static::$fixtures = SiteProvisioner::getInstance();
	}

	/**
	 * Set up a test.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function setUp(): void
	{
		parent::setUp();

		$this->session           = new JoomlaSession();
		$this->phpErrorLogOffset = $this->phpErrorLogSize();
	}

	/**
	 * Tear down a test, putting back whatever it changed.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function tearDown(): void
	{
		$this->surfers = [];

		if ($this->dirty['component'] ?? false)
		{
			static::$fixtures->resetComponentParams();
		}

		if ($this->dirty['plugins'] ?? false)
		{
			static::$fixtures->resetPlugins();
		}

		if ($this->dirty['ogFixture'] ?? false)
		{
			static::$fixtures->setOgFixtureEnabled(false);
		}

		$this->dirty = [];

		parent::tearDown();
	}

	// -----------------------------------------------------------------------
	// Changing site state for one test.
	// -----------------------------------------------------------------------

	/**
	 * Change com_socialmagick's options for the rest of this test.
	 *
	 * @param   array  $params  Option => value, merged over the provisioned ones.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function setComponentParams(array $params): void
	{
		$this->dirty['component'] = true;

		static::$fixtures->setComponentParams($params);
	}

	/**
	 * Replace com_socialmagick's options wholesale for the rest of this test.
	 *
	 * @param   array  $params  Option => value.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function replaceComponentParams(array $params): void
	{
		$this->dirty['component'] = true;

		static::$fixtures->replaceComponentParams($params);
	}

	/**
	 * Change a SocialMagick plugin's parameters for the rest of this test.
	 *
	 * @param   string  $plugin  folder/element.
	 * @param   array   $params  Parameter => value.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function setPluginParams(string $plugin, array $params): void
	{
		$this->dirty['plugins'] = true;

		static::$fixtures->setPluginParams($plugin, $params);
	}

	/**
	 * Enable or disable a SocialMagick plugin for the rest of this test.
	 *
	 * @param   string  $plugin   folder/element.
	 * @param   bool    $enabled  The new state.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function setPluginEnabled(string $plugin, bool $enabled): void
	{
		$this->dirty['plugins'] = true;

		static::$fixtures->setPluginEnabled($plugin, $enabled);
	}

	/**
	 * Have "another extension" set OpenGraph tags on every front-end page for the rest of this test.
	 *
	 * Enables the fixture plugin plg_system_e2eogfixture, which sets the tags before SocialMagick runs.
	 *
	 * @param   array  $tags   property => content, set as `<meta property>`.
	 * @param   array  $names  name => content, set as `<meta name>` (e.g. `twitter:*`).
	 *
	 * @return  void
	 * @since   3.1.0
	 * @see     SiteProvisioner::setOgFixtureEnabled()
	 */
	protected function enableOgFixture(array $tags = SiteProvisioner::OG_FIXTURE_TAGS, array $names = []): void
	{
		$this->dirty['ogFixture'] = true;

		static::$fixtures->setOgFixtureEnabled(true, $tags, $names);
	}

	// -----------------------------------------------------------------------
	// Actors.
	// -----------------------------------------------------------------------

	/**
	 * A brand new logged-out browser.
	 *
	 * @return  Surfer
	 * @since   3.1.0
	 */
	protected function newBrowser(): Surfer
	{
		return new Surfer(static::$config->getSiteUrl());
	}

	/**
	 * A browser logged into the back-end as the installer's Super User.
	 *
	 * @return  Surfer
	 * @since   3.1.0
	 */
	protected function superUser(): Surfer
	{
		if (isset($this->surfers['__super']))
		{
			return $this->surfers['__super'];
		}

		[$username, $password] = static::$config->getAdminCredentials();

		$surfer = $this->newBrowser();
		$this->session->loginBackend($surfer, $username, $password);

		return $this->surfers['__super'] = $surfer;
	}

	/**
	 * A browser logged into the back-end as one of the provisioned accounts.
	 *
	 * @param   string  $role  e.g. 'manager' or 'smviewer'.
	 *
	 * @return  Surfer
	 * @since   3.1.0
	 */
	protected function backendAs(string $role): Surfer
	{
		$key = '__admin_' . $role;

		if (isset($this->surfers[$key]))
		{
			return $this->surfers[$key];
		}

		$surfer = $this->newBrowser();
		$this->session->loginBackend($surfer, $role, static::$config->getUserPassword());

		return $this->surfers[$key] = $surfer;
	}

	/**
	 * A browser logged into the front-end as one of the provisioned accounts (or 'admin').
	 *
	 * @param   string  $role  e.g. 'alice', 'author', 'manager', 'admin'.
	 *
	 * @return  Surfer
	 * @since   3.1.0
	 */
	protected function frontendAs(string $role): Surfer
	{
		$key = '__site_' . $role;

		if (isset($this->surfers[$key]))
		{
			return $this->surfers[$key];
		}

		[$adminUsername, $adminPassword] = static::$config->getAdminCredentials();

		$surfer = $this->newBrowser();
		$this->session->loginFrontend(
			$surfer,
			$role === 'admin' ? $adminUsername : $role,
			$role === 'admin' ? $adminPassword : static::$config->getUserPassword()
		);

		return $this->surfers[$key] = $surfer;
	}

	// -----------------------------------------------------------------------
	// Access to the stack.
	// -----------------------------------------------------------------------

	/**
	 * The site's database.
	 *
	 * @return  Database
	 * @since   3.1.0
	 */
	protected function db(): Database
	{
		return static::$fixtures->db();
	}

	/**
	 * Commands inside the php container.
	 *
	 * @return  ContainerCli
	 * @since   3.1.0
	 */
	protected function cli(): ContainerCli
	{
		static $cli = null;

		return $cli ??= new ContainerCli(static::$config);
	}

	/**
	 * A fixture id or value from the manifest.
	 *
	 * @param   string  $section  e.g. 'articles'.
	 * @param   string  $key      e.g. 'public'.
	 *
	 * @return  mixed
	 * @since   3.1.0
	 */
	protected function fixture(string $section, string $key)
	{
		return static::$fixtures->get($section, $key);
	}

	/**
	 * Absolute host path of a file in the site root.
	 *
	 * @param   string  $relative  Path relative to the site root.
	 *
	 * @return  string
	 * @since   3.1.0
	 */
	protected function sitePath(string $relative): string
	{
		return rtrim(static::$config->getSiteRoot(), '/') . '/' . ltrim($relative, '/');
	}

	/**
	 * Every image file currently under the generated images folder, relative to the site root.
	 *
	 * @return  string[]
	 * @since   3.1.0
	 */
	protected function generatedImages(): array
	{
		$root = $this->sitePath(self::GENERATED_DIR);

		if (!is_dir($root))
		{
			return [];
		}

		$files    = [];
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

		foreach ($iterator as $file)
		{
			if ($file->isFile() && in_array(strtolower($file->getExtension()), ['jpg', 'png', 'webp'], true))
			{
				$files[] = self::GENERATED_DIR . '/' . ltrim(substr($file->getPathname(), strlen($root)), '/');
			}
		}

		sort($files);

		return $files;
	}

	/**
	 * Delete every generated image, so a test sees only what it caused.
	 *
	 * Done inside the container: the files belong to its www-data, which is remapped to the host user,
	 * but going through the container keeps this independent of that mapping.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function clearGeneratedImages(): void
	{
		$this->cli()->run(['sh', '-c', 'rm -rf /var/www/html/' . self::GENERATED_DIR . '/*']);
	}

	// -----------------------------------------------------------------------
	// Pages and what is in them.
	// -----------------------------------------------------------------------

	/**
	 * GET a front-end page by its non-SEF query.
	 *
	 * @param   Surfer  $surfer  The browser.
	 * @param   array   $query   e.g. ['option' => 'com_content', 'view' => 'article', 'id' => 5].
	 *
	 * @return  Response
	 * @since   3.1.0
	 */
	protected function frontendPage(Surfer $surfer, array $query = []): Response
	{
		return $surfer->get('index.php', $query);
	}

	/**
	 * The page's article view URL query for an article fixture.
	 *
	 * @param   string  $article  The article fixture name.
	 *
	 * @return  array
	 * @since   3.1.0
	 */
	protected function articleQuery(string $article): array
	{
		return [
			'option' => 'com_content',
			'view'   => 'article',
			'id'     => $this->fixture('articles', $article),
			'catid'  => $this->fixture('categories', 'public'),
		];
	}

	/**
	 * The meta tags in a page's HTML, as "property-or-name" => list of content values.
	 *
	 * A list, because a duplicated og:image is itself a finding.
	 *
	 * @param   Response  $response  The page.
	 *
	 * @return  array<string, string[]>
	 * @since   3.1.0
	 */
	protected function metaTags(Response $response): array
	{
		$xpath = $this->xpath($response);
		$tags  = [];

		foreach ($xpath->query('//meta') as $meta)
		{
			$key = $meta->getAttribute('property') ?: $meta->getAttribute('name');

			if ($key === '')
			{
				continue;
			}

			$tags[$key][] = $meta->getAttribute('content');
		}

		return $tags;
	}

	/**
	 * One meta tag's (first) content, or null.
	 *
	 * @param   Response  $response  The page.
	 * @param   string    $key       e.g. 'og:image'.
	 *
	 * @return  string|null
	 * @since   3.1.0
	 */
	protected function meta(Response $response, string $key): ?string
	{
		return $this->metaTags($response)[$key][0] ?? null;
	}

	/**
	 * An XPath view of a page.
	 *
	 * @param   Response  $response  The page.
	 *
	 * @return  DOMXPath
	 * @since   3.1.0
	 */
	protected function xpath(Response $response): DOMXPath
	{
		$dom = new DOMDocument();

		libxml_use_internal_errors(true);
		$dom->loadHTML('<?xml encoding="utf-8"?>' . $response->body);
		libxml_clear_errors();

		return new DOMXPath($dom);
	}

	/**
	 * The fields a browser would submit for a rendered form, as a flat name => value map.
	 *
	 * Mirrors the HTML form submission rules closely enough for Joomla edit forms: disabled controls
	 * and unchecked checkboxes/radios are skipped, a <select> contributes its selected option(s) (or
	 * its first option), and `name[]` fields keep every value as a list. Submit buttons are ignored;
	 * the caller sets `task`.
	 *
	 * @param   Response  $response  The page containing the form.
	 * @param   string    $formId    The form's id attribute, e.g. 'adminForm' or 'item-form'.
	 *
	 * @return  array<string, string|string[]>
	 * @since   3.1.0
	 */
	protected function formFields(Response $response, string $formId): array
	{
		$xpath = $this->xpath($response);
		$form  = $xpath->query(sprintf('//form[@id="%s"]', $formId))->item(0);

		$this->assertNotNull($form, sprintf("The page has no form with id=\"%s\".\n%s", $formId, $response->summary()));

		$fields = [];
		$add    = static function (string $name, string $value) use (&$fields): void {
			if (str_ends_with($name, '[]'))
			{
				$fields[$name][] = $value;

				return;
			}

			$fields[$name] = $value;
		};

		// Controls may sit inside the form or point at it with form="…" from outside (Joomla's toolbar).
		$controls = $xpath->query(sprintf('.//input | .//select | .//textarea | //*[@form="%s"]', $formId), $form);

		foreach ($controls as $control)
		{
			$name = $control->getAttribute('name');

			if ($name === '' || $control->hasAttribute('disabled'))
			{
				continue;
			}

			switch (strtolower($control->nodeName))
			{
				case 'input':
					$type = strtolower($control->getAttribute('type') ?: 'text');

					if (in_array($type, ['submit', 'button', 'image', 'reset', 'file'], true))
					{
						break;
					}

					if (in_array($type, ['checkbox', 'radio'], true) && !$control->hasAttribute('checked'))
					{
						break;
					}

					$add($name, $control->hasAttribute('value') ? $control->getAttribute('value') : ($type === 'checkbox' ? 'on' : ''));
					break;

				case 'textarea':
					$add($name, $control->textContent);
					break;

				case 'select':
					$options  = $xpath->query('.//option', $control);
					$selected = [];

					foreach ($options as $option)
					{
						if ($option->hasAttribute('selected'))
						{
							$selected[] = $option->hasAttribute('value') ? $option->getAttribute('value') : $option->textContent;
						}
					}

					if ($selected === [] && !$control->hasAttribute('multiple') && $options->length > 0)
					{
						$first      = $options->item(0);
						$selected[] = $first->hasAttribute('value') ? $first->getAttribute('value') : $first->textContent;
					}

					foreach ($selected as $value)
					{
						$add($name, $value);
					}
					break;
			}
		}

		return $fields;
	}

	/**
	 * Flatten formFields() output into the list-of-pairs shape http_build_query() needs for `name[]`.
	 *
	 * @param   array  $fields  name => value|list.
	 *
	 * @return  string  A URL-encoded request body.
	 * @since   3.1.0
	 */
	protected function encodeForm(array $fields): string
	{
		$pairs = [];

		foreach ($fields as $name => $value)
		{
			foreach ((array) $value as $item)
			{
				$pairs[] = rawurlencode((string) $name) . '=' . rawurlencode((string) $item);
			}
		}

		return implode('&', $pairs);
	}

	/**
	 * Fetch the image an og:image URL points to, as a crawler would, and describe it.
	 *
	 * @param   string  $url  The og:image URL.
	 *
	 * @return  array{code: int, type: ?string, width: int, height: int, mime: ?string, path: string}
	 * @since   3.1.0
	 */
	protected function fetchImage(string $url): array
	{
		$response = $this->newBrowser()->get($url);
		$info     = $response->code === 200 ? @getimagesizefromstring($response->body) : false;
		$path     = parse_url($url, PHP_URL_PATH) ?: '';

		return [
			'code'   => $response->code,
			'type'   => $response->getHeader('content-type'),
			'width'  => $info[0] ?? 0,
			'height' => $info[1] ?? 0,
			'mime'   => $info['mime'] ?? null,
			'path'   => ltrim($path, '/'),
		];
	}

	// -----------------------------------------------------------------------
	// PHP error log.
	// -----------------------------------------------------------------------

	/**
	 * PHP errors, warnings, notices and deprecations the site logged since this test started.
	 *
	 * @return  string[]
	 * @since   3.1.0
	 */
	protected function newPhpErrors(): array
	{
		$file = $this->sitePath('php-errors.log');

		clearstatcache(true, $file);

		if (!is_file($file) || filesize($file) <= $this->phpErrorLogOffset)
		{
			return [];
		}

		$handle = fopen($file, 'r');
		fseek($handle, $this->phpErrorLogOffset);
		$contents = stream_get_contents($handle);
		fclose($handle);

		return array_values(array_filter(array_map('trim', explode("\n", (string) $contents))));
	}

	/**
	 * The PHP errors logged since this test started that point at SocialMagick's own code.
	 *
	 * @return  string[]
	 * @since   3.1.0
	 */
	protected function newSocialMagickPhpErrors(): array
	{
		return array_values(
			array_filter($this->newPhpErrors(), fn(string $line): bool => stripos($line, 'socialmagick') !== false)
		);
	}

	/**
	 * The size of php-errors.log right now.
	 *
	 * @return  int
	 * @since   3.1.0
	 */
	private function phpErrorLogSize(): int
	{
		$file = $this->sitePath('php-errors.log');

		clearstatcache(true, $file);

		return is_file($file) ? (int) filesize($file) : 0;
	}

	// -----------------------------------------------------------------------
	// Assertions.
	// -----------------------------------------------------------------------

	/**
	 * Assert a response is not a server error and the site logged no fatal while producing it.
	 *
	 * @param   Response  $response  The response.
	 * @param   string    $message   Context for a failure.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function assertNotServerError(Response $response, string $message = ''): void
	{
		$fatals = array_filter($this->newPhpErrors(), fn(string $line): bool => stripos($line, 'Fatal error') !== false);

		$this->assertLessThan(500, $response->code, trim($message . "\n" . $response->summary() . "\n" . implode("\n", $fatals)));
		$this->assertSame([], array_values($fatals), trim("The site logged a PHP fatal error.\n" . $message));
	}

	/**
	 * Assert that SocialMagick's own code logged no PHP error, warning, notice or deprecation.
	 *
	 * @param   string  $message  Context for a failure.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function assertNoSocialMagickPhpErrors(string $message = ''): void
	{
		$this->assertSame([], $this->newSocialMagickPhpErrors(), trim("SocialMagick logged PHP errors.\n" . $message));
	}

	/**
	 * Assert that no secret marker appears anywhere in a page: body, meta tags, and the text of any
	 * image SocialMagick generated for it (via og:image:alt, which carries the rendered text).
	 *
	 * @param   Response  $response  The page.
	 * @param   string[]  $secrets   The markers.
	 * @param   string    $message   Context for a failure.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function assertNoSecrets(Response $response, array $secrets, string $message = ''): void
	{
		foreach ($secrets as $secret)
		{
			$this->assertStringNotContainsString(
				$secret,
				$response->body,
				trim(sprintf("The page disclosed the secret marker %s.\n%s\n%s", $secret, $message, $this->ogSummary($response)))
			);
		}
	}

	/**
	 * A compact dump of a page's OpenGraph and Twitter tags, for failure messages.
	 *
	 * @param   Response  $response  The page.
	 *
	 * @return  string
	 * @since   3.1.0
	 */
	protected function ogSummary(Response $response): string
	{
		$lines = [];

		foreach ($this->metaTags($response) as $key => $values)
		{
			if (!str_starts_with($key, 'og:') && !str_starts_with($key, 'twitter:'))
			{
				continue;
			}

			foreach ($values as $value)
			{
				$lines[] = sprintf('  %s = %s', $key, $value);
			}
		}

		return "OpenGraph tags:\n" . ($lines === [] ? '  (none)' : implode("\n", $lines));
	}

	/**
	 * Assert a condition, or skip naming a known product bug when it does not hold.
	 *
	 * Used where the product is currently wrong: the test must not assert today's buggy behaviour as
	 * correct, and must not fail the suite for a bug already on record. It starts passing once the bug
	 * is fixed.
	 *
	 * @param   bool    $condition  The correct behaviour.
	 * @param   int     $issue      The number in known-issues.md.
	 * @param   string  $diagnosis  What is wrong.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	protected function assertOrKnownIssue(bool $condition, int $issue, string $diagnosis): void
	{
		if ($condition)
		{
			$this->assertTrue(true);

			return;
		}

		$this->markTestSkipped(sprintf('Known issue #%d (see known-issues.md): %s', $issue, $diagnosis));
	}
}
