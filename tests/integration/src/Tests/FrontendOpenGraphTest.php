<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;
use Akeeba\SocialMagick\IntegrationTest\SiteProvisioner;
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
		$this->assertNotEmpty($url, 'og:url is missing. ' . $this->ogSummary($page));
		$this->assertStringStartsWith(static::$config->getSiteUrl() . '/', $url);

		// It identifies the page: the article's id is in it (non-SEF or SEF, the id survives either way).
		$this->assertStringContainsString((string) $this->fixture('articles', 'public'), $url);

		$home = $this->meta($this->frontendPage($this->newBrowser()), 'og:url');

		$this->assertNotEmpty($home, 'The home page has no og:url.');
		$this->assertNotSame($home, $url, 'Two different pages share one og:url.');
	}

	public function testOgUrlDropsClickTrackingParameters(): void
	{
		$query = $this->articleQuery('public') + ['utm_source' => 'e2e', 'fbclid' => 'e2eclick'];
		$page  = $this->frontendPage($this->newBrowser(), $query);
		$url   = (string) $this->meta($page, 'og:url');

		$this->assertSame(200, $page->code, $page->summary());
		$this->assertStringStartsWith(static::$config->getSiteUrl() . '/', $url, $this->ogSummary($page));
		$this->assertStringNotContainsString('utm_source', $url);
		$this->assertStringNotContainsString('fbclid', $url);
		// An unescaped & would have been double-escaped by the meta renderer and left "&amp;" in the value.
		$this->assertStringNotContainsString('&amp;', $url);
	}

	public function testOgUrlFollowsTheCanonicalLink(): void
	{
		// Joomla's SEF plugin adds a canonical link only when its "Site Domain" is set, and stores it
		// HTML-escaped. It is a core plugin, so the harness does not restore it: this test does.
		$where    = "type = 'plugin' AND folder = 'system' AND element = 'sef'";
		$original = $this->db()->value("SELECT params FROM #__extensions WHERE $where");
		$params   = json_decode($original ?: '{}', true) ?: [];

		$this->db()->query(
			"UPDATE #__extensions SET params = ? WHERE $where",
			[json_encode(array_merge($params, ['domain' => 'https://canonical.example.org']))]
		);

		try
		{
			$query = $this->articleQuery('public') + ['utm_source' => 'e2e'];
			$page  = $this->frontendPage($this->newBrowser(), $query);
			$url   = (string) $this->meta($page, 'og:url');
		}
		finally
		{
			$this->db()->query("UPDATE #__extensions SET params = ? WHERE $where", [$original]);
		}

		$this->assertSame(200, $page->code, $page->summary());
		$this->assertStringStartsWith('https://canonical.example.org/', $url, $this->ogSummary($page));
		$this->assertStringContainsString('option=com_content&view=article', $url, 'The canonical link was not HTML-decoded.');
		$this->assertStringNotContainsString('utm_source', $url);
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

	public function testAnOgImageSetByAnotherExtensionIsKept(): void
	{
		// A template or an SEO extension sets og:image and og:title before SocialMagick runs. With
		// "Overwrite OpenGraph properties" off (the provisioned default), SocialMagick must keep them, and
		// must not even render an image nobody will see.
		$this->enableOgFixture();
		$this->clearGeneratedImages();

		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));
		$tags = $this->metaTags($page);

		$this->assertSame(200, $page->code, $page->summary());
		$this->assertSame([SiteProvisioner::OG_FIXTURE_TAGS['og:image']], $tags['og:image'] ?? null, $this->ogSummary($page));
		$this->assertSame([SiteProvisioner::OG_FIXTURE_TAGS['og:title']], $tags['og:title'] ?? null, $this->ogSummary($page));

		// Nor may it describe its own image next to someone else's.
		foreach (['og:image:width', 'og:image:height', 'og:image:alt'] as $key)
		{
			$this->assertArrayNotHasKey($key, $tags, $this->ogSummary($page));
		}

		$this->assertSame([], $this->generatedImages(), 'SocialMagick rendered an image it did not use.');
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testOverwriteOpenGraphPropertiesReplacesAnotherExtensionsImage(): void
	{
		$this->setComponentParams(['og_force' => '1']);
		$this->enableOgFixture();
		$this->clearGeneratedImages();

		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('public'));
		$tags = $this->metaTags($page);

		$this->assertSame(200, $page->code, $page->summary());
		$this->assertCount(1, $tags['og:image'] ?? [], 'Expected exactly one og:image. ' . $this->ogSummary($page));
		$this->assertSame(['E2E Public Article'], $tags['og:title'] ?? null, $this->ogSummary($page));

		$image = $this->fetchImage($tags['og:image'][0]);

		$this->assertSame(200, $image['code'], $this->ogSummary($page));
		$this->assertStringStartsWith(self::GENERATED_DIR . '/', $image['path']);
		$this->assertSame(['1200'], $tags['og:image:width'] ?? null);
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testAnUnconfiguredSiteAddsNothingToItsPages(): void
	{
		// A fresh install: com_socialmagick's Options were never saved. By design SocialMagick stays
		// dormant until they are — downstream consumers cache the first og:image they see, so it must
		// not stamp every page with an example template's image (see SiteDefaults).
		$this->replaceComponentParams([]);
		$this->clearGeneratedImages();

		foreach (['home page' => [], 'article' => $this->articleQuery('public')] as $label => $query)
		{
			$page = $this->frontendPage($this->newBrowser(), $query);

			$this->assertSame(200, $page->code, $page->summary());

			$ours = array_values(array_filter(
				array_keys($this->metaTags($page)),
				static fn(string $key): bool => (bool) preg_match('/^(og|twitter|fb):/', $key)
			));

			$this->assertSame([], $ours, sprintf('The %s carries OpenGraph data. %s', $label, $this->ogSummary($page)));
			$this->assertStringNotContainsString('prefix="og:', $page->body, sprintf('The %s carries the og: prefix.', $label));
		}

		$this->assertSame([], $this->generatedImages(), 'An unconfigured site generated images.');
		$this->assertNoSocialMagickPhpErrors();
	}

	public function testOnAnUnconfiguredSiteAnItemOverrideStillApplies(): void
	{
		$this->replaceComponentParams([]);
		$this->clearGeneratedImages();

		// The "override" article sets its own og:title and picks template 4 ("Logo", 1200×630).
		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('override'));

		$this->assertSame(200, $page->code, $page->summary());
		$this->assertSame('E2E custom OpenGraph title', $this->meta($page, 'og:title'), $this->ogSummary($page));

		// Picking a template opts the item in to an image.
		$image = $this->fetchImage((string) $this->meta($page, 'og:image'));

		$this->assertSame(200, $image['code'], $this->ogSummary($page));
		$this->assertSame([1200, 630], [$image['width'], $image['height']]);

		// What the item did not set stays off: the site-wide settings are still dormant.
		$this->assertNull($this->meta($page, 'og:url'), $this->ogSummary($page));
		$this->assertNull($this->meta($page, 'og:site_name'), $this->ogSummary($page));
		$this->assertNull($this->meta($page, 'twitter:card'), $this->ogSummary($page));

		// The page does carry og: tags, so it gets the prefix.
		$this->assertStringContainsString('prefix="og:', $page->body);
		$this->assertNoSocialMagickPhpErrors();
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
