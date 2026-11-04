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

/**
 * The front-end "OpenGraph preview" button.
 *
 * With "Show OpenGraph preview link" on, plg_system_socialmagick appends a floating button and a
 * preview dialog to the page for users whose view levels include the configured one (Special, by
 * default). Everyone else must get a page without it.
 *
 * @since 3.1.0
 */
class PreviewButtonTest extends AbstractE2ETestCase
{
	private const BUTTON = 'id="plg_system_socialmagic_btn"';

	protected function setUp(): void
	{
		parent::setUp();

		// Special (3): Joomla grants it to Author, Manager and Super Users out of the box.
		$this->setComponentParams(['debuglink' => '1', 'fepreview_accesslevel' => '3']);
	}

	public function testUsersWithTheAccessLevelSeeTheButton(): void
	{
		foreach (['author', 'admin'] as $role)
		{
			$page = $this->frontendPage($this->frontendAs($role), $this->articleQuery('public'));

			$this->assertStringContainsString(self::BUTTON, $page->body, sprintf("'%s' has the Special view level but gets no preview button.", $role));
		}

		$this->assertNoSocialMagickPhpErrors();
	}

	public function testUsersWithoutTheAccessLevelDoNotSeeTheButton(): void
	{
		$this->assertStringNotContainsString(self::BUTTON, $this->frontendPage($this->newBrowser(), $this->articleQuery('public'))->body, 'A guest sees the preview button.');
		$this->assertStringNotContainsString(self::BUTTON, $this->frontendPage($this->frontendAs('alice'), $this->articleQuery('public'))->body, 'A Registered user sees the preview button.');
	}

	public function testTheButtonIsOffByDefault(): void
	{
		$this->setComponentParams(['debuglink' => '0']);

		$this->assertStringNotContainsString(self::BUTTON, $this->frontendPage($this->frontendAs('admin'), $this->articleQuery('public'))->body);
	}

	public function testThePreviewShowsWhatTheTagsSay(): void
	{
		$page = $this->frontendPage($this->frontendAs('admin'), $this->articleQuery('public'));

		$preview = $this->previewDialog($page);

		$this->assertStringContainsString('E2E Public Article', $preview);
		$this->assertStringContainsString('E2E public meta description', $preview);
		$this->assertStringContainsString(
			htmlentities((string) $this->meta($page, 'og:image'), encoding: 'UTF-8'),
			$preview,
			'The preview does not show the og:image the page actually carries.'
		);
	}

	public function testThePreviewFallsBackToTheTwitterImage(): void
	{
		// A page whose only image tag is a twitter:image set by another extension: SocialMagick renders
		// no image of its own, and nothing sets og:image. Twitter tags are <meta name>, not <meta property>.
		$twitterImage = 'https://seo-extension.example.com/images/twitter-only.png';

		$this->setComponentParams(['generate_images' => '0']);
		$this->enableOgFixture([], ['twitter:image' => $twitterImage]);

		$page  = $this->frontendPage($this->frontendAs('admin'), $this->articleQuery('public'));
		$xpath = $this->xpath($page);

		$this->assertSame(200, $page->code, $page->summary());
		$this->assertSame(0, $xpath->query('//meta[@property="og:image"]')->length, $this->ogSummary($page));
		$this->assertSame(
			$twitterImage,
			$xpath->query('//meta[@name="twitter:image"]')->item(0)?->getAttribute('content'),
			$this->ogSummary($page)
		);

		$this->assertStringContainsString(
			'<img src="' . htmlspecialchars($twitterImage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"',
			$this->previewDialog($page),
			'The preview does not fall back to the twitter:image when the page has no og:image.'
		);
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testThePreviewEscapesTheItemText(): void
	{
		$id = $this->fixture('articles', 'public');

		$this->db()->query(
			'UPDATE #__content SET metadesc = ? WHERE id = ?',
			['E2E "quoted" <img src=x onerror=alert(1)> description', $id]
		);

		try
		{
			$preview = $this->previewDialog($this->frontendPage($this->frontendAs('admin'), $this->articleQuery('public')));

			$this->assertStringNotContainsString('<img src=x', $preview, 'The preview dialog renders the meta description unescaped.');
			$this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $preview);
		}
		finally
		{
			$this->db()->query("UPDATE #__content SET metadesc = 'E2E public meta description' WHERE id = ?", [$id]);
		}
	}

	private function previewDialog(Response $page): string
	{
		$start = strpos($page->body, 'id="plg_system_socialmagic_preview"');

		$this->assertNotFalse($start, 'The page has no preview dialog.');

		return substr($page->body, $start);
	}
}
