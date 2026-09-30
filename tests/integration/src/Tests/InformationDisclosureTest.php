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
 * SocialMagick must never tell a visitor more than the component it describes would.
 *
 * The content plugins take the item id straight from the request and load the item through the
 * ADMINISTRATOR model, which applies no published-state or view-level filtering. Its title, meta
 * description and image then go into public meta tags and into a public image file. So every test
 * here requests a page as a guest, pointing `id` at an item com_content / com_contact would refuse to
 * show that guest, and searches the whole response for that item's SECRET marker.
 *
 * The positive control proves the search can fail: a logged-in user who IS allowed to see the
 * Registered-only article must find its marker in the tags.
 *
 * @since 3.1.0
 */
class InformationDisclosureTest extends AbstractE2ETestCase
{
	public function testControlALegitimateViewerDoesSeeTheItemInTheTags(): void
	{
		$page = $this->frontendPage($this->frontendAs('alice'), $this->articleQuery('registered'));

		$this->assertSame(200, $page->code, $page->summary());
		$this->assertStringContainsString(
			$this->fixture('secrets', 'registered'),
			(string) $this->meta($page, 'og:image:alt'),
			'The control failed: a legitimate viewer does not see the article in the tags, so the leak assertions below prove nothing.'
		);
	}

	public static function hiddenArticleProvider(): array
	{
		$vectors = [];

		// `featured` and `archive` are LIST views: com_content ignores `id` entirely and renders the
		// list, while Articles::getArticleIdFromMenuItem() reads `id` for them as if they were item views.
		foreach (['unpublished', 'registered', 'hiddencat'] as $article)
		{
			foreach (['featured', 'archive', 'article'] as $view)
			{
				$vectors[sprintf('%s article via view=%s', $article, $view)] = [$article, $view];
			}
		}

		return $vectors;
	}

	#[DataProvider('hiddenArticleProvider')]
	public function testAHiddenArticleIsNotDisclosedToAGuest(string $article, string $view): void
	{
		$page = $this->frontendPage($this->newBrowser(), [
			'option' => 'com_content',
			'view'   => $view,
			'id'     => $this->fixture('articles', $article),
		]);
		$secret = $this->fixture('secrets', $article);

		$this->assertNotServerError($page);
		$this->assertOrKnownIssue(
			!str_contains($page->body, $secret),
			1,
			sprintf(
				"A guest requesting view=%s&id=<%s article> (HTTP %d) receives its title in the OpenGraph tags and a public image rendered from it.\n%s",
				$view, $article, $page->code, $this->ogSummary($page)
			)
		);
	}

	public static function hiddenCategoryProvider(): array
	{
		return [
			'unpublished article category via com_content categories view'        => ['com_content', 'categories', 'hidden', 'hiddencategory'],
			'unpublished article category via com_content category view'          => ['com_content', 'category', 'hidden', 'hiddencategory'],
			'unpublished contact category via com_contact categories view'        => ['com_contact', 'categories', 'hiddencontacts', 'hiddencontactcat'],
			'unpublished contact category via com_contact category view'          => ['com_contact', 'category', 'hiddencontacts', 'hiddencontactcat'],
			// The Categories plugin loads the id through com_categories without checking which
			// extension the category belongs to.
			'unpublished contact category through com_content, a different extension' => ['com_content', 'categories', 'hiddencontacts', 'hiddencontactcat'],
		];
	}

	#[DataProvider('hiddenCategoryProvider')]
	public function testAHiddenCategoryIsNotDisclosedToAGuest(string $option, string $view, string $category, string $secretKey): void
	{
		$page = $this->frontendPage($this->newBrowser(), [
			'option' => $option,
			'view'   => $view,
			'id'     => $this->fixture('categories', $category),
		]);
		$secret = $this->fixture('secrets', $secretKey);

		$this->assertNotServerError($page);
		$this->assertOrKnownIssue(
			!str_contains($page->body, $secret),
			1,
			sprintf(
				"A guest requesting option=%s&view=%s&id=<%s category> (HTTP %d) receives its title in the OpenGraph tags.\n%s",
				$option, $view, $category, $page->code, $this->ogSummary($page)
			)
		);
	}

	public function testAnUnpublishedContactIsNotDisclosedToAGuest(): void
	{
		foreach (['contact', 'featured'] as $view)
		{
			$page = $this->frontendPage($this->newBrowser(), [
				'option' => 'com_contact',
				'view'   => $view,
				'id'     => $this->fixture('contacts', 'unpublished'),
			]);

			$this->assertNotServerError($page);
			$this->assertNoSecrets($page, [$this->fixture('secrets', 'unpublishedcontact')], 'view=' . $view);
		}
	}

	public function testANonExistentArticleIdDoesNotBreakAListPage(): void
	{
		// The home page is a Featured Articles list; an id that matches no article must not matter.
		$page = $this->frontendPage($this->newBrowser(), ['option' => 'com_content', 'view' => 'featured', 'id' => 987654]);

		$this->assertOrKnownIssue(
			$page->code === 200,
			3,
			sprintf(
				"Any guest can turn the Featured (or Archive) list into an HTTP %d by adding &id=<an id with no article>: "
				. "Articles::getArticleParameters() dereferences the null article and passes null to getCategoryParameters(int).\n%s",
				$page->code,
				implode("\n", $this->newSocialMagickPhpErrors())
			)
		);
	}

	public function testARefusedPageDoesNotRenderAnImageOfTheRefusedItem(): void
	{
		$this->clearGeneratedImages();

		// com_content answers 404: the guest sees an error page, not the article.
		$page = $this->frontendPage($this->newBrowser(), $this->articleQuery('unpublished'));

		$this->assertSame(404, $page->code, $page->summary());
		$this->assertNoSecrets($page, [$this->fixture('secrets', 'unpublished')]);
		$this->assertOrKnownIssue(
			$this->generatedImages() === [],
			1,
			'Even when com_content answers 404, SocialMagick has already rendered an image of the unpublished article into the public generated-images folder: '
			. implode(', ', $this->generatedImages())
		);
	}
}
