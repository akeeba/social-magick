<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Concerns;

defined('_JEXEC') or die;

/**
 * Scenarios where media/com_socialmagick/generated does not exist yet.
 *
 * The folder is not part of the package: the image generator creates it on demand. It must do so at the
 * site's public root, by absolute path, from the front-end (working directory: the site root) and from the
 * back-end (working directory: administrator/). A relative path is created in the wrong place and, under
 * open_basedir, refused outright by Joomla.
 *
 * The same scenarios run twice: ItemFormsTest runs them on the regular PHP-FPM, OpenBasedirTest runs them on
 * the one with open_basedir set, where the relative-path bug is a fatal error instead of a stray folder.
 *
 * For classes extending AbstractE2ETestCase.
 *
 * @since 3.1.0
 */
trait GeneratedFolderScenarios
{
	/**
	 * A back-end article save with no generated folder succeeds and creates the folder at the site root only.
	 */
	protected function assertBackendSaveCreatesTheGeneratedFolderAtTheSiteRootOnly(): void
	{
		$this->removeGeneratedFolders();

		$id       = $this->fixture('articles', 'public');
		$surfer   = $this->superUser();
		$original = (string) $this->db()->value('SELECT metakey FROM #__content WHERE id = ?', [$id]);

		$surfer->followRedirects = true;

		try
		{
			$page = $surfer->get('administrator/index.php', ['option' => 'com_content', 'task' => 'article.edit', 'id' => $id]);
		}
		finally
		{
			$surfer->followRedirects = false;
		}

		$this->assertSame(200, $page->code, 'Setup: the article form did not open. ' . $page->summary());

		$fields                   = $this->formFields($page, 'item-form');
		$fields['task']           = 'article.save';
		$fields['jform[metakey]'] = 'e2e-generated-folder';

		try
		{
			$response = $surfer->post(
				'administrator/index.php?option=com_content&view=article&layout=edit&id=' . $id,
				$this->encodeForm($fields)
			);

			$this->assertContains($response->code, [302, 303], 'The save did not complete: ' . $response->summary());
			$this->assertDirectoryExists($this->sitePath(self::GENERATED_DIR), 'The back-end did not create the generated images folder.');
			$this->assertDirectoryDoesNotExist(
				$this->sitePath('administrator/media/com_socialmagick'),
				'The generated images folder was created relative to administrator/.'
			);
			$this->assertNoSocialMagickPhpErrors();
		}
		finally
		{
			$this->db()->query('UPDATE #__content SET metakey = ? WHERE id = ?', [$original, $id]);
		}
	}

	/**
	 * A front-end page view with no generated folder renders, creates the folder and generates the image.
	 */
	protected function assertFrontendPageCreatesTheGeneratedFolder(): void
	{
		$this->removeGeneratedFolders();

		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$this->assertSame(200, $page->code, 'The front-end page failed. ' . $page->summary());
		$this->assertNotEmpty($this->meta($page, 'og:image'), $this->ogSummary($page));
		$this->assertDirectoryExists($this->sitePath(self::GENERATED_DIR), 'The front-end did not create the generated images folder.');
		$this->assertNotEmpty($this->generatedImages(), 'No image was generated.');
		$this->assertNoSocialMagickPhpErrors();
	}

	private function removeGeneratedFolders(): void
	{
		$this->cli()->run(['rm', '-rf', '/var/www/html/' . self::GENERATED_DIR, '/var/www/html/administrator/media/com_socialmagick']);
	}
}
