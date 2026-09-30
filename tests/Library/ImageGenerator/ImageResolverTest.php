<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagickTests\Library\ImageGenerator;

use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\ImageResolver;
use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\ResolvedImage;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the image reference resolver (the H2 fix).
 *
 * Fixture layout, all inside a temporary directory:
 * - root/images/red.png            a real PNG
 * - root/images/decoy.jpg          a text file wearing a .jpg extension
 * - root/images/vector.svg         an SVG file
 * - root/images/link-inside.png    symlink to images/red.png
 * - root/images/link-outside.png   symlink to the file outside the root
 * - root/subdir/                   (exists, to prove directories are rejected)
 * - outside/secret.png             a real PNG OUTSIDE the public root
 *
 * @since 3.1.0
 */
class ImageResolverTest extends TestCase
{
	private const RED_PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

	private string $workspace;
	private string $root;
	private string $outside;
	private string $redPath;

	protected function setUp(): void
	{
		parent::setUp();

		$this->workspace = sys_get_temp_dir() . '/sm_resolver_' . uniqid('', true);
		$this->root      = $this->workspace . '/root';
		$this->outside   = $this->workspace . '/outside';

		mkdir($this->root . '/images', 0755, true);
		mkdir($this->root . '/subdir', 0755, true);
		mkdir($this->outside, 0755, true);

		file_put_contents($this->root . '/images/red.png', base64_decode(self::RED_PNG_1X1));
		file_put_contents($this->root . '/images/decoy.jpg', 'this is not an image at all');
		file_put_contents($this->root . '/images/vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
		file_put_contents($this->outside . '/secret.png', base64_decode(self::RED_PNG_1X1));

		symlink($this->root . '/images/red.png', $this->root . '/images/link-inside.png');
		symlink($this->outside . '/secret.png', $this->root . '/images/link-outside.png');

		$this->redPath = realpath($this->root . '/images/red.png');
	}

	protected function tearDown(): void
	{
		// Remove the symlinks before the recursive delete so the outside file survives on platforms
		// where recursive deletion would otherwise follow them.
		@unlink($this->root . '/images/link-inside.png');
		@unlink($this->root . '/images/link-outside.png');

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->workspace, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $file)
		{
			$file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
		}

		@rmdir($this->workspace);

		parent::tearDown();
	}

	private function resolver(): ImageResolver
	{
		return new ImageResolver($this->root);
	}

	#[Test]
	public function resolvesASiteRelativePathToALocalRealPath(): void
	{
		$result = $this->resolver()->resolve('images/red.png');

		$this->assertNotNull($result);
		$this->assertSame(ResolvedImage::TYPE_LOCAL, $result->type);
		$this->assertSame($this->redPath, $result->value);
	}

	#[Test]
	public function resolvesAnAbsolutePathInsideTheRoot(): void
	{
		$result = $this->resolver()->resolve($this->root . '/images/red.png');

		$this->assertNotNull($result);
		$this->assertSame(ResolvedImage::TYPE_LOCAL, $result->type);
		$this->assertSame($this->redPath, $result->value);
	}

	#[Test]
	public function stripsTheJoomlaMediaManagerFragment(): void
	{
		$result = $this->resolver()->resolve('images/red.png#joomlaImage://local-images/red.png');

		$this->assertNotNull($result);
		$this->assertSame(ResolvedImage::TYPE_LOCAL, $result->type);
		$this->assertSame($this->redPath, $result->value);
	}

	#[Test]
	public function stripsAQueryStringDecoration(): void
	{
		$result = $this->resolver()->resolve('images/red.png?version=1234#joomlaImage://local-images/red.png');

		$this->assertNotNull($result);
		$this->assertSame($this->redPath, $result->value);
	}

	#[Test]
	public function resolvesHttpAndHttpsUrlsVerbatim(): void
	{
		foreach (['http://example.com/a.jpg', 'https://example.com/a.jpg?x=1#y'] as $url)
		{
			$result = $this->resolver()->resolve($url);

			$this->assertNotNull($result, $url);
			$this->assertSame(ResolvedImage::TYPE_URL, $result->type);
			$this->assertSame($url, $result->value);
		}
	}

	#[Test]
	public function resolvesARasterDataUriVerbatim(): void
	{
		$uri    = 'data:image/png;base64,' . self::RED_PNG_1X1;
		$result = $this->resolver()->resolve($uri);

		$this->assertNotNull($result);
		$this->assertSame(ResolvedImage::TYPE_DATA, $result->type);
		$this->assertSame($uri, $result->value);
	}

	#[Test]
	public function followsASymlinkThatStaysInsideTheRoot(): void
	{
		$result = $this->resolver()->resolve('images/link-inside.png');

		$this->assertNotNull($result);
		$this->assertSame(ResolvedImage::TYPE_LOCAL, $result->type);
		$this->assertSame($this->redPath, $result->value);
	}

	#[Test]
	public function rejectsEverythingThatEscapesTheRootOrIsNotARasterImage(): void
	{
		$outside = realpath($this->outside . '/secret.png');

		$cases = [
			'absolute path outside the root'  => $outside,
			'../ traversal'                   => 'images/../../outside/secret.png',
			'encoded traversal'               => 'images/%2e%2e/%2e%2e/outside/secret.png',
			'symlink pointing outside'        => 'images/link-outside.png',
			'missing file'                    => 'images/missing.png',
			'directory'                       => 'subdir',
			'non-image content, .jpg name'    => 'images/decoy.jpg',
			'svg'                             => 'images/vector.svg',
			'empty string'                    => '',
			'whitespace only'                 => "  \t ",
			'nul byte'                        => "images/red.png\0.png",
			'windows UNC path'                => '\\\\server\\share\\a.png',
		];

		foreach ($cases as $label => $value)
		{
			$this->assertNull($this->resolver()->resolve($value), $label);
		}
	}

	#[Test]
	public function rejectsEverySchemeOutsideTheAllowList(): void
	{
		$cases = [
			'file'             => 'file:///etc/passwd',
			'ftp'              => 'ftp://example.com/a.jpg',
			'ftps'             => 'ftps://example.com/a.jpg',
			'phar'             => 'phar://images/red.png',
			'php filter'       => 'php://filter/convert.base64-encode/resource=images/red.png',
			'php'              => 'php://stdin',
			'glob'             => 'glob://images/*.png',
			'compress.zlib'    => 'compress.zlib:///etc/passwd',
			'data text/html'   => 'data:text/html;base64,PHN2Zy8+',
			'data svg'         => 'data:image/svg+xml;base64,PHN2Zy8+',
			'windows UNC-ish'  => '\\\\server\\share\\a.png',
		];

		foreach ($cases as $label => $value)
		{
			$this->assertNull($this->resolver()->resolve($value), $label);
		}
	}

	#[Test]
	public function aProtocolRelativePathIsTreatedAsSiteRootRelative(): void
	{
		// `//images/red.png` never reaches the URL branch (it has no scheme); resolving it against the
		// public root is the safe, useful interpretation.
		$result = $this->resolver()->resolve('//images/red.png');

		$this->assertNotNull($result);
		$this->assertSame(ResolvedImage::TYPE_LOCAL, $result->type);
		$this->assertSame($this->redPath, $result->value);
	}

	#[Test]
	public function windowsDriveLetterPathsAreHandledAsLocalPaths(): void
	{
		// A drive-letter path is handed to the local-path logic; the confinement check still applies,
		// so one outside the public root is rejected on every platform.
		$this->assertNull($this->resolver()->resolve('C:/Windows/system32/logo.png'));
	}

	#[Test]
	public function toleratesANonExistentRoot(): void
	{
		$resolver = new ImageResolver($this->workspace . '/no-such-root');

		$this->assertNull($resolver->resolve('images/red.png'));
	}
}
