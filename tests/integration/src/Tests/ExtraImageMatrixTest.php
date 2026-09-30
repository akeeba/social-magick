<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The extra image's journey from item data to public og:image pixels.
 *
 * Every image source (article intro image, fulltext image, custom field, template static image) is
 * combined with every shape a stored image reference can take (site-relative path, Joomla Media
 * Manager value with its #joomlaImage:// fragment, http(s) URL, data: URI). Each combination must
 * actually land in the rendered og:image — verified pixel-by-pixel against a control render of the
 * same article with a path that does not exist.
 *
 * The companion rejection cases assert that an absolute server path outside the web root is NOT
 * used, no matter which source carried it (the H2 / known issue #2 fix).
 *
 * @since 3.1.0
 */
class ExtraImageMatrixTest extends AbstractE2ETestCase
{
	private const FIELD_NAME = 'ogimage_e2e';
	private const IMAGE_REL  = 'images/e2e-matrix/red.png';
	private const BOGUS_REL  = 'images/e2e-matrix/bogus.png';

	private int $templateId = 0;
	private string $originalTemplateParams = '';
	private int $fieldId = 0;

	protected function setUp(): void
	{
		parent::setUp();

		// A solid red source image inside the site.
		$this->cli()->run([
			'php', '-r',
			'@mkdir("/var/www/html/images/e2e-matrix", 0755, true);'
			. '$i = imagecreatetruecolor(400, 400);'
			. 'imagefill($i, 0, 0, imagecolorallocate($i, 255, 0, 0));'
			. 'imagepng($i, "/var/www/html/images/e2e-matrix/red.png");',
		]);

		// The custom field the 'custom' source reads, plus its value row for each article.
		$this->fieldId = (int) $this->db()->value(
			"SELECT id FROM #__fields WHERE name = ? AND context = 'com_content.article'",
			[self::FIELD_NAME]
		);

		if ($this->fieldId === 0)
		{
			$this->db()->insert('#__fields', [
				'context'     => 'com_content.article',
				'title'       => 'E2E OG Image',
				'name'        => self::FIELD_NAME,
				'label'       => 'E2E OG Image',
				'type'        => 'media',
				'state'       => 1,
				'required'    => 0,
				'access'      => 1,
				'language'    => '*',
				'params'      => '{}',
				'fieldparams' => '{}',
			]);

			$this->fieldId = (int) $this->db()->value(
				"SELECT id FROM #__fields WHERE name = ? AND context = 'com_content.article'",
				[self::FIELD_NAME]
			);
		}

		// The template the front-end render resolves, and its pristine params for tearDown.
		$this->templateId = $this->resolveTemplateId();
		$this->originalTemplateParams = (string) $this->db()->value(
			'SELECT params FROM #__socialmagick_templates WHERE id = ?',
			[$this->templateId]
		);
	}

	protected function tearDown(): void
	{
		$this->db()->query('DELETE FROM #__fields_values WHERE field_id = ?', [$this->fieldId]);
		$this->db()->query('DELETE FROM #__fields WHERE id = ?', [$this->fieldId]);
		$this->db()->query("DELETE FROM #__content WHERE title LIKE 'E2E Extra Image Matrix%'");
		$this->db()->query(
			'UPDATE #__socialmagick_templates SET params = ? WHERE id = ?',
			[$this->originalTemplateParams, $this->templateId]
		);
		$this->cli()->run(['sh', '-c', 'rm -rf /var/www/html/images/e2e-matrix']);

		parent::tearDown();
	}

	/**
	 * Every source × every acceptable reference shape must render into the public og:image.
	 *
	 * @return  array<string, array{string, string, string}>
	 */
	public static function acceptableCombinations(): array
	{
		$forms = [
			'relative path'       => [self::IMAGE_REL],
			'media manager value' => [self::IMAGE_REL . '#joomlaImage://local-images/e2e-matrix/red.png'],
			'http url'            => ['http://web/' . self::IMAGE_REL],
			'data uri'            => [self::redDataUri()],
		];

		$cases = [];

		foreach (['intro', 'fulltext', 'custom', 'static'] as $source)
		{
			foreach ($forms as $formLabel => [$value])
			{
				$cases[sprintf('%s image via %s', $source, $formLabel)] = [$source, $formLabel, $value];
			}
		}

		return $cases;
	}

	/**
	 * An absolute path outside the web root must never be used, whichever source carried it.
	 *
	 * @return  array<string, array{string}>
	 */
	public static function rejectedSources(): array
	{
		return [
			'intro image'    => ['intro'],
			'fulltext image' => ['fulltext'],
			'custom field'   => ['custom'],
			'static image'   => ['static'],
		];
	}

	#[DataProvider('acceptableCombinations')]
	public function testAnAcceptableImageReferenceIsUsed(string $source, string $formLabel, string $formValue): void
	{
		$articleId = $this->createPublishedArticle($source, $formValue);

		$this->configureTemplate($source, $formValue);
		$this->setSourceValue($source, $articleId, $formValue);

		$red     = $this->averageRedForArticle($articleId);
		$control = $this->averageRedForArticle($articleId, self::BOGUS_REL);

		$this->assertGreaterThan(
			30,
			$red - $control,
			sprintf(
				'The %s source via %s did not reach the og:image (average red %d with the image, %d without).',
				$source,
				$formLabel,
				$red,
				$control
			)
		);
	}

	#[DataProvider('rejectedSources')]
	public function testAnAbsolutePathOutsideTheWebRootIsNotUsed(string $source): void
	{
		$this->cli()->run([
			'php', '-r',
			'@mkdir("/var/e2e-private", 0755, true);'
			. '$i = imagecreatetruecolor(400, 400);'
			. 'imagefill($i, 0, 0, imagecolorallocate($i, 255, 0, 0));'
			. 'imagepng($i, "/var/e2e-private/secret.png");',
		]);

		$outside = '/var/e2e-private/secret.png';

		$articleId = $this->createPublishedArticle($source, $source === 'static' ? $outside : '');

		$this->configureTemplate($source, $outside);
		$this->setSourceValue($source, $articleId, $outside);

		$leaked  = $this->averageRedForArticle($articleId);
		$control = $this->averageRedForArticle($articleId, self::BOGUS_REL);

		$this->assertOrKnownIssue(
			$leaked - $control < 15,
			2,
			sprintf(
				'The %s source made the public og:image contain the pixels of %s, a file outside the web root '
				. '(average red %d with the file, %d without).',
				$source,
				$outside,
				$leaked,
				$control
			)
		);

		$this->cli()->run(['rm', '-rf', '/var/e2e-private']);
	}

	// -----------------------------------------------------------------------
	// Setup helpers.
	// -----------------------------------------------------------------------

	/**
	 * The id of the template the front-end render resolves for an article page.
	 */
	private function resolveTemplateId(): int
	{
		$params = json_decode(
			(string) $this->db()->value("SELECT params FROM #__extensions WHERE element = 'com_socialmagick'"),
			true
		);

		$id = (int) ($params['default_template'] ?? 0);

		if ($id > 0)
		{
			return $id;
		}

		return (int) $this->db()->value('SELECT id FROM #__socialmagick_templates WHERE enabled = 1 ORDER BY id LIMIT 1');
	}

	/**
	 * Submit an article as a front-end Author, then publish it so a guest can view it.
	 */
	private function createPublishedArticle(string $source, string $formValue): int
	{
		$author = $this->frontendAs('author');
		$token  = $author->fetchToken('index.php?option=com_content&view=form&layout=edit');

		$images = ['image_intro' => '', 'image_fulltext' => ''];

		if ($source === 'intro')
		{
			$images['image_intro'] = $formValue;
		}
		elseif ($source === 'fulltext')
		{
			$images['image_fulltext'] = $formValue;
		}

		$author->post('index.php?option=com_content&view=form&layout=edit&a_id=0', http_build_query([
			'jform' => [
				'title'       => 'E2E Extra Image Matrix ' . uniqid(),
				'catid'       => $this->fixture('categories', 'public'),
				'articletext' => '<p>Nothing to see.</p>',
				'images'      => $images,
			],
			'task'  => 'article.save',
			$token  => 1,
		]));

		$id = (int) $this->db()->value(
			"SELECT id FROM #__content WHERE title LIKE 'E2E Extra Image Matrix%' ORDER BY id DESC LIMIT 1"
		);

		$this->assertGreaterThan(0, $id, 'Setup: the Author could not submit the article.');

		$this->db()->query('UPDATE #__content SET state = 1 WHERE id = ?', [$id]);

		return $id;
	}

	/**
	 * Point the template's image source at the given source, and set the static image when relevant.
	 */
	private function configureTemplate(string $source, string $formValue): void
	{
		$params = json_decode($this->originalTemplateParams, true);
		$params = is_array($params) ? $params : [];

		$params['image_source'] = $source;
		$params['image_field']  = self::FIELD_NAME;

		if ($source === 'static')
		{
			$params['static_image'] = $formValue;
		}

		$this->db()->query(
			'UPDATE #__socialmagick_templates SET params = ? WHERE id = ?',
			[json_encode($params), $this->templateId]
		);
	}

	/**
	 * Write the reference value into whichever store the source reads from.
	 */
	private function setSourceValue(string $source, int $articleId, string $value): void
	{
		switch ($source)
		{
			case 'intro':
			case 'fulltext':
				$images = json_decode(
					(string) $this->db()->value('SELECT images FROM #__content WHERE id = ?', [$articleId]),
					true
				);
				$images                                = is_array($images) ? $images : [];
				$images['image_' . $source]            = $value;
				$images['image_' . $source . '_alt']   = '';
				$images['image_' . $source . '_caption'] = '';

				$this->db()->query('UPDATE #__content SET images = ? WHERE id = ?', [json_encode($images), $articleId]);
				break;

			case 'custom':
				$this->db()->query('DELETE FROM #__fields_values WHERE field_id = ? AND item_id = ?', [$this->fieldId, (string) $articleId]);
				$this->db()->insert('#__fields_values', [
					'field_id' => $this->fieldId,
					'item_id'  => (string) $articleId,
					'value'    => json_encode(['imagefile' => $value, 'alt_text' => '']),
				]);
				break;

			case 'static':
				$this->configureTemplate('static', $value);
				break;
		}
	}

	// -----------------------------------------------------------------------
	// Measurement.
	// -----------------------------------------------------------------------

	/**
	 * Render the article as a guest and return the average red channel of its og:image.
	 *
	 * When $override is given the source value is replaced first, so the caller gets a control render
	 * of the exact same article.
	 */
	private function averageRedForArticle(int $articleId, ?string $override = null): int
	{
		if ($override !== null)
		{
			// The template already tells us which source is configured.
			$this->setSourceValue($this->currentSource(), $articleId, $override);
		}

		$this->clearGeneratedImages();

		$page = $this->frontendPage($this->newBrowser(), [
			'option' => 'com_content',
			'view'   => 'article',
			'id'     => $articleId,
			'catid'  => $this->fixture('categories', 'public'),
		]);

		$url = (string) $this->meta($page, 'og:image');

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

	/**
	 * The image_source currently configured on the test template.
	 */
	private function currentSource(): string
	{
		$params = json_decode(
			(string) $this->db()->value('SELECT params FROM #__socialmagick_templates WHERE id = ?', [$this->templateId]),
			true
		);

		return (string) ($params['image_source'] ?? 'intro');
	}

	/**
	 * A solid red 400x400 PNG as a data URI (built on the host; the suite already requires GD here).
	 */
	private static function redDataUri(): string
	{
		$image = imagecreatetruecolor(400, 400);
		imagefill($image, 0, 0, imagecolorallocate($image, 255, 0, 0));

		ob_start();
		imagepng($image);
		$data = ob_get_clean();

		return 'data:image/png;base64,' . base64_encode($data);
	}
}
