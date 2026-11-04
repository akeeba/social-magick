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
use RuntimeException;

/**
 * Creates, reads back and resets the SocialMagick fixtures on the provisioned site.
 *
 * Host-side façade. The work itself happens inside the php container, in assets/e2e-provision.php,
 * because categories, articles, user groups and the asset tree are nested sets that Joomla's own
 * Table classes keep right and hand-written SQL would not — see that file's header for the content
 * and user matrix it builds, and why each fixture exists.
 *
 * What this class adds is the part the tests touch: run the provisioner, hand out ids by name, and
 * put the SocialMagick options back after a test changed them. Option changes are direct database
 * writes — they are setup, not behaviour under test.
 *
 * @since 3.1.0
 */
class SiteProvisioner
{
	/**
	 * Filename of the provisioning script inside the site root.
	 *
	 * @since 3.1.0
	 */
	private const SCRIPT = 'e2e-provision.php';

	/**
	 * Filename of the manifest the provisioning script writes.
	 *
	 * @since 3.1.0
	 */
	private const MANIFEST = 'e2e-manifest.json';

	/**
	 * The OpenGraph fixture plugin's source folder under assets/. Provisioning copies it to the site's tmp/
	 * folder, and e2e-provision.php installs it from there.
	 *
	 * @since 3.1.0
	 */
	private const OG_FIXTURE_SOURCE = 'plg_system_e2eogfixture';

	/**
	 * The OpenGraph tags the fixture plugin sets by default: what a template or an SEO extension would set.
	 *
	 * @since 3.1.0
	 */
	public const OG_FIXTURE_TAGS = [
		'og:image' => 'https://seo-extension.example.com/images/chosen-by-the-seo-extension.png',
		'og:title' => 'Title chosen by the SEO extension',
	];

	/**
	 * The SocialMagick plugins the package installs, as folder/element.
	 *
	 * @since 3.1.0
	 */
	public const PLUGINS = [
		'system/socialmagick',
		'task/socialmagick',
		'socialmagick/articles',
		'socialmagick/categories',
		'socialmagick/menus',
		'socialmagick/contacts',
		'socialmagick/contactcategories',
	];

	/**
	 * The suite configuration.
	 *
	 * @var   Configuration
	 * @since 3.1.0
	 */
	private Configuration $config;

	/**
	 * Runs commands inside the site's php container.
	 *
	 * @var   ContainerCli
	 * @since 3.1.0
	 */
	private ContainerCli $cli;

	/**
	 * The manifest of everything the provisioner created.
	 *
	 * @var   array|null
	 * @since 3.1.0
	 */
	private ?array $manifest = null;

	/**
	 * The site database.
	 *
	 * @var   Database|null
	 * @since 3.1.0
	 */
	private ?Database $db = null;

	/**
	 * Shared instance.
	 *
	 * @var   self|null
	 * @since 3.1.0
	 */
	private static ?self $instance = null;

	/**
	 * Constructor.
	 *
	 * @param   Configuration|null  $config  The suite configuration.
	 *
	 * @since   3.1.0
	 */
	public function __construct(?Configuration $config = null)
	{
		$this->config = $config ?? Configuration::getInstance();
		$this->cli    = new ContainerCli($this->config);
	}

	/**
	 * The shared instance, so a whole PHPUnit run provisions once by default.
	 *
	 * @return  self
	 * @since   3.1.0
	 */
	public static function getInstance(): self
	{
		return self::$instance ??= new self();
	}

	/**
	 * Run the provisioner, creating the fixtures from scratch. Re-running is a reset.
	 *
	 * @return  array  The manifest.
	 * @since   3.1.0
	 */
	public function provision(): array
	{
		$source = \dirname(__DIR__) . '/assets/' . self::SCRIPT;
		$target = $this->siteRoot() . '/' . self::SCRIPT;

		if (!copy($source, $target))
		{
			throw new RuntimeException(sprintf('Could not copy %s to %s.', $source, $target));
		}

		$fixturePlugin = $this->siteRoot() . '/tmp/' . self::OG_FIXTURE_SOURCE;

		$this->copyTree(\dirname(__DIR__) . '/assets/' . self::OG_FIXTURE_SOURCE, $fixturePlugin);

		[$exitCode, $output] = $this->cli->run(['php', self::SCRIPT, $this->config->getUserPassword()]);

		$this->removeTree($fixturePlugin);

		if ($exitCode !== 0)
		{
			throw new RuntimeException(sprintf("Fixture provisioning failed (exit %d):\n%s", $exitCode, $output));
		}

		SiteProbe::deploy($this->config);

		$this->manifest = null;

		return $this->getManifest();
	}

	/**
	 * The manifest of the last provisioning run, provisioning first when there is none.
	 *
	 * @return  array
	 * @since   3.1.0
	 */
	public function getManifest(): array
	{
		if ($this->manifest !== null)
		{
			return $this->manifest;
		}

		$file = $this->siteRoot() . '/' . self::MANIFEST;

		if (!is_file($file))
		{
			return $this->provision();
		}

		$data = json_decode((string) file_get_contents($file), true);

		if (!is_array($data))
		{
			throw new RuntimeException(sprintf('The fixture manifest %s is not valid JSON.', $file));
		}

		return $this->manifest = $data;
	}

	/**
	 * Look up a fixture id (or value) by section and name, failing loudly on a typo.
	 *
	 * @param   string  $section  e.g. 'users', 'articles', 'categories', 'contacts', 'secrets'.
	 * @param   string  $key      e.g. 'unpublished'.
	 *
	 * @return  mixed
	 * @since   3.1.0
	 */
	public function get(string $section, string $key)
	{
		$manifest = $this->getManifest();

		if (!isset($manifest[$section]) || !array_key_exists($key, $manifest[$section]))
		{
			throw new RuntimeException(
				sprintf(
					'The fixture manifest has no %s entry named "%s". Known: %s',
					$section,
					$key,
					implode(', ', array_keys($manifest[$section] ?? [])) ?: '(none)'
				)
			);
		}

		return $manifest[$section][$key];
	}

	/**
	 * Merge options over com_socialmagick's current ones.
	 *
	 * @param   array  $params  Option => value.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	public function setComponentParams(array $params): void
	{
		$this->writeExtensionParams(
			"type = 'component' AND element = 'com_socialmagick'",
			array_merge($this->readExtensionParams("type = 'component' AND element = 'com_socialmagick'"), $params)
		);
	}

	/**
	 * Replace com_socialmagick's options wholesale, e.g. with an empty set.
	 *
	 * @param   array  $params  Option => value.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	public function replaceComponentParams(array $params): void
	{
		$this->writeExtensionParams("type = 'component' AND element = 'com_socialmagick'", $params);
	}

	/**
	 * Put com_socialmagick's options back to the provisioned ones.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	public function resetComponentParams(): void
	{
		$this->replaceComponentParams($this->getManifest()['component']);
	}

	/**
	 * Merge parameters over a SocialMagick plugin's current ones.
	 *
	 * @param   string  $plugin  folder/element, e.g. 'socialmagick/articles'.
	 * @param   array   $params  Parameter => value.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	public function setPluginParams(string $plugin, array $params): void
	{
		$where = $this->pluginWhere($plugin);

		$this->writeExtensionParams($where, array_merge($this->readExtensionParams($where), $params));
	}

	/**
	 * Enable or disable a SocialMagick plugin.
	 *
	 * @param   string  $plugin   folder/element.
	 * @param   bool    $enabled  The new state.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	public function setPluginEnabled(string $plugin, bool $enabled): void
	{
		$this->db()->query(
			sprintf('UPDATE #__extensions SET enabled = ? WHERE %s', $this->pluginWhere($plugin)),
			[$enabled ? 1 : 0]
		);
	}

	/**
	 * Put every SocialMagick plugin back to enabled with the provisioned parameters.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	public function resetPlugins(): void
	{
		foreach (self::PLUGINS as $plugin)
		{
			$params = str_starts_with($plugin, 'socialmagick/') ? $this->getManifest()['plugin'] : [];

			$this->writeExtensionParams($this->pluginWhere($plugin), $params);
			$this->setPluginEnabled($plugin, true);
		}
	}

	/**
	 * Enable or disable the OpenGraph fixture plugin (plg_system_e2eogfixture).
	 *
	 * It stands in for a template or an SEO extension: while enabled, it sets the given OpenGraph tags on every
	 * front-end HTML page before SocialMagick's system plugin runs. It is not one of self::PLUGINS, so
	 * resetPlugins() leaves it alone; provisioning installs it disabled.
	 *
	 * @param   bool   $enabled  The new state.
	 * @param   array  $tags     property => content, set as `<meta property>`. Defaults to self::OG_FIXTURE_TAGS.
	 * @param   array  $names    name => content, set as `<meta name>` (e.g. `twitter:*`). None by default.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	public function setOgFixtureEnabled(bool $enabled, array $tags = self::OG_FIXTURE_TAGS, array $names = []): void
	{
		$params = [
			'tags'  => $enabled && $tags !== [] ? $tags : new \stdClass(),
			'names' => $enabled && $names !== [] ? $names : new \stdClass(),
		];

		$this->db()->query(
			"UPDATE #__extensions SET enabled = ?, params = ? WHERE type = 'plugin' AND folder = 'system' AND element = 'e2eogfixture'",
			[$enabled ? 1 : 0, json_encode($params)]
		);
	}

	/**
	 * The site database.
	 *
	 * @return  Database
	 * @since   3.1.0
	 */
	public function db(): Database
	{
		return $this->db ??= new Database($this->config);
	}

	/**
	 * The WHERE clause selecting a plugin's #__extensions row. Inputs come from our own constants.
	 *
	 * @param   string  $plugin  folder/element.
	 *
	 * @return  string
	 * @since   3.1.0
	 */
	private function pluginWhere(string $plugin): string
	{
		if (!in_array($plugin, self::PLUGINS, true))
		{
			throw new RuntimeException(sprintf('Unknown SocialMagick plugin "%s".', $plugin));
		}

		[$folder, $element] = explode('/', $plugin);

		return sprintf("type = 'plugin' AND folder = '%s' AND element = '%s'", $folder, $element);
	}

	/**
	 * Read an extension's params.
	 *
	 * @param   string  $where  The WHERE clause.
	 *
	 * @return  array
	 * @since   3.1.0
	 */
	private function readExtensionParams(string $where): array
	{
		$raw = $this->db()->value(sprintf('SELECT params FROM #__extensions WHERE %s', $where));

		return json_decode((string) $raw, true) ?: [];
	}

	/**
	 * Write an extension's params.
	 *
	 * @param   string  $where   The WHERE clause.
	 * @param   array   $params  The params.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	private function writeExtensionParams(string $where, array $params): void
	{
		$this->db()->query(
			sprintf('UPDATE #__extensions SET params = ? WHERE %s', $where),
			[json_encode($params === [] ? new \stdClass() : $params)]
		);
	}

	/**
	 * Copy a directory tree, replacing whatever was at the target.
	 *
	 * @param   string  $source  The source directory.
	 * @param   string  $target  The target directory.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	private function copyTree(string $source, string $target): void
	{
		$this->removeTree($target);

		if (!mkdir($target, 0755, true))
		{
			throw new RuntimeException(sprintf('Could not create %s.', $target));
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ($iterator as $item)
		{
			$destination = $target . '/' . $iterator->getSubPathname();

			if ($item->isDir())
			{
				is_dir($destination) || mkdir($destination, 0755, true);

				continue;
			}

			if (!copy($item->getPathname(), $destination))
			{
				throw new RuntimeException(sprintf('Could not copy %s to %s.', $item->getPathname(), $destination));
			}
		}
	}

	/**
	 * Delete a directory tree, if it exists.
	 *
	 * @param   string  $path  The directory.
	 *
	 * @return  void
	 * @since   3.1.0
	 */
	private function removeTree(string $path): void
	{
		if (!is_dir($path))
		{
			return;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $item)
		{
			$item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
		}

		rmdir($path);
	}

	/**
	 * The site root on the host.
	 *
	 * @return  string
	 * @since   3.1.0
	 */
	private function siteRoot(): string
	{
		$root = rtrim($this->config->getSiteRoot(), '/');

		if (!is_dir($root))
		{
			throw new RuntimeException(sprintf('The site root %s does not exist. Run tests/integration/docker/run.sh.', $root));
		}

		return $root;
	}
}
