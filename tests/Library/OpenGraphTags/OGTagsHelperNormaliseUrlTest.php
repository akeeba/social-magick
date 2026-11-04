<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickTests\Library\OpenGraphTags;

use Akeeba\Component\SocialMagick\Administrator\Library\OpenGraphTags\OGTagsHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The URL clean-up behind `og:url`: absolute, no fragment, no click-tracking parameters, and every
 * other query parameter kept byte for byte.
 */
class OGTagsHelperNormaliseUrlTest extends TestCase
{
	private const PREFIX = 'https://www.example.com';

	public static function provideUrls(): array
	{
		return [
			'absolute URL unchanged'           => ['https://www.example.com/blog/my-article', 'https://www.example.com/blog/my-article'],
			'root-relative path'               => ['/blog/my-article', 'https://www.example.com/blog/my-article'],
			'relative path'                    => ['blog/my-article', 'https://www.example.com/blog/my-article'],
			'protocol-relative URL'            => ['//cdn.example.com/x', 'https://cdn.example.com/x'],
			'non-SEF query kept in order'      => [
				'/index.php?option=com_content&view=article&id=1&catid=2',
				'https://www.example.com/index.php?option=com_content&view=article&id=1&catid=2',
			],
			'fragment dropped'                 => ['/blog/my-article#comments', 'https://www.example.com/blog/my-article'],
			'utm parameters dropped'           => [
				'/blog?start=10&utm_source=fb&UTM_Medium=social&utm_campaign=x',
				'https://www.example.com/blog?start=10',
			],
			'click ids dropped'                => [
				'/a?fbclid=abc&id=3&gclid=def&msclkid=ghi',
				'https://www.example.com/a?id=3',
			],
			'only tracking leaves no question' => ['/a?fbclid=abc&utm_source=x', 'https://www.example.com/a'],
			'encoding and arrays preserved'    => [
				'/search?q=caf%C3%A9+au+lait&f%5B%5D=1&f[]=2',
				'https://www.example.com/search?q=caf%C3%A9+au+lait&f%5B%5D=1&f[]=2',
			],
			'empty segments dropped'           => ['/a?&id=3&&', 'https://www.example.com/a?id=3'],
			'whitespace trimmed'               => ["  /a  \n", 'https://www.example.com/a'],
		];
	}

	#[Test]
	#[DataProvider('provideUrls')]
	public function itNormalisesThePageUrl(string $url, string $expected): void
	{
		$this->assertSame($expected, OGTagsHelper::normaliseUrl($url, self::PREFIX));
	}

	public static function provideRejectedUrls(): array
	{
		return [
			'empty'      => [''],
			'blank'      => ['   '],
			'javascript' => ['javascript:alert(1)'],
			'data URI'   => ['data:text/html,hi'],
			'ftp'        => ['ftp://example.com/x'],
			'no host'    => ['https:///path'],
		];
	}

	#[Test]
	#[DataProvider('provideRejectedUrls')]
	public function itRejectsWhatIsNotAnHttpUrl(string $url): void
	{
		$this->assertNull(OGTagsHelper::normaliseUrl($url, self::PREFIX));
	}

	#[Test]
	public function aPrefixWithATrailingSlashDoesNotDoubleTheSlash(): void
	{
		$this->assertSame('http://localhost:8080/a', OGTagsHelper::normaliseUrl('/a', 'http://localhost:8080/'));
	}
}
