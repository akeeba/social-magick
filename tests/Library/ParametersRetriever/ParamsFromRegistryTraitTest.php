<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickTests\Library\ParametersRetriever;

use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ParamsFromRegistryTrait;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ParamsFromRegistryTrait::getParamsFromRegistry()
 *
 * The fix for the category OG options bug hinges on this method using the correct namespace string.
 * When called with `'socialmagick.'` (no content-type prefix), keys stored under
 * `socialmagick.category_og_title` are not found and the default is returned instead. Passing
 * `'socialmagick.category_'` as the namespace makes the method find those keys correctly.
 */
class ParamsFromRegistryTraitTest extends TestCase
{
	/**
	 * A test double that exposes ParamsFromRegistryTrait's private method via a public wrapper.
	 */
	private object $subject;

	protected function setUp(): void
	{
		$this->subject = new class {
			use ParamsFromRegistryTrait;

			public function read(Registry $params, string $namespace = 'socialmagick.'): array
			{
				return $this->getParamsFromRegistry($params, $namespace);
			}
		};
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Correct namespace reads
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_reads_unprefixed_keys_with_default_namespace(): void
	{
		$registry = new Registry();
		$registry->set('socialmagick.og_title', '1');

		$result = $this->subject->read($registry, 'socialmagick.');

		$this->assertSame('1', $result['og_title']);
	}

	#[Test]
	public function it_reads_category_prefixed_keys(): void
	{
		$registry = new Registry();
		$registry->set('socialmagick.category_og_title', '1');

		$result = $this->subject->read($registry, 'socialmagick.category_');

		$this->assertSame('1', $result['og_title']);
	}

	#[Test]
	public function it_reads_article_prefixed_keys(): void
	{
		$registry = new Registry();
		$registry->set('socialmagick.article_og_title', '1');

		$result = $this->subject->read($registry, 'socialmagick.article_');

		$this->assertSame('1', $result['og_title']);
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Namespace mismatch — the original bug and its mirror
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_falls_back_to_default_when_namespace_mismatches(): void
	{
		// This is the critical regression test. It documents the original bug:
		// category keys stored as `socialmagick.category_og_title` were not found when
		// `getParamsFromRegistry()` was called with the plain `'socialmagick.'` namespace.
		// The fix adds the `'category_'` prefix to the namespace argument.
		$registry = new Registry();
		$registry->set('socialmagick.category_og_title', '1');

		$result = $this->subject->read($registry, 'socialmagick.');

		$this->assertSame('-1', $result['og_title'],
			'A category-prefixed key must not be found when no prefix is given; the default must be returned.');
	}

	#[Test]
	public function it_falls_back_to_default_when_prefix_mismatches(): void
	{
		// Mirror of the above: an unprefixed key is not found when the category prefix is given.
		$registry = new Registry();
		$registry->set('socialmagick.og_title', '1');

		$result = $this->subject->read($registry, 'socialmagick.category_');

		$this->assertSame('-1', $result['og_title'],
			'An unprefixed key must not be found when the category prefix is given; the default must be returned.');
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Full defaults returned for empty registry
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_returns_all_defaults_for_empty_registry(): void
	{
		$registry = new Registry();

		$result = $this->subject->read($registry, 'socialmagick.');

		$expected = [
			'override'              => '0',
			'generate_images'       => '-1',
			'template'              => '',
			'custom_text'           => '',
			'use_article'           => '1',
			'use_title'             => '1',
			'image_source'          => '',
			'image_field'           => '',
			'og_force'              => '-1',
			'override_og'           => '0',
			'og_title'              => '-1',
			'og_title_custom'       => '',
			'og_description'        => '-1',
			'og_description_custom' => '',
			'og_url'                => '-1',
			'og_site_name'          => '-1',
			'static_image'          => '',
			'twitter_card'          => '-1',
			'twitter_site'          => '',
			'twitter_creator'       => '',
			'fb_app_id'             => '',
			'autoimage_generate'    => -1,
			'autoimage_template'    => '',
		];

		$this->assertSame($expected, $result);
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// All keys map correctly for the category prefix
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_reads_all_keys_correctly_for_category_prefix(): void
	{
		$registry = new Registry();
		$registry->set('socialmagick.category_override', '1');
		$registry->set('socialmagick.category_generate_images', '1');
		$registry->set('socialmagick.category_template', 'mytemplate');
		$registry->set('socialmagick.category_og_title', '1');
		$registry->set('socialmagick.category_og_description', '1');
		$registry->set('socialmagick.category_og_url', '1');
		$registry->set('socialmagick.category_og_site_name', '1');
		$registry->set('socialmagick.category_twitter_card', '1');
		$registry->set('socialmagick.category_twitter_site', '@cathandle');
		$registry->set('socialmagick.category_fb_app_id', '987654321');

		$result = $this->subject->read($registry, 'socialmagick.category_');

		$this->assertSame('1', $result['override']);
		$this->assertSame('1', $result['generate_images']);
		$this->assertSame('mytemplate', $result['template']);
		$this->assertSame('1', $result['og_title']);
		$this->assertSame('1', $result['og_description']);
		$this->assertSame('1', $result['og_url']);
		$this->assertSame('1', $result['og_site_name']);
		$this->assertSame('1', $result['twitter_card']);
		$this->assertSame('@cathandle', $result['twitter_site']);
		$this->assertSame('987654321', $result['fb_app_id']);
	}
}
