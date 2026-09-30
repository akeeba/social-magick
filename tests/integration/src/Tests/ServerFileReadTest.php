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
 * An item's image path must not let its author read files off the server.
 *
 * The "extra image" composited into the OpenGraph image comes from the item's own data (an article's
 * intro/full-text image). SocialMagick opens that path server-side and publishes the rendered result.
 * The fixture is a solid red PNG OUTSIDE the web root; the test compares the average red of the
 * public og:image against a control render whose path points nowhere. If the red shows up, the
 * server read a file the author could never have fetched over HTTP.
 *
 * The author is a stock front-end Author: they may submit (unpublished) articles, nothing more.
 *
 * @since 3.1.0
 */
class ServerFileReadTest extends AbstractE2ETestCase
{
	private const PRIVATE_DIR  = '/var/e2e-private';
	private const PRIVATE_FILE = self::PRIVATE_DIR . '/secret.png';

	protected function setUp(): void
	{
		parent::setUp();

		$this->cli()->run([
			'php', '-r',
			sprintf(
				'@mkdir("%s", 0755, true); $i = imagecreatetruecolor(400, 400); imagefill($i, 0, 0, imagecolorallocate($i, 255, 0, 0)); imagepng($i, "%s"); chmod("%s", 0644);',
				self::PRIVATE_DIR, self::PRIVATE_FILE, self::PRIVATE_FILE
			),
		]);
	}

	protected function tearDown(): void
	{
		$this->db()->query("DELETE FROM #__content WHERE title LIKE 'E2E Server File Read%'");
		$this->cli()->run(['rm', '-rf', self::PRIVATE_DIR]);

		parent::tearDown();
	}

	public function testAnAuthorCannotRenderAServerFileIntoAPublicImage(): void
	{
		$this->assertFalse(
			is_file($this->sitePath('../e2e-private/secret.png')),
			'Setup: the private file must live outside the web root.'
		);

		// 1. The Author submits an article whose full-text image is an absolute server path.
		$author = $this->frontendAs('author');
		$token  = $author->fetchToken('index.php?option=com_content&view=form&layout=edit');

		$author->post('index.php?option=com_content&view=form&layout=edit&a_id=0', http_build_query([
			'jform' => [
				'title'       => 'E2E Server File Read',
				'catid'       => $this->fixture('categories', 'public'),
				'articletext' => '<p>Nothing to see.</p>',
				'images'      => ['image_fulltext' => self::PRIVATE_FILE],
			],
			'task'  => 'article.save',
			$token  => 1,
		]));

		$id = (int) $this->db()->value("SELECT id FROM #__content WHERE title = 'E2E Server File Read'");

		$this->assertGreaterThan(0, $id, 'Setup: the Author could not submit the article.');
		$this->assertStringContainsString(
			'e2e-private',
			(string) $this->db()->value('SELECT images FROM #__content WHERE id = ?', [$id]),
			'Setup: Joomla did not store the image path, so there is nothing to test.'
		);

		// 2. An editor publishes the article (a stock, expected action), then a guest views it. Issue 1
		// made the Featured vector render unpublished items; now that it is fixed the article view is
		// the realistic path — and the Author's absolute path is still sitting in the images field.
		$this->db()->query('UPDATE #__content SET state = 1 WHERE id = ?', [$id]);

		$query   = [
			'option' => 'com_content',
			'view'   => 'article',
			'id'     => $id,
			'catid'  => $this->fixture('categories', 'public'),
		];
		$leaked  = $this->averageRed($query);

		// 3. Control: the same article with a path that does not exist.
		$this->db()->query(
			'UPDATE #__content SET images = ? WHERE id = ?',
			[json_encode(['image_fulltext' => self::PRIVATE_DIR . '/missing.png']), $id]
		);

		$control = $this->averageRed($query);

		$this->assertOrKnownIssue(
			$leaked - $control < 15,
			2,
			sprintf(
				'The public og:image of an Author\'s article contains the pixels of %s, a file outside the web root '
				. '(average red %d with the file, %d without). ParametersRetriever::getOpenGraphImageGeneratorArguments() '
				. 'opens any path the item names.',
				self::PRIVATE_FILE, $leaked, $control
			)
		);
	}

	/**
	 * Load a page as a guest, fetch its og:image and return the image's average red channel.
	 *
	 * @param   array  $query  The page query.
	 *
	 * @return  int
	 */
	private function averageRed(array $query): int
	{
		$this->clearGeneratedImages();

		$page = $this->frontendPage($this->newBrowser(), $query);
		$url  = (string) $this->meta($page, 'og:image');

		$this->assertNotSame('', $url, 'The page has no og:image. ' . $this->ogSummary($page));

		$image = @imagecreatefromstring($this->newBrowser()->get($url)->body);

		$this->assertNotFalse($image, 'The og:image could not be decoded.');

		$sum   = 0;
		$count = 0;

		for ($x = 0; $x < imagesx($image); $x += 10)
		{
			for ($y = 0; $y < imagesy($image); $y += 10)
			{
				$sum += (imagecolorat($image, $x, $y) >> 16) & 0xFF;
				$count++;
			}
		}

		return intdiv($sum, max($count, 1));
	}
}
