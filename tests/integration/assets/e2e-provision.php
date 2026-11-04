<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Fixture provisioner for the SocialMagick end-to-end test suite.
 *
 * THIS IS A TEST FIXTURE, not production code. SiteProvisioner copies this file into the throwaway
 * site's document root and runs it inside the php container. It creates the users, the ACL, the
 * content (categories, articles, contacts) and the SocialMagick options the suite asserts against,
 * then writes a JSON manifest of every id it created.
 *
 * WHY THIS RUNS INSIDE THE CONTAINER, AND NOT AS HOST-SIDE SQL
 *
 * Categories are a nested set, articles and categories hang off the asset tree, and user groups are a
 * nested set too. Joomla's own Table classes keep all of that bookkeeping right; hand-written INSERTs
 * would get it subtly wrong, and com_content's category and article views would then fail for reasons
 * that have nothing to do with SocialMagick.
 *
 * WHAT EACH FIXTURE IS FOR
 *
 * SocialMagick reads the item it describes from the request (`option`, `view`, `id`) and puts that
 * item's title, meta description and image into public OpenGraph tags and a public image file. So the
 * content matrix deliberately contains items a visitor must NOT be able to see — unpublished, in an
 * unpublished category, or restricted to a view level the visitor lacks — each carrying a unique
 * SECRET marker in its title and meta description. If a marker ever reaches a guest's page, the
 * extension has disclosed something com_content itself refused to show.
 *
 * The user matrix exists for the back-end and form-injection tests:
 *   - admin     Super User (created by the installer).
 *   - manager   Joomla's stock Manager: back-end access and full com_content rights, but — as on any
 *               fresh site — no rights at all on com_socialmagick, whose asset carries no rules.
 *   - author    Joomla's stock Author: front-end article submission only.
 *   - alice     Registered: logs into the front-end, nothing more.
 *   - smviewer  "SocialMagick Viewer": may log into the back-end and holds core.manage on
 *               com_socialmagick, and NOTHING else there — no create, edit, delete or admin. It is the
 *               only way to tell whether a controller task checks the action it should, rather than
 *               relying on the component-level core.manage gate alone.
 */

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Table\Category;
use Joomla\CMS\Table\Content;
use Joomla\CMS\Table\Usergroup;
use Joomla\CMS\User\User;
use Joomla\Component\Contact\Administrator\Table\ContactTable;
use Joomla\Console\Application;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;

const _JEXEC = 1;

// ---------------------------------------------------------------------------
// Bootstrap, mirroring cli/joomla.php.
// ---------------------------------------------------------------------------
if (file_exists(__DIR__ . '/defines.php'))
{
	require_once __DIR__ . '/defines.php';
}

if (!defined('_JDEFINES'))
{
	define('JPATH_BASE', __DIR__);
	require_once JPATH_BASE . '/includes/defines.php';
}

require_once JPATH_BASE . '/includes/framework.php';

$container = Factory::getContainer();

$container->alias('session', 'session.cli')
	->alias('JSession', 'session.cli')
	->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

$app                  = $container->get(Application::class);
Factory::$application = $app;

/**
 * Nothing in the bootstrap registers the extension namespaces; ConsoleApplication only does that from
 * doExecute(), which this script never calls. Without this, ContactTable is not loadable — and the
 * failure is silent, because the file guards itself with `defined('_JEXEC') || die`.
 */
$app->createExtensionNamespaceMap();

/** @var DatabaseDriver $db */
$db = $container->get(DatabaseInterface::class);

$password = $argv[1] ?? 'test';

// ---------------------------------------------------------------------------
// Helpers.
// ---------------------------------------------------------------------------

function db(): DatabaseDriver
{
	return Factory::getContainer()->get(DatabaseInterface::class);
}

/**
 * Find a user group by title, or create it under the given parent.
 */
function ensureGroup(string $title, int $parentId): int
{
	$db    = db();
	$query = $db->createQuery()
		->select($db->quoteName('id'))
		->from($db->quoteName('#__usergroups'))
		->where($db->quoteName('title') . ' = :title')
		->bind(':title', $title);

	$existing = (int) ($db->setQuery($query)->loadResult() ?: 0);
	$table    = new Usergroup($db);

	if ($existing && $table->load($existing) && (int) $table->parent_id === $parentId)
	{
		return $existing;
	}

	// New, or re-parented because the fixture's shape changed since an earlier run on a kept-up stack.
	if (!$table->save(['id' => $existing ?: null, 'title' => $title, 'parent_id' => $parentId]))
	{
		throw new RuntimeException(sprintf('Could not create user group "%s": %s', $title, $table->getError()));
	}

	return (int) $table->id;
}

/**
 * Create a user, or update an existing one to match.
 */
function ensureUser(string $username, string $name, string $password, array $groupIds): int
{
	$db    = db();
	$query = $db->createQuery()
		->select($db->quoteName('id'))
		->from($db->quoteName('#__users'))
		->where($db->quoteName('username') . ' = :username')
		->bind(':username', $username);

	$existing = (int) ($db->setQuery($query)->loadResult() ?: 0);
	$user     = new User($existing ?: null);
	$data     = [
		'id'        => $existing,
		'name'      => $name,
		'username'  => $username,
		'email'     => $username . '@example.test',
		'password'  => $password,
		'password2' => $password,
		'groups'    => array_values(array_map('intval', $groupIds)),
		'block'     => 0,
	];

	if (!$user->bind($data) || !$user->save())
	{
		throw new RuntimeException(sprintf('Could not save user "%s": %s', $username, $user->getError()));
	}

	// User::save() leaves requireReset alone on an existing account; make sure nobody is stuck at a
	// password reset page because an earlier test changed it.
	$query = $db->createQuery()
		->update($db->quoteName('#__users'))
		->set($db->quoteName('requireReset') . ' = 0')
		->where($db->quoteName('id') . ' = ' . (int) $user->id);
	$db->setQuery($query)->execute();

	return (int) $user->id;
}

/**
 * Merge ACL rules into a named asset.
 *
 * $rules is [action => [groupId => 1|0]]. Merged, never replaced: replacing the root asset's rules
 * would revoke every global privilege on the site.
 */
function mergeAssetRules(string $assetName, array $rules): void
{
	$db      = db();
	$current = $db->setQuery(
		$db->createQuery()
			->select($db->quoteName('rules'))
			->from($db->quoteName('#__assets'))
			->where($db->quoteName('name') . ' = :name')
			->bind(':name', $assetName)
	)->loadResult();

	if ($current === null)
	{
		throw new RuntimeException(sprintf('No asset named "%s" to apply rules to.', $assetName));
	}

	$merged = json_decode((string) $current, true) ?: [];

	foreach ($rules as $action => $groups)
	{
		foreach ($groups as $groupId => $allow)
		{
			$merged[$action][(string) $groupId] = $allow;
		}
	}

	$encoded = json_encode($merged);

	$db->setQuery(
		$db->createQuery()
			->update($db->quoteName('#__assets'))
			->set($db->quoteName('rules') . ' = :rules')
			->where($db->quoteName('name') . ' = :name')
			->bind(':rules', $encoded)
			->bind(':name', $assetName)
	)->execute();
}

/**
 * Delete every category of an extension whose alias starts with `e2e-`, through the nested-set table.
 */
function deleteE2ECategories(string $extension): void
{
	$db  = db();
	$ids = $db->setQuery(
		$db->createQuery()
			->select($db->quoteName('id'))
			->from($db->quoteName('#__categories'))
			->where($db->quoteName('extension') . ' = :ext')
			->where($db->quoteName('alias') . ' LIKE ' . $db->quote('e2e-%'))
			->order($db->quoteName('lft') . ' DESC')
			->bind(':ext', $extension)
	)->loadColumn() ?: [];

	foreach ($ids as $id)
	{
		$table = new Category($db);

		if ($table->load((int) $id))
		{
			$table->delete((int) $id);
		}
	}
}

/**
 * Create a category as the last child of the root.
 */
function createCategory(string $extension, string $title, string $alias, int $published, string $metadesc = ''): int
{
	$db    = db();
	$table = new Category($db);

	$table->setLocation(1, 'last-child');

	$data = [
		'extension'       => $extension,
		'title'           => $title,
		'alias'           => $alias,
		'description'     => '<p>' . htmlspecialchars($title) . '</p>',
		'published'       => $published,
		'access'          => 1,
		'language'        => '*',
		'params'          => '{"category_layout":"","image":""}',
		'metadesc'        => $metadesc,
		'metadata'        => '{"author":"","robots":""}',
		'created_user_id' => 0,
	];

	if (!$table->bind($data) || !$table->check() || !$table->store())
	{
		throw new RuntimeException(sprintf('Could not create category "%s": %s', $title, $table->getError()));
	}

	$table->rebuildPath($table->id);

	return (int) $table->id;
}

/**
 * Create an article.
 */
function createArticle(array $spec, int $authorId): int
{
	$db    = db();
	$table = new Content($db);
	$now   = gmdate('Y-m-d H:i:s', time() - 3600);

	$data = array_merge(
		[
			'introtext'   => '<p>Lorem ipsum.</p>',
			'fulltext'    => '',
			'state'       => 1,
			'access'      => 1,
			'language'    => '*',
			'featured'    => 0,
			'created'     => $now,
			'created_by'  => $authorId,
			'modified'    => $now,
			'modified_by' => $authorId,
			'publish_up'  => $now,
			'images'      => json_encode([
				'image_intro'            => '',
				'image_intro_alt'        => '',
				'float_intro'            => '',
				'image_intro_caption'    => '',
				'image_fulltext'         => '',
				'image_fulltext_alt'     => '',
				'float_fulltext'         => '',
				'image_fulltext_caption' => '',
			]),
			'urls'        => '{}',
			'attribs'     => '{}',
			'metadata'    => '{"robots":"","author":"","rights":""}',
			'metadesc'    => '',
			'metakey'     => '',
		],
		$spec
	);

	if (!$table->bind($data) || !$table->check() || !$table->store())
	{
		throw new RuntimeException(sprintf('Could not create article "%s": %s', $spec['title'], $table->getError()));
	}

	$id = (int) $table->id;

	if (!empty($data['featured']))
	{
		$row = (object) ['content_id' => $id, 'ordering' => 0];
		$db->insertObject('#__content_frontpage', $row);
	}

	// Joomla 4+ articles take part in workflows. With workflows off (the default) the article views
	// still require the association row to exist in some code paths, so create it like the model does.
	$association = (object) ['item_id' => $id, 'stage_id' => 1, 'extension' => 'com_content.article'];
	$db->insertObject('#__workflow_associations', $association);

	return $id;
}

/**
 * Create a contact.
 */
function createContact(string $name, string $alias, int $catId, int $published, string $metadesc): int
{
	$db    = db();
	$table = new ContactTable($db, Factory::getApplication()->getDispatcher());
	$now   = gmdate('Y-m-d H:i:s', time() - 3600);

	$data = [
		'name'       => $name,
		'alias'      => $alias,
		'catid'      => $catId,
		'published'  => $published,
		'access'     => 1,
		'language'   => '*',
		'params'     => '{}',
		'metadata'   => '{"robots":"","rights":""}',
		'metadesc'   => $metadesc,
		'metakey'    => '',
		'created'    => $now,
		'modified'   => $now,
		'publish_up' => $now,
		'email_to'   => $alias . '@example.test',
	];

	if (!$table->bind($data) || !$table->check() || !$table->store())
	{
		throw new RuntimeException(sprintf('Could not create contact "%s": %s', $name, $table->getError()));
	}

	return (int) $table->id;
}

function setExtensionParams(string $type, string $element, ?string $folder, array $params, ?bool $enabled = null): void
{
	$db      = db();
	$encoded = json_encode($params);
	$query   = $db->createQuery()
		->update($db->quoteName('#__extensions'))
		->set($db->quoteName('params') . ' = :params')
		->where($db->quoteName('type') . ' = :type')
		->where($db->quoteName('element') . ' = :element')
		->bind(':params', $encoded)
		->bind(':type', $type)
		->bind(':element', $element);

	if ($folder !== null)
	{
		$query->where($db->quoteName('folder') . ' = :folder')->bind(':folder', $folder);
	}

	if ($enabled !== null)
	{
		$query->set($db->quoteName('enabled') . ' = ' . ($enabled ? 1 : 0));
	}

	$db->setQuery($query)->execute();
}

// ---------------------------------------------------------------------------
// Users and ACL.
// ---------------------------------------------------------------------------
$groups = [
	'public'     => 1,
	'registered' => 2,
	'author'     => 3,
	'manager'    => 6,
	'super'      => 8,
];

// A child of Registered, so it can log into the front-end as well (the identity probe runs there).
$groups['smviewer'] = ensureGroup('SocialMagick Viewer', $groups['registered']);

// The viewer may log into the back-end, and may *manage* com_socialmagick — nothing more.
mergeAssetRules('root.1', ['core.login.admin' => [$groups['smviewer'] => 1]]);
mergeAssetRules('com_socialmagick', ['core.manage' => [$groups['smviewer'] => 1]]);

$adminId = (int) $db->setQuery(
	$db->createQuery()
		->select($db->quoteName('user_id'))
		->from($db->quoteName('#__user_usergroup_map'))
		->where($db->quoteName('group_id') . ' = 8')
		->order($db->quoteName('user_id') . ' ASC'),
	0,
	1
)->loadResult();

$users = [
	'admin'    => $adminId,
	'manager'  => ensureUser('manager', 'Mona Manager', $password, [$groups['manager']]),
	'author'   => ensureUser('author', 'Arthur Author', $password, [$groups['author']]),
	'alice'    => ensureUser('alice', 'Alice Registered', $password, [$groups['registered']]),
	'smviewer' => ensureUser('smviewer', 'Vera Viewer', $password, [$groups['smviewer']]),
];

// ---------------------------------------------------------------------------
// Content. Wipe what an earlier run created, then recreate it.
// ---------------------------------------------------------------------------
foreach (['#__content_frontpage' => 'content_id', '#__workflow_associations' => 'item_id'] as $table => $column)
{
	$query = $db->createQuery()
		->delete($db->quoteName($table))
		->where($db->quoteName($column) . ' IN (SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__content')
			. ' WHERE ' . $db->quoteName('alias') . ' LIKE ' . $db->quote('e2e-%') . ')');

	if ($table === '#__workflow_associations')
	{
		$query->where($db->quoteName('extension') . ' = ' . $db->quote('com_content.article'));
	}

	$db->setQuery($query)->execute();
}

$db->setQuery(
	$db->createQuery()
		->delete($db->quoteName('#__assets'))
		->where($db->quoteName('name') . ' IN (SELECT CONCAT(' . $db->quote('com_content.article.') . ', ' . $db->quoteName('id') . ') FROM '
			. $db->quoteName('#__content') . ' WHERE ' . $db->quoteName('alias') . ' LIKE ' . $db->quote('e2e-%') . ')')
)->execute();
$db->setQuery(
	$db->createQuery()->delete($db->quoteName('#__content'))->where($db->quoteName('alias') . ' LIKE ' . $db->quote('e2e-%'))
)->execute();
$db->setQuery(
	$db->createQuery()->delete($db->quoteName('#__contact_details'))->where($db->quoteName('alias') . ' LIKE ' . $db->quote('e2e-%'))
)->execute();

deleteE2ECategories('com_content');
deleteE2ECategories('com_contact');

$categories = [
	'public'         => createCategory('com_content', 'E2E Public Category', 'e2e-public', 1, 'E2E public category meta'),
	'hidden'         => createCategory('com_content', 'E2E SECRET-HIDDENCAT Category', 'e2e-hidden', 0, 'E2E-SECRET-HIDDENCAT-META'),
	'contacts'       => createCategory('com_contact', 'E2E Contacts', 'e2e-contacts', 1),
	'hiddencontacts' => createCategory('com_contact', 'E2E SECRET-HIDDENCONTACTCAT Contacts', 'e2e-hidden-contacts', 0, 'E2E-SECRET-HIDDENCONTACTCAT-META'),
];

$fullImage = 'images/joomla_black.png';

$articles = [
	// The everyday, fully visible article. Featured, so it shows on the home page too.
	'public'     => createArticle([
		'title'    => 'E2E Public Article',
		'alias'    => 'e2e-public-article',
		'catid'    => $categories['public'],
		'featured' => 1,
		'metadesc' => 'E2E public meta description',
		'images'   => json_encode(['image_intro' => '', 'image_fulltext' => $fullImage]),
	], $users['admin']),
	// A second visible article with item-level SocialMagick overrides. Only `template`, `og_*`,
	// `twitter_*`, `fb_*` and `autoimage_*` cascade from an item (InheritanceAwareMergeTrait), so those
	// are the keys set here: template 4 ("Logo", 1200×630) instead of the default 1 ("Overlay",
	// 1200×640), and a custom og:title.
	'override'   => createArticle([
		'title'   => 'E2E Override Article',
		'alias'   => 'e2e-override-article',
		'catid'   => $categories['public'],
		'attribs' => json_encode([
			'socialmagick' => [
				'template'        => '4',
				'og_title'        => '2',
				'og_title_custom' => 'E2E custom OpenGraph title',
				'twitter_site'    => 'e2esite',
			],
		]),
	], $users['admin']),
	// Things a guest must never learn anything about.
	'unpublished' => createArticle([
		'title'    => 'E2E SECRET-UNPUBLISHED Article',
		'alias'    => 'e2e-secret-unpublished',
		'catid'    => $categories['public'],
		'state'    => 0,
		'metadesc' => 'E2E-SECRET-UNPUBLISHED-META',
	], $users['admin']),
	'registered'  => createArticle([
		'title'    => 'E2E SECRET-REGISTERED Article',
		'alias'    => 'e2e-secret-registered',
		'catid'    => $categories['public'],
		'access'   => 2,
		'metadesc' => 'E2E-SECRET-REGISTERED-META',
	], $users['admin']),
	'hiddencat'   => createArticle([
		'title'    => 'E2E SECRET-INHIDDENCAT Article',
		'alias'    => 'e2e-secret-inhiddencat',
		'catid'    => $categories['hidden'],
		'metadesc' => 'E2E-SECRET-INHIDDENCAT-META',
	], $users['admin']),
];

$contacts = [
	'public'      => createContact('E2E Public Contact', 'e2e-public-contact', $categories['contacts'], 1, 'E2E public contact meta'),
	'unpublished' => createContact('E2E SECRET-UNPUBLISHEDCONTACT Contact', 'e2e-secret-contact', $categories['contacts'], 0, 'E2E-SECRET-UNPUBLISHEDCONTACT-META'),
];

// The secret markers every leak test searches for, by fixture.
$secrets = [
	'unpublished'        => 'SECRET-UNPUBLISHED',
	'registered'         => 'SECRET-REGISTERED',
	'hiddencat'          => 'SECRET-INHIDDENCAT',
	'hiddencategory'     => 'SECRET-HIDDENCAT',
	'unpublishedcontact' => 'SECRET-UNPUBLISHEDCONTACT',
	'hiddencontactcat'   => 'SECRET-HIDDENCONTACTCAT',
];

// ---------------------------------------------------------------------------
// SocialMagick: templates, options and plugins.
// ---------------------------------------------------------------------------

// Put the four shipped templates back the way the installer left them.
$db->setQuery($db->createQuery()->delete($db->quoteName('#__socialmagick_templates'))->where($db->quoteName('id') . ' > 4'))->execute();
$db->setQuery($db->createQuery()->update($db->quoteName('#__socialmagick_templates'))->set($db->quoteName('enabled') . ' = 1'))->execute();

/**
 * The component Options exactly as saving the Options page with its defaults produces them, so tests
 * start from "the administrator visited Options and clicked Save" rather than from an empty params
 * column. (What happens with an empty params column is itself a test.)
 */
$componentParams = [
	'generate_images'          => '1',
	'template'                 => '1',
	'og_force'                 => '0',
	'add_og_declaration'       => '1',
	'og_title'                 => '1',
	'og_title_custom'          => '',
	'og_description'           => '1',
	'og_description_custom'    => '',
	'og_url'                   => '1',
	'og_site_name'             => '1',
	'twitter_card'             => '2',
	'twitter_site'             => '',
	'twitter_creator'          => '',
	'fb_app_id'                => '',
	'imagetype'                => 'jpg',
	'quality'                  => '85',
	'devmode'                  => '0',
	'textdebug'                => '0',
	'debuglink'                => '0',
	'fepreview_accesslevel'    => '3',
	'library'                  => 'auto',
	'facedetect_method'        => 'php',
	'facedetect_google_apikey' => '',
	'facedetect_aws_access_key'=> '',
	'facedetect_aws_secret_key'=> '',
	'facedetect_aws_region'    => 'us-east-1',
	'autoimage_adapter'        => 'local-images',
	'autoimage_subdirectory'   => 'socialmagick',
	'autoimage_generate'       => 'never',
	'autoimage_template'       => '2',
];

setExtensionParams('component', 'com_socialmagick', null, $componentParams, true);

$contentPluginParams = ['edititem_frontend' => '1', 'edititem_groups' => []];

setExtensionParams('plugin', 'socialmagick', 'system', [], true);
setExtensionParams('plugin', 'socialmagick', 'task', [], true);

foreach (['articles', 'categories', 'menus', 'contacts', 'contactcategories'] as $element)
{
	setExtensionParams('plugin', $element, 'socialmagick', $contentPluginParams, true);
}

// The OpenGraph fixture plugin: stands in for a template or an SEO extension that sets its own OpenGraph tags.
// SiteProvisioner copies it to tmp/; its manifest says method="upgrade", so re-provisioning reinstalls it in
// place. It stays disabled until a test enables it (SiteProvisioner::setOgFixtureEnabled()).
$ogFixtureInstaller = new Installer();
$ogFixtureInstaller->setDatabase($db);

if (!$ogFixtureInstaller->install(JPATH_ROOT . '/tmp/plg_system_e2eogfixture'))
{
	fwrite(STDERR, "Could not install the OpenGraph fixture plugin (plg_system_e2eogfixture).\n");

	exit(1);
}

setExtensionParams('plugin', 'e2eogfixture', 'system', [], false);

// The scheduler's own plugins are needed for the task test; the lazy scheduler would run tasks
// behind the suite's back on page loads, so it stays off.
$db->setQuery(
	$db->createQuery()
		->update($db->quoteName('#__extensions'))
		->set($db->quoteName('params') . ' = ' . $db->quote('{"lazy_scheduler":{"enabled":false}}'))
		->where($db->quoteName('type') . ' = ' . $db->quote('component'))
		->where($db->quoteName('element') . ' = ' . $db->quote('com_scheduler'))
)->execute();
$db->setQuery(
	$db->createQuery()
		->delete($db->quoteName('#__scheduler_tasks'))
		->where($db->quoteName('type') . ' LIKE ' . $db->quote('socialmagick.%'))
)->execute();

// The home menu item: the active menu item on every request that carries no Itemid.
$homeItemId = (int) $db->setQuery(
	$db->createQuery()
		->select($db->quoteName('id'))
		->from($db->quoteName('#__menu'))
		->where($db->quoteName('home') . ' = 1')
		->where($db->quoteName('client_id') . ' = 0')
		->where($db->quoteName('published') . ' = 1'),
	0,
	1
)->loadResult();

// Everyone out, so a test never inherits a session an earlier run left behind.
$db->setQuery($db->createQuery()->delete($db->quoteName('#__session')))->execute();

$manifest = [
	'users'      => $users,
	'groups'     => $groups,
	'categories' => $categories,
	'articles'   => $articles,
	'contacts'   => $contacts,
	'secrets'    => $secrets,
	'menu'       => ['home' => $homeItemId],
	'images'     => ['articleFull' => $fullImage],
	'component'  => $componentParams,
	'plugin'     => $contentPluginParams,
];

file_put_contents(__DIR__ . '/e2e-manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo sprintf(
	"  %d users, %d categories, %d articles, %d contacts; home menu item %d\n",
	count($users), count($categories), count($articles), count($contacts), $homeItemId
);
