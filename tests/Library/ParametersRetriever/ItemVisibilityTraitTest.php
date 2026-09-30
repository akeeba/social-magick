<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickTests\Library\ParametersRetriever;

use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ItemVisibilityTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ItemVisibilityTrait
 *
 * The trait answers one question: may the current front-end visitor see this item? It mirrors the
 * checks the core site models apply for a visitor without edit privileges — published state,
 * publication window, view access level and (for items) the category's published state — because
 * SocialMagick turns the item's title, image and settings into public meta tags and public image
 * files.
 */
class ItemVisibilityTraitTest extends TestCase
{
	/**
	 * A test double that exposes ItemVisibilityTrait's private method via a public wrapper and
	 * stubs the application identity and category lookups.
	 */
	private object $subject;

	/**
	 * The view access levels the stubbed visitor belongs to.
	 */
	private array $viewLevels = [1];

	/**
	 * The stubbed category records, keyed by category ID.
	 */
	private array $categories = [];

	protected function setUp(): void
	{
		$viewLevels = &$this->viewLevels;
		$categories = &$this->categories;

		$this->subject = new class($viewLevels, $categories) {
			use ItemVisibilityTrait;

			private array $visitorViewLevels;

			private array $categories;

			public function __construct(array &$visitorViewLevels, array &$categories)
			{
				$this->visitorViewLevels = &$visitorViewLevels;
				$this->categories        = &$categories;
			}

			public function visible(object $item, bool $isCategory = false): bool
			{
				return $this->isItemVisibleToCurrentVisitor($item, $isCategory);
			}

			public function setBypass(bool $bypass): void
			{
				$this->bypassItemVisibilityCheck = $bypass;
			}

			public function getCategoryById(?int $id): ?object
			{
				return $this->categories[$id] ?? null;
			}

			private function getApplication(): object
			{
				$levels = $this->visitorViewLevels;

				return new class($levels) {
					private array $levels;

					public function __construct(array $levels)
					{
						$this->levels = $levels;
					}

					public function getIdentity(): object
					{
						$levels = $this->levels;

						return new class($levels) {
							private array $levels;

							public function __construct(array $levels)
							{
								$this->levels = $levels;
							}

							public function getAuthorisedViewLevels(): array
							{
								return $this->levels;
							}
						};
					}
				};
			}
		};
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Published state
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_accepts_a_published_article(): void
	{
		$this->assertTrue($this->subject->visible($this->article()));
	}

	#[Test]
	public function it_rejects_an_unpublished_article(): void
	{
		$this->assertFalse($this->subject->visible($this->article(['state' => 0])));
	}

	#[Test]
	public function it_rejects_an_archived_article(): void
	{
		// Archived items are only reachable through the Archive list view, which SocialMagick does not
		// attach items to.
		$this->assertFalse($this->subject->visible($this->article(['state' => 2])));
	}

	#[Test]
	public function it_rejects_a_trashed_article(): void
	{
		$this->assertFalse($this->subject->visible($this->article(['state' => -2])));
	}

	#[Test]
	public function it_reads_the_published_field_for_contacts_and_categories(): void
	{
		$contact  = (object) ['published' => 0, 'access' => 1, 'catid' => 0];
		$category = (object) ['published' => 0, 'access' => 1];

		$this->assertFalse($this->subject->visible($contact));
		$this->assertFalse($this->subject->visible($category, true));
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Publication window
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_rejects_an_article_whose_publication_has_not_started(): void
	{
		$this->assertFalse($this->subject->visible($this->article(['publish_up' => $this->sqlDate('+1 day')])));
	}

	#[Test]
	public function it_rejects_an_article_whose_publication_has_ended(): void
	{
		$this->assertFalse($this->subject->visible($this->article(['publish_down' => $this->sqlDate('-1 day')])));
	}

	#[Test]
	public function it_accepts_an_article_inside_its_publication_window(): void
	{
		$article = $this->article([
			'publish_up'   => $this->sqlDate('-1 day'),
			'publish_down' => $this->sqlDate('+1 day'),
		]);

		$this->assertTrue($this->subject->visible($article));
	}

	#[Test]
	public function it_treats_empty_publication_dates_as_unbounded(): void
	{
		foreach ([null, '', '0000-00-00 00:00:00'] as $empty)
		{
			$article = $this->article(['publish_up' => $empty, 'publish_down' => $empty]);

			$this->assertTrue($this->subject->visible($article));
		}
	}

	#[Test]
	public function it_ignores_the_publication_window_for_categories(): void
	{
		// Categories have no publish up/down columns.
		$category = (object) ['published' => 1, 'access' => 1];

		$this->assertTrue($this->subject->visible($category, true));
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// View access levels
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_rejects_an_article_above_the_visitors_view_level(): void
	{
		$this->assertFalse($this->subject->visible($this->article(['access' => 2])));
	}

	#[Test]
	public function it_accepts_an_article_at_the_visitors_view_level(): void
	{
		$this->viewLevels = [1, 2];

		$this->assertTrue($this->subject->visible($this->article(['access' => 2])));
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// Category state
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_rejects_an_article_in_an_unpublished_category(): void
	{
		$this->categories[10] = (object) ['published' => 0, 'access' => 1];

		$this->assertFalse($this->subject->visible($this->article(['catid' => 10])));
	}

	#[Test]
	public function it_rejects_an_article_in_a_category_above_the_visitors_view_level(): void
	{
		$this->categories[10] = (object) ['published' => 1, 'access' => 2];

		$this->assertFalse($this->subject->visible($this->article(['catid' => 10])));
	}

	#[Test]
	public function it_rejects_an_article_whose_category_does_not_exist(): void
	{
		$this->assertFalse($this->subject->visible($this->article(['catid' => 404])));
	}

	#[Test]
	public function it_accepts_an_article_in_a_published_accessible_category(): void
	{
		$this->viewLevels     = [1, 2];
		$this->categories[10] = (object) ['published' => 1, 'access' => 2];

		$this->assertTrue($this->subject->visible($this->article(['catid' => 10])));
	}

	#[Test]
	public function it_accepts_an_article_without_a_category(): void
	{
		$this->assertTrue($this->subject->visible($this->article(['catid' => 0])));
	}

	// ------------------------------------------------------------------------------------------------------------ //
	// The save-path bypass
	// ------------------------------------------------------------------------------------------------------------ //

	#[Test]
	public function it_honours_the_bypass_switch_used_while_saving(): void
	{
		// While an authorised user deliberately saves content, the still-unpublished database row
		// must not suppress the parameters of the item being saved.
		$this->subject->setBypass(true);

		$this->assertTrue($this->subject->visible($this->article(['state' => 0])));
		$this->assertTrue($this->subject->visible($this->article(['access' => 3])));
	}

	/**
	 * A minimal article record with overridable fields.
	 */
	private function article(array $overrides = []): object
	{
		return (object) array_merge(
			[
				'id'           => 1,
				'state'        => 1,
				'catid'        => 0,
				'access'       => 1,
				'publish_up'   => null,
				'publish_down' => null,
			],
			$overrides
		);
	}

	/**
	 * A SQL datetime string for now plus/minus the given number of seconds.
	 */
	private function sqlDate(string $modifier): string
	{
		return date('Y-m-d H:i:s', strtotime($modifier));
	}
}
