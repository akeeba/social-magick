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
 * Automatic intro/full article images.
 *
 * With "Automatically generate article images" on, plg_socialmagick_articles::onContentBeforeSave()
 * renders an image for an article saved without one, stores it through Joomla's Media Manager
 * (local-images:/socialmagick by default) and writes it into the article's `images` JSON — the same
 * shape the core media field produces. The tests save articles through the real back-end form and
 * then check the article row, the file on disk, and that the image is served.
 *
 * @since 3.1.0
 */
class AutoImageTest extends AbstractE2ETestCase
{
	private const AUTO_DIR = 'images/socialmagick';

	protected function setUp(): void
	{
		parent::setUp();

		$this->cli()->run(['rm', '-rf', '/var/www/html/' . self::AUTO_DIR]);
	}

	protected function tearDown(): void
	{
		$this->db()->query("DELETE FROM #__content WHERE title LIKE 'E2E Auto Image%'");
		$this->cli()->run(['rm', '-rf', '/var/www/html/' . self::AUTO_DIR]);

		parent::tearDown();
	}

	public function testANewArticleWithoutAnIntroImageGetsOne(): void
	{
		$this->setComponentParams(['autoimage_generate' => 'intro']);

		$images = $this->createArticle('E2E Auto Image One');
		$intro  = $images['image_intro'] ?? '';

		$this->assertStringStartsWith(self::AUTO_DIR . '/', $intro, 'No intro image was generated.');
		$this->assertEmpty($images['image_fulltext'] ?? '', 'Only the intro image was requested.');

		$path = explode('#', $intro)[0];

		$this->assertFileExists($this->sitePath($path));
		$this->assertSame(200, $this->fetchImage(static::$config->getSiteUrl() . '/' . $path)['code']);
		$this->assertNoSocialMagickPhpErrors();

		// The core media field's format: a site-relative URL plus a #joomlaImage:// fragment naming the
		// PROVIDER-QUALIFIED adapter ("local-images"), which is what the media field and Media Manager
		// resolve when the article is edited again.
		$this->assertOrKnownIssue(
			str_contains($intro, '#joomlaImage://local-images/socialmagick/'),
			15,
			'The generated image is stored as "' . $intro . '": MediaProviderHelper::mediaUriToMediaFieldWeirdUriThing() uses '
			. 'AdapterInterface::getAdapterName() ("images") instead of the provider-qualified "local-images".'
		);
	}

	public function testEachNewArticleGetsItsOwnImage(): void
	{
		$this->setComponentParams(['autoimage_generate' => 'both']);

		$first  = explode('#', $this->createArticle('E2E Auto Image First')['image_intro'] ?? '')[0];
		$second = explode('#', $this->createArticle('E2E Auto Image Second')['image_intro'] ?? '')[0];

		$this->assertNotSame('', $first);
		$this->assertNotSame('', $second);
		$this->assertNotSame(
			$first,
			$second,
			'Two NEW articles were given the same image file: the auto image must not be named after the article id, which is still 0 before the first save.'
		);

		// The second article's image must not have overwritten the first one's: each shows its own title.
		$this->assertFileExists($this->sitePath($first));
		$this->assertFileExists($this->sitePath($second));
		$this->assertNotSame(
			md5_file($this->sitePath($first)),
			md5_file($this->sitePath($second)),
			'The two articles\' auto images have identical contents.'
		);
	}

	public function testAnArticleThatAlreadyHasAnImageKeepsIt(): void
	{
		$this->setComponentParams(['autoimage_generate' => 'both']);

		$images = $this->createArticle('E2E Auto Image Kept', ['jform[images][image_intro]' => 'images/joomla_black.png']);

		$this->assertSame('images/joomla_black.png', $images['image_intro'] ?? null);
		$this->assertStringStartsWith(self::AUTO_DIR . '/', $images['image_fulltext'] ?? '', 'The missing full-text image was not generated.');
	}

	public function testAUserBarredFromOpenGraphSettingsCannotForceAnAutoImage(): void
	{
		// Only Registered may edit OpenGraph settings, which leaves the Manager out; auto images are off.
		$this->setPluginParams('socialmagick/articles', ['edititem_groups' => [$this->fixture('groups', 'registered')]]);

		$smuggled = ['jform[socialmagick][autoimage_generate]' => 'intro', 'jform[socialmagick][autoimage_template]' => '2'];

		// Control: the Super User is never limited, so the same fields do take effect for them.
		$control = $this->createArticle('E2E Auto Image Control', $smuggled);

		$this->assertStringStartsWith(self::AUTO_DIR . '/', $control['image_intro'] ?? '', 'The positive control failed: the Super User could not request an auto image.');

		$images = $this->createArticle('E2E Auto Image Smuggled', $smuggled, 'manager');

		$this->assertOrKnownIssue(
			empty($images['image_intro'] ?? ''),
			6,
			'A user the Articles plugin bars from OpenGraph settings forced an auto image by posting the hidden jform[socialmagick] fields: '
			. 'Articles::onContentBeforeSave() reads them from the raw request instead of the validated form data.'
		);
	}

	public function testNothingIsGeneratedWhenTheFeatureIsOff(): void
	{
		$images = $this->createArticle('E2E Auto Image Off');

		$this->assertEmpty($images['image_intro'] ?? '');
		$this->assertEmpty($images['image_fulltext'] ?? '');
		$this->assertDirectoryDoesNotExist($this->sitePath(self::AUTO_DIR));
	}

	public function testUnpublishingAnArticleRemovesItsAutoImage(): void
	{
		$this->setComponentParams(['autoimage_generate' => 'intro']);

		$images = $this->createArticle('E2E Auto Image Purge');
		$intro  = (string) ($images['image_intro'] ?? '');

		$this->assertStringStartsWith(self::AUTO_DIR . '/', $intro, 'Setup: no intro image was generated.');

		$path = explode('#', $intro)[0];
		$file = $this->sitePath($path);

		$this->assertFileExists($file);

		$id = (int) $this->db()->value('SELECT id FROM #__content WHERE title = ?', ['E2E Auto Image Purge']);

		// Unpublish through the real back-end form so the save events fire.
		$super                  = $this->superUser();
		$super->followRedirects = true;
		$super->get('administrator/index.php?option=com_content&task=article.edit&id=' . $id);
		$super->followRedirects = false;

		$form = $super->get('administrator/index.php', [
			'option' => 'com_content',
			'view'   => 'article',
			'layout' => 'edit',
			'id'     => $id,
		]);

		$fields = array_merge($this->formFields($form, 'item-form'), [
			'jform[id]'    => (string) $id,
			'jform[state]' => '0',
			'task'         => 'article.save',
		]);

		$super->post(
			'administrator/index.php?option=com_content&view=article&layout=edit&id=' . $id,
			$this->encodeForm($fields)
		);

		$this->assertSame(
			0,
			(int) $this->db()->value('SELECT state FROM #__content WHERE id = ?', [$id]),
			'Setup: the article could not be unpublished.'
		);

		$this->assertFileDoesNotExist($file, 'Unpublishing the article must purge its public auto-generated image.');
	}

	/**
	 * Create an article through the back-end form and return its `images` JSON.
	 *
	 * @param   string       $title  The title.
	 * @param   array        $extra  Extra form fields.
	 * @param   string|null  $role   A back-end role; null for the Super User.
	 *
	 * @return  array
	 */
	private function createArticle(string $title, array $extra = [], ?string $role = null): array
	{
		$super                  = $role === null ? $this->superUser() : $this->backendAs($role);
		$super->followRedirects = true;
		$form                   = $super->get('administrator/index.php', ['option' => 'com_content', 'task' => 'article.add']);
		$super->followRedirects = false;

		$fields = array_merge(
			$this->formFields($form, 'item-form'),
			[
				'jform[title]'       => $title,
				'jform[catid]'       => (string) $this->fixture('categories', 'public'),
				'jform[articletext]' => '<p>Auto image.</p>',
				'jform[state]'       => '1',
				'task'               => 'article.save',
			],
			$extra
		);

		$super->post('administrator/index.php?option=com_content&view=article&layout=edit&id=0', $this->encodeForm($fields));

		$row = $this->db()->row('SELECT images FROM #__content WHERE title = ?', [$title]);

		$this->assertNotNull($row, sprintf('The article "%s" was not saved.', $title));

		return json_decode((string) $row['images'], true) ?: [];
	}
}
