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
 * The OpenGraph tab SocialMagick injects into core edit forms, and the round trip from that tab to the
 * front-end.
 *
 * plg_system_socialmagick's FormTabs feature asks the content plugins which form to inject
 * (onContentPrepareForm), moves the stored settings into the form (onContentPrepareData) and folds
 * the submitted `jform[socialmagick]` back into the item's JSON column (onContentBeforeSave). Each
 * content plugin can hide the tab from front-end editors and from users outside chosen groups.
 *
 * "Hidden" must mean "cannot be set", not merely "not shown": the refusal tests submit the fields
 * anyway and check they were not stored.
 *
 * @since 3.1.0
 */
class ItemFormsTest extends AbstractE2ETestCase
{
	/**
	 * Original attribs of the articles a test edits, restored in tearDown().
	 *
	 * @var   array<int, string>
	 */
	private array $savedAttribs = [];

	/**
	 * Original params of the menu items a test edits, restored in tearDown().
	 *
	 * @var   array<int, string>
	 */
	private array $savedMenuParams = [];

	protected function tearDown(): void
	{
		foreach ($this->savedAttribs as $id => $attribs)
		{
			$this->db()->query(
				"UPDATE #__content SET attribs = ?, metakey = '', checked_out = NULL, checked_out_time = NULL WHERE id = ?",
				[$attribs, $id]
			);
		}

		foreach ($this->savedMenuParams as $id => $params)
		{
			$this->db()->query('UPDATE #__menu SET params = ?, checked_out = NULL, checked_out_time = NULL WHERE id = ?', [$params, $id]);
		}

		$this->db()->query("DELETE FROM #__content WHERE title LIKE 'E2E Frontend Submission%'");

		parent::tearDown();
	}

	// -----------------------------------------------------------------------
	// Articles, back-end.
	// -----------------------------------------------------------------------

	public function testSettingsSavedOnAnArticleReachTheFrontEnd(): void
	{
		$id     = $this->fixture('articles', 'public');
		$fields = $this->backendArticleForm($this->superUser(), $id);

		$this->assertArrayHasKey('jform[socialmagick][og_title]', $fields, 'The OpenGraph tab is missing from the article form.');

		$fields['jform[socialmagick][og_title]']        = '2';
		$fields['jform[socialmagick][og_title_custom]'] = 'E2E Saved Article Title';
		$fields['jform[socialmagick][template]']        = '4';

		$this->saveBackendArticle($this->superUser(), $fields);

		// Stored under attribs.socialmagick, where the Articles plugin reads it.
		$attribs = json_decode((string) $this->db()->value('SELECT attribs FROM #__content WHERE id = ?', [$id]), true);

		$this->assertSame('E2E Saved Article Title', $attribs['socialmagick']['og_title_custom'] ?? null, 'The settings were not stored.');

		// …and they take effect for a visitor.
		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$this->assertSame('E2E Saved Article Title', $this->meta($page, 'og:title'), $this->ogSummary($page));

		$image = $this->fetchImage((string) $this->meta($page, 'og:image'));

		$this->assertSame([1200, 630], [$image['width'], $image['height']], 'The saved template (4, "Logo") was not used.');

		// Re-opening the form shows the saved value (onContentPrepareData).
		$again = $this->backendArticleForm($this->superUser(), $id);

		$this->assertSame('E2E Saved Article Title', $again['jform[socialmagick][og_title_custom]'] ?? null);
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testABackendSaveCreatesTheGeneratedFolderAtTheSiteRootOnly(): void
	{
		// The generated images folder is not part of the package. The image generator creates it on demand,
		// and in the back-end PHP's working directory is administrator/, so a relative path would be
		// checked (and created) in the wrong place — or, under open_basedir, refused with a fatal error.
		$this->cli()->run(['rm', '-rf', '/var/www/html/' . self::GENERATED_DIR, '/var/www/html/administrator/media/com_socialmagick']);

		$id     = $this->fixture('articles', 'public');
		$fields = $this->backendArticleForm($this->superUser(), $id);

		$fields['jform[metakey]'] = 'e2e-generated-folder';

		$response = $this->saveBackendArticle($this->superUser(), $fields);

		$this->assertContains($response->code, [302, 303], 'The save did not complete: ' . $response->summary());
		$this->assertDirectoryExists($this->sitePath(self::GENERATED_DIR), 'The back-end did not create the generated images folder.');
		$this->assertDirectoryDoesNotExist(
			$this->sitePath('administrator/media/com_socialmagick'),
			'The generated images folder was created relative to administrator/.'
		);
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testTheGroupLimitShowsTheTabToMembersOfTheChosenGroups(): void
	{
		// Exactly what the plugin's own Options form stores (usergrouplist, filter="intarray").
		$this->setPluginParams('socialmagick/articles', ['edititem_groups' => [$this->fixture('groups', 'manager')]]);

		$fields = $this->backendArticleForm($this->backendAs('manager'), $this->fixture('articles', 'public'));

		$this->assertArrayHasKey('jform[socialmagick][og_title]', $fields, 'A member of the only allowed group does not get the OpenGraph tab.');
	}

	public function testTheGroupLimitHidesTheTabFromEveryoneElseAndIgnoresWhatTheyPost(): void
	{
		// Only Super Users' group may edit OpenGraph settings — but Super Users bypass the check
		// anyway, so in effect: nobody else.
		$this->setPluginParams('socialmagick/articles', ['edititem_groups' => [$this->fixture('groups', 'registered')]]);

		$manager = $this->backendAs('manager');
		$id      = $this->fixture('articles', 'public');
		$fields  = $this->backendArticleForm($manager, $id);

		$this->assertArrayNotHasKey('jform[socialmagick][og_title]', $fields, 'A user outside the allowed groups sees the OpenGraph tab.');

		// Submit the settings anyway, as a hand-crafted request would, together with an ordinary
		// field change that proves the save itself went through.
		$fields['jform[socialmagick][og_title]']        = '2';
		$fields['jform[socialmagick][og_title_custom]'] = 'E2E Smuggled Title';
		$fields['jform[metakey]']                       = 'e2e-manager-saved';

		$this->saveBackendArticle($manager, $fields);

		$this->assertSame(
			'e2e-manager-saved',
			$this->db()->value('SELECT metakey FROM #__content WHERE id = ?', [$id]),
			'Setup: the Manager\'s save did not go through, so the refusal below would prove nothing.'
		);

		$this->assertStringNotContainsString(
			'E2E Smuggled Title',
			(string) $this->db()->value('SELECT attribs FROM #__content WHERE id = ?', [$id]),
			'A user who may not edit OpenGraph settings stored them by posting the hidden fields.'
		);

		// The Super User still gets the tab: the control.
		$this->assertArrayHasKey('jform[socialmagick][og_title]', $this->backendArticleForm($this->superUser(), $id));
	}

	// -----------------------------------------------------------------------
	// Articles, front-end submission.
	// -----------------------------------------------------------------------

	public function testAFrontEndAuthorCanSetOpenGraphSettingsWhenAllowed(): void
	{
		$author = $this->frontendAs('author');
		$fields = $this->frontendSubmissionForm($author);

		$this->assertArrayHasKey('jform[socialmagick][og_title]', $fields, 'Front-end editing is allowed, yet the tab is missing.');

		$this->submitFrontendArticle($author, $fields, 'E2E Frontend Submission Allowed', 'E2E Author Title');

		$this->assertStringContainsString(
			'E2E Author Title',
			(string) $this->db()->value("SELECT attribs FROM #__content WHERE title = 'E2E Frontend Submission Allowed'"),
			'The positive control failed: an allowed front-end author could not store OpenGraph settings.'
		);
	}

	public function testDisallowingFrontEndEditingHidesTheTabAndIgnoresWhatIsPosted(): void
	{
		// Take the form while it still has the fields, so the refused submission carries them.
		$author = $this->frontendAs('author');
		$fields = $this->frontendSubmissionForm($author);

		$this->setPluginParams('socialmagick/articles', ['edititem_frontend' => '0']);

		$this->assertArrayNotHasKey(
			'jform[socialmagick][og_title]',
			$this->frontendSubmissionForm($author),
			'Front-end editing is disallowed, yet the author sees the OpenGraph tab.'
		);

		$this->submitFrontendArticle($author, $fields, 'E2E Frontend Submission Refused', 'E2E Smuggled Author Title');

		$attribs = $this->db()->value("SELECT attribs FROM #__content WHERE title = 'E2E Frontend Submission Refused'");

		$this->assertNotNull($attribs, 'Setup: the article itself should still have been submitted.');
		$this->assertStringNotContainsString('E2E Smuggled Author Title', (string) $attribs);
	}

	// -----------------------------------------------------------------------
	// Menu items.
	// -----------------------------------------------------------------------

	public function testSettingsSavedOnAMenuItemReachTheFrontEnd(): void
	{
		$id    = $this->fixture('menu', 'home');
		$super = $this->superUser();

		$this->savedMenuParams[$id] = (string) $this->db()->value('SELECT params FROM #__menu WHERE id = ?', [$id]);

		$super->followRedirects = true;
		$page                   = $super->get('administrator/index.php', ['option' => 'com_menus', 'task' => 'item.edit', 'id' => $id]);
		$super->followRedirects = false;
		$fields                 = $this->formFields($page, 'item-form');

		$this->assertArrayHasKey('jform[socialmagick][og_title]', $fields, 'The OpenGraph tab is missing from the menu item form.');

		$fields['jform[socialmagick][og_title]']        = '2';
		$fields['jform[socialmagick][og_title_custom]'] = 'E2E Menu Item Title';
		$fields['task']                                 = 'item.save';

		$super->post('administrator/index.php?option=com_menus&view=item&client_id=0&layout=edit&id=' . $id, $this->encodeForm($fields));

		$home = $this->frontendPage($this->newBrowser());

		$this->assertSame('E2E Menu Item Title', $this->meta($home, 'og:title'), $this->ogSummary($home));
		$this->assertNoSocialMagickPhpErrors();
	}

	// -----------------------------------------------------------------------
	// Helpers.
	// -----------------------------------------------------------------------

	/**
	 * Open an article's back-end edit form and return its fields. Remembers the original attribs.
	 */
	private function backendArticleForm(Surfer $surfer, int $id): array
	{
		$this->savedAttribs[$id] ??= (string) $this->db()->value('SELECT attribs FROM #__content WHERE id = ?', [$id]);

		$surfer->followRedirects = true;

		try
		{
			$page = $surfer->get('administrator/index.php', ['option' => 'com_content', 'task' => 'article.edit', 'id' => $id]);
		}
		finally
		{
			$surfer->followRedirects = false;
		}

		$this->assertSame(200, $page->code, $page->summary());

		return $this->formFields($page, 'item-form');
	}

	private function saveBackendArticle(Surfer $surfer, array $fields): Response
	{
		$fields['task'] = 'article.save';

		return $surfer->post(
			'administrator/index.php?option=com_content&view=article&layout=edit&id=' . ($fields['jform[id]'] ?? 0),
			$this->encodeForm($fields)
		);
	}

	private function frontendSubmissionForm(Surfer $surfer): array
	{
		$surfer->followRedirects = true;

		try
		{
			$page = $surfer->get('index.php', ['option' => 'com_content', 'view' => 'form', 'layout' => 'edit']);
		}
		finally
		{
			$surfer->followRedirects = false;
		}

		$this->assertSame(200, $page->code, $page->summary());

		return $this->formFields($page, 'adminForm');
	}

	private function submitFrontendArticle(Surfer $surfer, array $fields, string $title, string $ogTitle): void
	{
		$fields['jform[title]']                         = $title;
		$fields['jform[catid]']                         = (string) $this->fixture('categories', 'public');
		$fields['jform[articletext]']                   = '<p>Submitted from the front-end.</p>';
		$fields['jform[socialmagick][og_title]']        = '2';
		$fields['jform[socialmagick][og_title_custom]'] = $ogTitle;
		$fields['task']                                 = 'article.save';

		$surfer->post('index.php?option=com_content&view=form&layout=edit&a_id=0', $this->encodeForm($fields));
	}
}
