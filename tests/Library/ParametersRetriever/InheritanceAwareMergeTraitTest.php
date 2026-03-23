<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickTests\Library\ParametersRetriever;

use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\InheritanceAwareMergeTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for InheritanceAwareMergeTrait
 *
 * The `inheritanceAwareMerge` method merges category/article/menu item parameter overrides into the global
 * parameters. The rules are:
 *
 * - Only specific keys are considered valid overrides (template, og_*, twitter_*, fb_*, autoimage_*).
 * - A value of -1 (or any numeric value < 0) means "inherit from the parent" and must NOT be applied.
 * - An empty string means "not configured / inherit" for text-only fields (twitter_site, fb_app_id, etc.)
 *   and must NOT override the global value. Joomla provides no separate "inherit" sentinel for text fields;
 *   leaving the field blank is the only way to signal "use the parent/global value".
 * - The condition `$newValue === '' || $newValue < 0` correctly filters both signals.
 */
class InheritanceAwareMergeTraitTest extends TestCase
{
	/**
	 * A test double that exposes InheritanceAwareMergeTrait's private method via a public wrapper.
	 */
	private object $subject;

	protected function setUp(): void
	{
		$this->subject = new class {
			use InheritanceAwareMergeTrait;

			public function merge(array $source, array $overrides): array
			{
				return $this->inheritanceAwareMerge($source, $overrides);
			}
		};
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Basic override behaviour
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_applies_a_valid_numeric_override(): void
	{
		$result = $this->subject->merge(
			['og_title' => '1'],
			['og_title' => '2']
		);

		$this->assertSame('2', $result['og_title']);
	}

	#[Test]
	public function it_applies_zero_as_a_valid_override(): void
	{
		// 0 means "disable", not "inherit". It must be applied.
		$result = $this->subject->merge(
			['og_url' => '1'],
			['og_url' => '0']
		);

		$this->assertSame('0', $result['og_url']);
	}

	#[Test]
	public function it_applies_a_non_empty_text_override(): void
	{
		$result = $this->subject->merge(
			['twitter_site' => '@global'],
			['twitter_site' => '@category']
		);

		$this->assertSame('@category', $result['twitter_site']);
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Inherit (negative) values must NOT override
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_does_not_apply_string_minus_one_as_override(): void
	{
		// '-1' is the "inherit" sentinel for dropdown/radio fields and must not override the source value.
		$result = $this->subject->merge(
			['og_title' => '1'],
			['og_title' => '-1']
		);

		$this->assertSame('1', $result['og_title']);
	}

	#[Test]
	public function it_does_not_apply_integer_minus_one_as_override(): void
	{
		$result = $this->subject->merge(
			['twitter_card' => '2'],
			['twitter_card' => -1]
		);

		$this->assertSame('2', $result['twitter_card']);
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Empty string must NOT override the global value (it means "not configured / inherit")
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_keeps_global_twitter_site_when_category_override_is_empty_string(): void
	{
		// An empty twitter_site at category level means "not configured; keep the global value".
		// It must NOT clear the globally-configured handle.
		$result = $this->subject->merge(
			['twitter_site' => '@globalhandle'],
			['twitter_site' => '']
		);

		$this->assertSame('@globalhandle', $result['twitter_site'],
			'An empty string for twitter_site must keep the globally-set value, not clear it.');
	}

	#[Test]
	public function it_keeps_global_twitter_creator_when_category_override_is_empty_string(): void
	{
		$result = $this->subject->merge(
			['twitter_creator' => '@globalcreator'],
			['twitter_creator' => '']
		);

		$this->assertSame('@globalcreator', $result['twitter_creator'],
			'An empty string for twitter_creator must keep the globally-set value, not clear it.');
	}

	#[Test]
	public function it_keeps_global_fb_app_id_when_category_override_is_empty_string(): void
	{
		$result = $this->subject->merge(
			['fb_app_id' => '123456789'],
			['fb_app_id' => '']
		);

		$this->assertSame('123456789', $result['fb_app_id'],
			'An empty string for fb_app_id must keep the globally-set value, not clear it.');
	}

	#[Test]
	public function it_keeps_global_og_title_custom_when_category_override_is_empty_string(): void
	{
		$result = $this->subject->merge(
			['og_title_custom' => 'Global custom title'],
			['og_title_custom' => '']
		);

		$this->assertSame('Global custom title', $result['og_title_custom'],
			'An empty string for og_title_custom must keep the globally-set value, not clear it.');
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Only valid keys are overridden
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_does_not_apply_override_for_non_og_key(): void
	{
		// 'generate_images' is not a valid key for category-level overrides.
		$result = $this->subject->merge(
			['generate_images' => '1'],
			['generate_images' => '0']
		);

		$this->assertSame('1', $result['generate_images']);
	}

	#[Test]
	public function it_does_not_apply_override_for_override_key(): void
	{
		$result = $this->subject->merge(
			['override' => '0'],
			['override' => '1']
		);

		$this->assertSame('0', $result['override']);
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Null values in overrides (from getCategoryParameters) are silently skipped
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_skips_null_override_values(): void
	{
		// getCategoryParameters returns null for keys the category did not explicitly configure.
		// Null must not overwrite a global value.
		$result = $this->subject->merge(
			['og_title' => '1', 'twitter_card' => '2'],
			['og_title' => '2', 'twitter_card' => null]
		);

		$this->assertSame('2', $result['og_title']);
		$this->assertSame('2', $result['twitter_card'], 'Null override must not clear a global value.');
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// autoimage_* keys are valid overrides
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_applies_autoimage_override(): void
	{
		$result = $this->subject->merge(
			['autoimage_generate' => 'never'],
			['autoimage_generate' => 'always']
		);

		$this->assertSame('always', $result['autoimage_generate']);
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Data-provider driven tests for common override scenarios
	// ------------------------------------------------------------------------------------------------------------ //

	public static function overrideScenarioProvider(): array
	{
		return [
			'og_title inherit'             => [['og_title' => '1'],            ['og_title' => '-1'],       'og_title',      '1'],
			'og_title custom'              => [['og_title' => '1'],            ['og_title' => '2'],        'og_title',      '2'],
			'og_title disable'             => [['og_title' => '1'],            ['og_title' => '0'],        'og_title',      '0'],
			'twitter_card inherit'         => [['twitter_card' => '2'],        ['twitter_card' => '-1'],   'twitter_card',  '2'],
			'twitter_card summary'         => [['twitter_card' => '2'],        ['twitter_card' => '1'],    'twitter_card',  '1'],
			'og_url disable'               => [['og_url' => '1'],              ['og_url' => '0'],          'og_url',        '0'],
			'og_url enable'                => [['og_url' => '0'],              ['og_url' => '1'],          'og_url',        '1'],
			'og_site_name disable'         => [['og_site_name' => '1'],        ['og_site_name' => '0'],    'og_site_name',  '0'],
			'template override'            => [['template' => '1'],            ['template' => '3'],        'template',      '3'],
			'twitter_site empty = inherit' => [['twitter_site' => '@global'],  ['twitter_site' => ''],     'twitter_site',  '@global'],
			'fb_app_id empty = inherit'    => [['fb_app_id' => '999'],         ['fb_app_id' => ''],        'fb_app_id',     '999'],
		];
	}

	#[DataProvider('overrideScenarioProvider')]
	public function test_override_scenario(array $source, array $overrides, string $key, string $expected): void
	{
		$result = $this->subject->merge($source, $overrides);
		$this->assertSame($expected, $result[$key]);
	}
}
