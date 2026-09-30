<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What a visitor — or a social network's crawler — gets from the front-end.
 *
 * The request flow under test: plg_system_socialmagick's onBeforeRender asks the content plugins for
 * the current item's parameters, title, description and image, renders (or reuses) an image through
 * ImageGenerator, and OGTagsHelper writes the meta tags; onAfterRender adds the `og:` prefix to the
 * <html> tag. Every assertion here is made on the rendered page and on the image file its og:image
 * points to, fetched over HTTP.
 *
 * @since 3.1.0
 */
class FrontendOpenGraphTest extends AbstractE2ETestCase
{
	public function testTheHomePageGetsOpenGraphTagsAndAGeneratedImage(): void
	{
		$page = $this->frontendPage($this->newBrowser());

		$this->assertSame(200, $page->code, $page->summary());

		$tags = $this->metaTags($page);

		$this->assertSame(['SocialMagick End-to-End'], $tags['og:site_name'] ?? null, $this->ogSummary($page));
		$this->assertSame(['summary_large_image'], $tags['twitter:card'] ?? null, $this->ogSummary($page));
		$this->assertCount(1, $tags['og:image'] ?? [], 'Expected exactly one og:image. ' . $this->ogSummary($page));

		// Template 1 ("Overlay") is the configured default, and it is 1200×640.
		$this->assertSame(['1200'], $tags['og:image:width'] ?? null);
		$this->assertSame(['640'], $tags['og:image:height'] ?? null);

		$image = $this->fetchImage($tags['og:image'][0]);

		$this->assertSame(200, $image['code'], 'The og:image URL is not reachable.');
		$this->assertSame('image/jpeg', $image['mime']);
		$this->assertSame([1200, 640], [$image['width'], $image['height']], 'The image does not match its declared size.');
		$this->assertStringStartsWith(self::GENERATED_DIR . '/', $image['path']);
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testTheHtmlRootCarriesTheOpenGraphNamespacePrefix(): void
	{
		$page = $this->frontendPage($this->newBrowser());

		$this->assertMatchesRegularExpression('#<html\b[^>]*\bprefix="og: http://ogp\.me/ns\#"#', $page->body);
		$this->assertSame(1, substr_count($page->body, 'prefix="og:'), 'The og: prefix was added more than once.');
	}

	public function testTheOgPrefixCanBeTurnedOff(): void
	{
		$this->setComponentParams(['add_og_declaration' => '0']);

		$page = $this->frontendPage($this->newBrowser());

		$this->assertStringNotContainsString('prefix="og:', $page->body);
		// Turning the declaration off must not turn the tags off.
		$this->assertNotNull($this->meta($page, 'og:image'));
	}

	public function testAnArticlePageDescribesTheArticle(): void
	{
		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$this->assertSame(200, $page->code, $page->summary());
		$this->assertSame('E2E Public Article', $this->meta($page, 'og:title'), $this->ogSummary($page));
		$this->assertSame('E2E public meta description', $this->meta($page, 'og:description'), $this->ogSummary($page));
		// The rendered text is the article title, and og:image:alt says so.
		$this->assertSame('E2E Public Article', $this->meta($page, 'og:image:alt'), $this->ogSummary($page));

		// Twitter mirrors OpenGraph.
		$this->assertSame($this->meta($page, 'og:title'), $this->meta($page, 'twitter:title'));
		$this->assertSame($this->meta($page, 'og:image'), $this->meta($page, 'twitter:image'));

		$image = $this->fetchImage($this->meta($page, 'og:image'));

		$this->assertSame(200, $image['code']);
		$this->assertSame([1200, 640], [$image['width'], $image['height']]);
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testEveryPageGetsAnOgUrl(): void
	{
		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));
		$url  = $this->meta($page, 'og:url');

		// og:url is one of the four properties the OpenGraph protocol requires, and og_url defaults to
		// "Yes" in the component Options.
		$this->assertOrKnownIssue(
			!empty($url),
			8,
			'og:url is never emitted: OGTagsHelper::applyOpenGraphURL() uses HtmlDocument::getBase(), which is empty on Joomla 4+.'
		);

		$this->assertStringStartsWith(static::$config->getSiteUrl() . '/', $url);
	}

	public function testAnItemOverrideChangesTheTemplateAndTheTitle(): void
	{
		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('override'));

		$this->assertSame(200, $page->code, $page->summary());
		$this->assertSame('E2E custom OpenGraph title', $this->meta($page, 'og:title'), $this->ogSummary($page));
		$this->assertSame('@e2esite', $this->meta($page, 'twitter:site'), $this->ogSummary($page));

		// Template 4 ("Logo") is 1200×630, unlike the default template's 1200×640.
		$image = $this->fetchImage($this->meta($page, 'og:image'));

		$this->assertSame([1200, 630], [$image['width'], $image['height']], 'The item-level template override was not applied.');
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testTheSameInputsReuseTheSameImage(): void
	{
		$this->clearGeneratedImages();

		$first  = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));
		$files  = $this->generatedImages();
		$second = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$this->assertCount(1, $files, 'The first request should have generated exactly one image.');
		$this->assertSame(
			parse_url($this->meta($first, 'og:image'), PHP_URL_PATH),
			parse_url($this->meta($second, 'og:image'), PHP_URL_PATH)
		);
		$this->assertSame($files, $this->generatedImages(), 'The second request generated a new image instead of reusing it.');
	}

	public static function rendererProvider(): array
	{
		return [
			'GD'      => ['gd'],
			'Imagick' => ['imagick'],
		];
	}

	#[DataProvider('rendererProvider')]
	public function testEachRendererProducesAValidImage(string $library): void
	{
		$this->clearGeneratedImages();
		$this->setComponentParams(['library' => $library]);

		// The Override article uses template 4, which layers a static PNG with 50% opacity over a
		// solid colour: that exercises compositing and alpha, not just text.
		foreach (['public', 'override'] as $article)
		{
			$page  = $this->frontendPage($this->newBrowser(), $this->articleQuery($article));
			$image = $this->fetchImage((string) $this->meta($page, 'og:image'));

			$this->assertNotServerError($page);
			$this->assertSame(200, $image['code'], sprintf('%s produced no image for the %s article.', $library, $article));
			$this->assertSame('image/jpeg', $image['mime']);
		}

		$this->assertNoSocialMagickPhpErrors($library);
	}

	public static function imageTypeProvider(): array
	{
		return [
			'JPEG' => ['jpg', 'image/jpeg'],
			'PNG'  => ['png', 'image/png'],
			'WebP' => ['webp', 'image/webp'],
		];
	}

	#[DataProvider('imageTypeProvider')]
	public function testTheImageTypeOptionIsHonoured(string $type, string $mime): void
	{
		$this->setComponentParams(['imagetype' => $type]);

		$page  = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));
		$image = $this->fetchImage((string) $this->meta($page, 'og:image'));

		$this->assertStringEndsWith('.' . $type, $image['path']);
		$this->assertSame(200, $image['code']);
		$this->assertSame($mime, $image['mime']);
	}

	public function testTurningImageGenerationOffKeepsTheOtherTags(): void
	{
		$this->setComponentParams(['generate_images' => '0']);

		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$this->assertNull($this->meta($page, 'og:image'), $this->ogSummary($page));
		$this->assertSame('E2E Public Article', $this->meta($page, 'og:title'), $this->ogSummary($page));
	}

	public function testTurningTitleAndDescriptionOffRemovesThem(): void
	{
		$this->setComponentParams(['og_title' => '0', 'og_description' => '0', 'twitter_card' => '0']);

		$tags = $this->metaTags($this->frontendPage($this->newBrowser(), $this->articleQuery('public')));

		$this->assertArrayNotHasKey('og:title', $tags);
		$this->assertArrayNotHasKey('og:description', $tags);
		$this->assertArrayNotHasKey('twitter:card', $tags);
		$this->assertArrayNotHasKey('twitter:title', $tags);
	}

	public function testCustomTitleAndDescriptionFromTheOptions(): void
	{
		$this->setComponentParams([
			'og_title'              => '2',
			'og_title_custom'       => 'E2E Site-wide Title',
			'og_description'        => '2',
			'og_description_custom' => 'E2E Site-wide Description',
			'fb_app_id'             => '1234567890',
		]);

		$page = $this->frontendPage($this->newBrowser());

		$this->assertSame('E2E Site-wide Title', $this->meta($page, 'og:title'));
		$this->assertSame('E2E Site-wide Description', $this->meta($page, 'og:description'));
		$this->assertSame('1234567890', $this->meta($page, 'fb:app_id'));
	}

	public function testUnsavedOptionsBehaveLikeTheDocumentedDefaults(): void
	{
		// A fresh install: the package installer never writes com_socialmagick's params, so they stay
		// empty until an administrator happens to open Options and click Save. config.xml documents
		// "Generate images: Yes" and "OpenGraph title: Yes" as the defaults.
		$this->replaceComponentParams([]);

		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$this->assertNotServerError($page);
		$this->assertOrKnownIssue(
			$this->meta($page, 'og:image') !== null && $this->meta($page, 'og:title') !== null,
			7,
			"Until Options is saved once, no og:image or og:title is emitted: the code's fallback defaults are '-1' (inherit), not config.xml's. "
			. $this->ogSummary($page)
		);
	}

	public function testDisablingTheComponentSilencesTheSystemPlugin(): void
	{
		$this->db()->query("UPDATE #__extensions SET enabled = 0 WHERE type = 'component' AND element = 'com_socialmagick'");

		try
		{
			$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

			$this->assertSame(200, $page->code, $page->summary());
			$this->assertNull($this->meta($page, 'og:image'));
			$this->assertStringNotContainsString('prefix="og:', $page->body);
		}
		finally
		{
			$this->db()->query("UPDATE #__extensions SET enabled = 1 WHERE type = 'component' AND element = 'com_socialmagick'");
		}
	}

	public function testNonHtmlDocumentsAreLeftAlone(): void
	{
		$browser = $this->newBrowser();
		$feed    = $browser->get('index.php', ['option' => 'com_content', 'view' => 'featured', 'format' => 'feed', 'type' => 'rss']);

		$this->assertNotServerError($feed);
		$this->assertSame(200, $feed->code, $feed->summary());
		$this->assertStringNotContainsString('og:image', $feed->body);
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testACategoryPageRendersWithoutPhpErrors(): void
	{
		$page = $this->frontendPage($this->newBrowser(), [
			'option' => 'com_content',
			'view'   => 'category',
			'id'     => $this->fixture('categories', 'public'),
		]);

		$this->assertNotServerError($page);
		$this->assertSame(200, $page->code, $page->summary());
		$this->assertSame('E2E Public Category', $this->meta($page, 'og:image:alt'), $this->ogSummary($page));
		$this->assertNoSocialMagickPhpErrors('Viewing a category runs plg_socialmagick_categories::onSocialMagickGetOGOptionsPrefix().');
	}

	public function testAContactPageDescribesTheContact(): void
	{
		$page = $this->frontendPage($this->newBrowser(), [
			'option' => 'com_contact',
			'view'   => 'contact',
			'id'     => $this->fixture('contacts', 'public'),
			'catid'  => $this->fixture('categories', 'contacts'),
		]);

		$this->assertNotServerError($page);
		$this->assertSame(200, $page->code, $page->summary());
		$this->assertSame('E2E Public Contact', $this->meta($page, 'og:image:alt'), $this->ogSummary($page));
		$this->assertSame('E2E public contact meta', $this->meta($page, 'og:description'), $this->ogSummary($page));
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testAMissingGeneratedImagesFolderIsRecreated(): void
	{
		// The folder is not part of the installed package; it only exists once something created it.
		$this->cli()->run(['rm', '-rf', '/var/www/html/' . self::GENERATED_DIR]);

		$page  = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));
		$image = $this->fetchImage((string) $this->meta($page, 'og:image'));

		$this->assertNotServerError($page);
		$this->assertSame(200, $image['code'], 'No image could be served after the folder was removed. ' . $this->ogSummary($page));
	}
}
