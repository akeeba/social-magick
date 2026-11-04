<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;
use Akeeba\SocialMagick\IntegrationTest\Engine\Response;
use Akeeba\SocialMagick\IntegrationTest\Engine\Surfer;

/**
 * The back-end: the templates list and form, and the component's own controller tasks.
 *
 * Three actors, each at a position the controllers' checks must tell apart:
 *   - the Super User, who may do everything (the positive control for every refusal);
 *   - smviewer, who holds core.manage on com_socialmagick and nothing else;
 *   - manager, a back-end user with no rights on com_socialmagick at all.
 *
 * Every refusal is asserted together with the absence of its effect: no template row, no copy, the
 * generated images still on disk.
 *
 * @since 3.1.0
 */
class BackendTemplatesTest extends AbstractE2ETestCase
{
	private const LIST_URL = 'administrator/index.php?option=com_socialmagick&view=templates';

	protected function tearDown(): void
	{
		// Templates are fixtures too: drop anything a test created.
		$this->db()->query("DELETE FROM #__socialmagick_templates WHERE id > 4");
		$this->db()->query("UPDATE #__socialmagick_templates SET checked_out = 0, checked_out_time = NULL");

		parent::tearDown();
	}

	// -----------------------------------------------------------------------
	// Access to the component.
	// -----------------------------------------------------------------------

	public function testTheSuperUserSeesTheShippedTemplates(): void
	{
		$page = $this->superUser()->get(self::LIST_URL);

		$this->assertSame(200, $page->code, $page->summary());

		foreach (['Overlay', 'Solid', 'Cutout', 'Logo'] as $title)
		{
			$this->assertStringContainsString($title, $page->body);
		}

		// ViewBehavioursTrait::behaviourMultiselect() takes a different path on Joomla 5 (HTMLHelper's
		// behavior.multiselect) and on Joomla 6 (script options + the web asset); either way the
		// list's check-all needs the multiselect script on the page.
		$this->assertMatchesRegularExpression('#multiselect(\.min)?\.js#', $page->body, 'The list has no multiselect script.');
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testAnUnconfiguredSiteIsFlaggedToTheAdministrator(): void
	{
		$componentId = (int) $this->db()->value("SELECT extension_id FROM #__extensions WHERE type = 'component' AND element = 'com_socialmagick'");
		$messages    = (int) $this->db()->value("SELECT COUNT(*) FROM #__postinstall_messages WHERE language_extension = 'com_socialmagick' AND extension_id = ?", [$componentId]);

		$this->assertSame(1, $messages, 'The post-installation message was not registered on install.');

		$this->replaceComponentParams([]);

		$super = $this->superUser();
		$list  = $super->get(self::LIST_URL);

		$this->assertSame(200, $list->code, $list->summary());
		$this->assertStringContainsString('id="socialMagickNotConfigured"', $list->body);
		$this->assertStringContainsString('option=com_config&amp;view=component&amp;component=com_socialmagick', $list->body);

		// The viewer may see the notice, but not the Options button it cannot use.
		$viewer = $this->backendAs('smviewer')->get(self::LIST_URL);

		$this->assertStringContainsString('id="socialMagickNotConfigured"', $viewer->body);
		$this->assertStringNotContainsString('option=com_config&amp;view=component&amp;component=com_socialmagick', $viewer->body);

		$postInstall = $super->get('administrator/index.php', ['option' => 'com_postinstall', 'eid' => $componentId]);

		$this->assertSame(200, $postInstall->code, $postInstall->summary());
		$this->assertStringContainsString('SocialMagick is not active yet', $postInstall->body);

		// Its button opens the Options.
		$action = $this->xpath($postInstall)->query("//a[contains(@href, 'task=message.action')]");

		$this->assertSame(1, $action->length, 'The post-installation message has no action button.');

		/** @var \DOMElement $link */
		$link     = $action->item(0);
		$followed = $super->get($link->getAttribute('href'));

		$this->assertTrue($followed->isRedirect(), $followed->summary());
		$this->assertStringContainsString(
			'option=com_config&view=component&component=com_socialmagick',
			(string) $followed->getLocation()
		);

		// Saving the Options ends both.
		static::$fixtures->resetComponentParams();

		$this->assertStringNotContainsString('id="socialMagickNotConfigured"', $super->get(self::LIST_URL)->body);
		$this->assertStringNotContainsString(
			'SocialMagick is not active yet',
			$super->get('administrator/index.php', ['option' => 'com_postinstall', 'eid' => $componentId])->body
		);
	}

	public function testTheViewerMayOpenTheListButAManagerMayNot(): void
	{
		$viewer = $this->backendAs('smviewer')->get(self::LIST_URL);

		$this->assertSame(200, $viewer->code, $viewer->summary());
		$this->assertStringContainsString('Overlay', $viewer->body);

		$manager = $this->backendAs('manager');
		$manager->followRedirects = true;
		$refused = $manager->get(self::LIST_URL);

		$this->assertStringNotContainsString('Overlay', $refused->body, 'A Manager without core.manage on SocialMagick can see the templates.');
	}

	public function testEveryAdministratorMenuLinkOfTheComponentWorks(): void
	{
		$links = $this->db()->column(
			"SELECT link FROM #__menu WHERE client_id = 1 AND link LIKE 'index.php?option=com_socialmagick%' AND published = 1"
		);

		$this->assertNotEmpty($links);

		foreach ($links as $link)
		{
			$page = $this->superUser()->get('administrator/' . $link);

			$this->assertOrKnownIssue(
				$page->code === 200,
				16,
				sprintf('The installed administrator menu item "%s" answers HTTP %d: the manifest\'s <menu view="items"> names a view that does not exist.', $link, $page->code)
			);
		}
	}

	// -----------------------------------------------------------------------
	// Creating templates.
	// -----------------------------------------------------------------------

	public function testTheSuperUserCanCreateATemplateThroughTheForm(): void
	{
		$fields = $this->templateForm($this->superUser());

		$fields['jform[title]']      = 'E2E Created Template';
		$fields['jform[template-w]'] = '800';
		$fields['jform[template-h]'] = '400';
		$fields['task']              = 'template.save';

		$this->superUser()->post('administrator/index.php?option=com_socialmagick&view=template', $this->encodeForm($fields));

		$row = $this->db()->row("SELECT * FROM #__socialmagick_templates WHERE title = 'E2E Created Template'");

		$this->assertNotNull($row, 'The template was not saved.');

		// Every non-column form field is folded into the params JSON (TemplateModel::save()).
		$params = json_decode($row['params'], true);

		$this->assertSame(800, (int) $params['template-w']);
		$this->assertSame(400, (int) $params['template-h']);
		$this->assertArrayNotHasKey('title', $params);

		// The author and creation time are recorded.
		$this->assertNotEmpty($row['created']);
		$this->assertSame((int) $this->fixture('users', 'admin'), (int) $row['created_by']);
	}

	public function testSavingATemplateLogsNoPhpWarnings(): void
	{
		$fields = $this->templateForm($this->superUser());

		$fields['jform[title]'] = 'E2E Warning-free Template';
		$fields['task']         = 'template.save';

		$this->superUser()->post('administrator/index.php?option=com_socialmagick&view=template', $this->encodeForm($fields));

		$this->assertNotNull($this->db()->row("SELECT id FROM #__socialmagick_templates WHERE title = 'E2E Warning-free Template'"));
		// AbstractTable::store() passes $updateNulls by value to onAfterStore(); a hook declaring it by
		// reference makes PHP log a warning on every save.
		$this->assertNoSocialMagickPhpErrors('Saving a template must not log PHP warnings.');
	}

	public function testSavingATemplateRecordsWhoModifiedItAndWhen(): void
	{
		$admin  = (int) $this->fixture('users', 'admin');
		$fields = $this->templateForm($this->superUser());

		$fields['jform[title]'] = 'E2E Modified Template';
		$fields['task']         = 'template.save';

		$this->superUser()->post('administrator/index.php?option=com_socialmagick&view=template', $this->encodeForm($fields));

		$row = $this->db()->row("SELECT * FROM #__socialmagick_templates WHERE title = 'E2E Modified Template'");

		$this->assertNotNull($row, 'The template was not saved.');

		// TableCreateModifyTrait::onBeforeStore() fills these in; TemplateTable's own onBeforeStore() must
		// not shadow it. A new record is "modified" when it is created, by its author.
		$this->assertSame($row['created'], $row['modified'], 'A new template must record its creation time as its modification time.');
		$this->assertSame($admin, (int) $row['modified_by'], 'A new template must record its author as its last modifier.');

		// Edit it again, from a known-old modification stamp.
		$id = (int) $row['id'];

		$this->db()->query(
			"UPDATE #__socialmagick_templates SET modified = '2001-01-01 00:00:00', modified_by = 0 WHERE id = :id",
			['id' => $id]
		);

		$super                  = $this->superUser();
		$super->followRedirects = true;
		$page                   = $super->get('administrator/index.php', ['option' => 'com_socialmagick', 'task' => 'template.edit', 'id' => $id]);
		$super->followRedirects = false;

		$this->assertSame(200, $page->code, $page->summary());

		$fields                 = $this->formFields($page, 'item-form');
		$fields['jform[title]'] = 'E2E Modified Template, edited';
		$fields['task']         = 'template.save';

		$super->post('administrator/index.php?option=com_socialmagick&view=template&layout=edit&id=' . $id, $this->encodeForm($fields));

		$row = $this->db()->row('SELECT * FROM #__socialmagick_templates WHERE id = :id', ['id' => $id]);

		$this->assertSame('E2E Modified Template, edited', $row['title'], 'The edited template was not saved.');
		$this->assertNotSame('2001-01-01 00:00:00', (string) $row['modified'], 'Editing a template must update its modification time.');
		$this->assertSame($admin, (int) $row['modified_by'], 'Editing a template must record who modified it.');
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testEditingAnExistingTemplateLoadsItsParameters(): void
	{
		// TemplateModel::loadFormData() → LegacyObjectTrait::normalizePossibleCMSObject(), which takes a
		// different path on Joomla 5 (CMSObject::getProperties()) and Joomla 6.
		$super                  = $this->superUser();
		$super->followRedirects = true;
		$page                   = $super->get('administrator/index.php', ['option' => 'com_socialmagick', 'task' => 'template.edit', 'id' => 4]);
		$super->followRedirects = false;

		$this->assertSame(200, $page->code, $page->summary());

		$fields = $this->formFields($page, 'item-form');

		$this->assertSame('Logo', $fields['jform[title]'] ?? null);
		// The params JSON is spread into top-level form fields.
		$this->assertSame('630', $fields['jform[template-h]'] ?? null);
		$this->assertSame('static', $fields['jform[image_source]'] ?? null);
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testSavingWithoutTheAntiCsrfTokenIsRefused(): void
	{
		$fields = $this->templateForm($this->superUser());

		foreach (array_keys($fields) as $name)
		{
			if (preg_match('/^[0-9a-f]{32}$/', $name))
			{
				unset($fields[$name]);
			}
		}

		$fields['jform[title]'] = 'E2E No Token Template';
		$fields['task']         = 'template.save';

		$this->superUser()->post('administrator/index.php?option=com_socialmagick&view=template', $this->encodeForm($fields));

		$this->assertNull($this->db()->row("SELECT id FROM #__socialmagick_templates WHERE title = 'E2E No Token Template'"));
	}

	public function testTheViewerCannotCreateATemplate(): void
	{
		// The viewer may not even open the add form; post what the Super User's form would contain,
		// with the viewer's own valid token.
		$fields = $this->templateForm($this->superUser());
		$viewer = $this->backendAs('smviewer');

		foreach (array_keys($fields) as $name)
		{
			if (preg_match('/^[0-9a-f]{32}$/', $name))
			{
				unset($fields[$name]);
			}
		}

		$fields[$viewer->fetchToken(self::LIST_URL)] = '1';
		$fields['jform[title]']                      = 'E2E Viewer Template';
		$fields['task']                              = 'template.save';

		$viewer->post('administrator/index.php?option=com_socialmagick&view=template', $this->encodeForm($fields));

		$this->assertNull($this->db()->row("SELECT id FROM #__socialmagick_templates WHERE title = 'E2E Viewer Template'"));
	}

	// -----------------------------------------------------------------------
	// Copy.
	// -----------------------------------------------------------------------

	public function testTheSuperUserCanCopyATemplate(): void
	{
		$before = $this->templateCount();
		$super  = $this->superUser();

		$super->post(self::LIST_URL, $this->encodeForm([
			'task'                           => 'templates.copy',
			'cid[]'                          => ['1'],
			$super->fetchToken(self::LIST_URL) => '1',
		]));

		$this->assertSame($before + 1, $this->templateCount(), 'The positive control failed: the Super User could not copy a template.');
	}

	public function testTheViewerCannotCopyATemplate(): void
	{
		$before = $this->templateCount();
		$viewer = $this->backendAs('smviewer');

		$viewer->post(self::LIST_URL, $this->encodeForm([
			'task'                             => 'templates.copy',
			'cid[]'                            => ['1'],
			$viewer->fetchToken(self::LIST_URL) => '1',
		]));

		// The controller checks no permission; what refuses the copy today is Joomla core's
		// AdminModel::batchCopy() checking core.edit against a NULL asset (i.e. the root asset), which
		// differs between Joomla versions.
		$this->assertOrKnownIssue(
			$this->templateCount() === $before,
			10,
			'A user without core.create on com_socialmagick copied a template: templates.copy checks no component permission '
			. 'and relies on AdminModel::batchCopy()\'s core.edit check against the root asset (lets this user through on Joomla 6.0).'
		);
	}

	public function testCopyWithoutTheAntiCsrfTokenIsRefused(): void
	{
		$before = $this->templateCount();

		$this->superUser()->post(self::LIST_URL, $this->encodeForm([
			'task'  => 'templates.copy',
			'cid[]' => ['1'],
		]));

		$this->assertSame($before, $this->templateCount());
	}

	// -----------------------------------------------------------------------
	// Purge and the total size of the generated images.
	// -----------------------------------------------------------------------

	public function testOnlyAnAdministratorOfTheComponentCanPurgeGeneratedImages(): void
	{
		$this->frontendPage($this->newBrowser(), $this->articleQuery('public'));
		$this->assertNotEmpty($this->generatedImages(), 'Setup: the front-end request should have generated an image.');

		// Refused: the viewer (core.manage only), with a valid token.
		$viewer = $this->backendAs('smviewer');
		$viewer->post(self::LIST_URL, $this->encodeForm([
			'task'                              => 'templates.purge',
			$viewer->fetchToken(self::LIST_URL) => '1',
		]));

		$this->assertNotEmpty($this->generatedImages(), 'A user without core.admin purged the generated images.');

		// Refused: the Super User without a token.
		$this->superUser()->post(self::LIST_URL, $this->encodeForm(['task' => 'templates.purge']));

		$this->assertNotEmpty($this->generatedImages(), 'templates.purge ran without an anti-CSRF token.');

		// Allowed: the Super User with a token.
		$super = $this->superUser();
		$super->post(self::LIST_URL, $this->encodeForm([
			'task'                             => 'templates.purge',
			$super->fetchToken(self::LIST_URL) => '1',
		]));

		$this->assertSame([], $this->generatedImages(), 'The Super User could not purge the generated images.');
		$this->assertDirectoryExists($this->sitePath(self::GENERATED_DIR), 'Purging must leave an empty folder behind.');
	}

	public function testComponentAdministratorsWhoAreNotSuperUsersCanPurge(): void
	{
		// core.admin granted on com_socialmagick only — the permission the component's own Options
		// page hands out. imagestotalsize() checks it on the component; purge() must agree.
		$this->db()->query(
			"UPDATE #__assets SET rules = JSON_SET(rules, '$.\"core.admin\"', JSON_OBJECT(?, 1)) WHERE name = 'com_socialmagick'",
			[(string) $this->fixture('groups', 'smviewer')]
		);

		try
		{
			$this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

			$viewer = $this->backendAs('smviewer');
			$token  = $viewer->fetchToken(self::LIST_URL);

			$size = $viewer->post(
				'administrator/index.php?option=com_socialmagick&view=templates&task=imagestotalsize&format=json',
				[$token => '1']
			);

			$this->assertSame(200, $size->code, 'Setup: a component administrator should be allowed to read the total size. ' . $size->summary());

			$viewer->post(self::LIST_URL, $this->encodeForm(['task' => 'templates.purge', $token => '1']));

			$this->assertOrKnownIssue(
				$this->generatedImages() === [],
				13,
				'TemplatesController::purge() checks the GLOBAL core.admin (Super Users only), while imagestotalsize() checks core.admin on com_socialmagick.'
			);
		}
		finally
		{
			$this->db()->query("UPDATE #__assets SET rules = JSON_REMOVE(rules, '$.\"core.admin\"') WHERE name = 'com_socialmagick'");
		}
	}

	public function testTheTotalSizeOfTheGeneratedImagesIsReportedToAdministratorsOnly(): void
	{
		$this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$url   = 'administrator/index.php?option=com_socialmagick&view=templates&task=imagestotalsize&format=json';
		$super = $this->superUser();
		$json  = $super->post($url, [$super->fetchToken(self::LIST_URL) => '1'])->json();

		$this->assertIsArray($json);
		$this->assertGreaterThan(0, $json['total'] ?? 0);

		$viewer  = $this->backendAs('smviewer');
		$refused = $viewer->post($url, [$viewer->fetchToken(self::LIST_URL) => '1']);

		$this->assertSame(403, $refused->code, $refused->summary());
		$this->assertArrayNotHasKey('total', (array) $refused->json());

		$noToken = $super->post($url, []);

		$this->assertArrayNotHasKey('total', (array) $noToken->json(), 'imagestotalsize answered without an anti-CSRF token.');
	}

	// -----------------------------------------------------------------------
	// Template preview.
	// -----------------------------------------------------------------------

	public function testThePreviewRendersAnImageForTheSuperUser(): void
	{
		$super    = $this->superUser();
		$response = $this->requestPreview($super, $this->templateForm($super));
		$url      = $response->json()['image'] ?? null;

		$this->assertIsString($url, $response->summary());

		$image = $this->fetchImage($url);

		$this->assertSame(200, $image['code']);
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testThePreviewRequiresTheAntiCsrfToken(): void
	{
		$super  = $this->superUser();
		$fields = $this->templateForm($super);

		foreach (array_keys($fields) as $name)
		{
			if (preg_match('/^[0-9a-f]{32}$/', $name))
			{
				unset($fields[$name]);
			}
		}

		$this->clearGeneratedImages();

		$response = $this->requestPreview($super, $fields);

		$this->assertNull($response->json()['image'] ?? null, $response->summary());
		$this->assertSame([], $this->generatedImages());
	}

	public function testTheViewerCannotRenderPreviews(): void
	{
		$fields = $this->templateForm($this->superUser());
		$viewer = $this->backendAs('smviewer');

		foreach (array_keys($fields) as $name)
		{
			if (preg_match('/^[0-9a-f]{32}$/', $name))
			{
				unset($fields[$name]);
			}
		}

		$fields[$viewer->fetchToken(self::LIST_URL)] = '1';

		$this->clearGeneratedImages();

		$response = $this->requestPreview($viewer, $fields);

		// Rendering a preview writes an arbitrary, caller-designed image into the PUBLIC generated
		// images folder, and reads whatever file the caller names as the sample or base image. That is
		// an edit-level capability, not something "may open the list" should grant.
		$this->assertOrKnownIssue(
			$this->generatedImages() === [],
			5,
			'A user with only core.manage can render previews (templates.regeneratePreview checks no permission), '
			. 'writing caller-designed images into the public folder. ' . $response->summary()
		);
	}

	// -----------------------------------------------------------------------
	// Helpers.
	// -----------------------------------------------------------------------

	/**
	 * The fields of the "add template" form, as the Super User's browser would submit them.
	 *
	 * @param   Surfer  $surfer  A back-end browser that may create templates.
	 *
	 * @return  array
	 */
	private function templateForm(Surfer $surfer): array
	{
		$following              = $surfer->followRedirects;
		$surfer->followRedirects = true;

		try
		{
			$page = $surfer->get('administrator/index.php?option=com_socialmagick&task=template.add');
		}
		finally
		{
			$surfer->followRedirects = $following;
		}

		$this->assertSame(200, $page->code, $page->summary());

		$fields = $this->formFields($page, 'item-form');

		$fields['preview[sampleImage]'] ??= 'erensever';
		$fields['preview[text]']        ??= 'E2E preview text';

		return $fields;
	}

	/**
	 * POST the template form to the preview endpoint, exactly as template_preview.js does.
	 *
	 * @param   Surfer  $surfer  The browser.
	 * @param   array   $fields  The form fields.
	 *
	 * @return  Response
	 */
	private function requestPreview(Surfer $surfer, array $fields): Response
	{
		$fields['task'] = 'regeneratePreview';

		return $surfer->post(
			'administrator/index.php?option=com_socialmagick&view=templates&task=regeneratePreview&format=json',
			$this->encodeForm($fields)
		);
	}

	/**
	 * How many templates exist.
	 *
	 * @return  int
	 */
	private function templateCount(): int
	{
		return (int) $this->db()->value('SELECT COUNT(*) FROM #__socialmagick_templates');
	}
}
