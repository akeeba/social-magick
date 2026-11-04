<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickTests\Library\ParametersRetriever;

use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\InheritanceAwareMergeTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ParamsFromRegistryTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\SiteDefaults;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The site-wide starting point of the OpenGraph parameters: dormant until the Options are saved,
 * config.xml's defaults for keys the saved Options lack.
 */
class SiteDefaultsTest extends TestCase
{
	/**
	 * The item-level defaults, as ParametersRetriever has them.
	 */
	private static function hardDefaults(): array
	{
		$host = new class {
			use ParamsFromRegistryTrait;

			public function get(): array
			{
				return $this->defaultParameters;
			}
		};

		return $host->get();
	}

	/**
	 * Merge item overrides over a base the way ParametersRetriever does.
	 */
	private static function merge(array $source, array $overrides): array
	{
		$host = new class {
			use InheritanceAwareMergeTrait {
				inheritanceAwareMerge as public;
			}
		};

		return $host->inheritanceAwareMerge($source, $overrides);
	}

	#[Test]
	public function neverSavedOptionsAreNotConfigured(): void
	{
		$this->assertFalse(SiteDefaults::isConfigured([]));
		$this->assertFalse(SiteDefaults::isConfigured(new Registry()));
		// A stray key written by something else is not a saved Options form.
		$this->assertFalse(SiteDefaults::isConfigured(['textdebug' => '0']));
	}

	#[Test]
	public function savedOptionsAreConfigured(): void
	{
		$this->assertTrue(SiteDefaults::isConfigured(['generate_images' => '0']));
		$this->assertTrue(SiteDefaults::isConfigured(new Registry(['generate_images' => '1'])));
	}

	#[Test]
	public function anUnconfiguredSiteStartsWithEverythingOff(): void
	{
		$base = SiteDefaults::base(self::hardDefaults(), []);

		$this->assertSame('0', $base['generate_images']);
		$this->assertSame('', $base['template']);

		foreach (['og_force', 'og_title', 'og_description', 'og_url', 'og_site_name', 'twitter_card'] as $key)
		{
			// Strictly 0, not '-1' (inherit): '-1' is truthy, and in OGTagsHelper's twitter_card switch
			// it matches no case, so the og: → twitter: copying still runs.
			$this->assertSame(0, (int) $base[$key], $key);
		}

		foreach (['twitter_site', 'twitter_creator', 'fb_app_id'] as $key)
		{
			$this->assertSame('', $base[$key], $key);
		}
	}

	#[Test]
	public function aStrayKeyDoesNotWakeAnUnconfiguredSite(): void
	{
		$base = SiteDefaults::base(self::hardDefaults(), ['textdebug' => '1']);

		$this->assertSame('0', $base['generate_images']);
		$this->assertSame('0', $base['og_title']);
	}

	#[Test]
	public function aConfiguredSiteUsesItsSavedOptions(): void
	{
		$base = SiteDefaults::base(
			self::hardDefaults(),
			['generate_images' => '0', 'og_title' => '2', 'og_title_custom' => 'Mine', 'og_force' => '1']
		);

		$this->assertSame('0', $base['generate_images']);
		$this->assertSame('2', $base['og_title']);
		$this->assertSame('Mine', $base['og_title_custom']);
		$this->assertSame('1', $base['og_force']);
	}

	#[Test]
	public function optionsSavedBeforeAKeyExistedGetItsDocumentedDefault(): void
	{
		// og_force arrived in 3.0.2. Options saved before then lack it, and the item-level fallback
		// '-1' used to be cast to TRUE, forcing every tag over the template's.
		$base = SiteDefaults::base(self::hardDefaults(), ['generate_images' => '1', 'og_title' => '1']);

		$this->assertSame('0', $base['og_force']);
		$this->assertSame('1', $base['og_url']);
		$this->assertSame('2', $base['twitter_card']);
	}

	#[Test]
	public function theConfiguredFallbacksMatchConfigXml(): void
	{
		$xml = simplexml_load_file(__DIR__ . '/../../../component/backend/config.xml');

		$this->assertNotFalse($xml);

		foreach (SiteDefaults::CONFIGURED as $key => $value)
		{
			$fields = $xml->xpath(sprintf('//field[@name="%s"]', $key));

			$this->assertCount(1, $fields, sprintf('config.xml has no single "%s" field.', $key));
			$this->assertSame((string) $fields[0]['default'], $value, sprintf('The fallback for "%s" differs from config.xml.', $key));
		}
	}

	#[Test]
	public function theMarkerIsAnOptionsField(): void
	{
		$xml = simplexml_load_file(__DIR__ . '/../../../component/backend/config.xml');

		$this->assertCount(1, $xml->xpath(sprintf('//field[@name="%s"]', SiteDefaults::CONFIGURED_MARKER)));
	}

	#[Test]
	public function anItemOverrideStillAppliesOnAnUnconfiguredSite(): void
	{
		$params = self::merge(
			SiteDefaults::base(self::hardDefaults(), []),
			['og_title' => '2', 'og_title_custom' => 'Item title', 'og_url' => '-1', 'template' => '-1']
		);
		$params = SiteDefaults::applyItemTemplateOptIn($params, false);

		$this->assertSame('2', $params['og_title']);
		$this->assertSame('Item title', $params['og_title_custom']);
		// Inherited, so still off.
		$this->assertSame('0', $params['og_url']);
		// No template picked: no image.
		$this->assertSame('0', $params['generate_images']);
	}

	public static function provideTemplateChoices(): array
	{
		return [
			'not set'      => ['', '0'],
			'inherit'      => ['-1', '0'],
			'zero'         => ['0', '0'],
			'not a number' => ['abc', '0'],
			'template 3'   => ['3', '1'],
			'template int' => [4, '1'],
		];
	}

	#[Test]
	#[DataProvider('provideTemplateChoices')]
	public function anItemPickingATemplateOptsInOnAnUnconfiguredSite($template, string $expected): void
	{
		$params = self::merge(SiteDefaults::base(self::hardDefaults(), []), ['template' => $template]);

		$this->assertSame($expected, SiteDefaults::applyItemTemplateOptIn($params, false)['generate_images']);
	}

	#[Test]
	public function theOptInNeverTouchesAConfiguredSite(): void
	{
		// "Generate images: No" is an explicit site-wide choice; an item template does not override it.
		$params = self::merge(SiteDefaults::base(self::hardDefaults(), ['generate_images' => '0']), ['template' => '3']);

		$this->assertSame('0', SiteDefaults::applyItemTemplateOptIn($params, true)['generate_images']);
	}
}
