<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator;

defined('_JEXEC') || die();

/**
 * Resolves an image reference from item data or template configuration to something the renderers
 * can safely consume.
 *
 * An incoming value can be a data: URI, an http(s) URL, a Joomla Media Manager value (a site-relative
 * path optionally decorated with ?query or a #joomlaImage:// fragment) or a file path relative to the
 * site's public root. Historically the code told these apart with a file_exists() probe: whatever the
 * filesystem accepted was opened as-is, and only a failed probe fell back to prefixing JPATH_PUBLIC.
 * That was the H2 vulnerability: absolute paths and traversal outside the web root passed the probe
 * and were opened and published.
 *
 * This resolver replaces the probe with explicit classification:
 * - http and https URLs pass through untouched, to be fetched by PHP and decoded from bytes;
 * - data: URIs pass through when they declare a raster image MIME type;
 * - every other scheme or stream wrapper is rejected outright;
 * - scheme-less values are treated as local paths: Joomla's media field decorations are stripped,
 *   the path is realpath'd under the site's public root, and it is accepted only when the resolved
 *   path stays inside that root and identifies a decodable raster image. This confines absolute
 *   paths, ../ traversal and symlinks escaping the web root, and keeps out non-image content.
 *
 * @since 3.1.0
 */
final class ImageResolver
{
	/**
	 * Raster image types (getimagesize() type constants) both renderers can decode.
	 *
	 * SVG is deliberately excluded: Imagick delegates it to external renderers and treats it as
	 * markup, which is exactly the kind of input a security boundary must not admit.
	 */
	private const ALLOWED_IMAGE_TYPES = [
		IMAGETYPE_JPEG,
		IMAGETYPE_PNG,
		IMAGETYPE_GIF,
		IMAGETYPE_WEBP,
		IMAGETYPE_BMP,
	];

	/**
	 * The site's public root (normally JPATH_PUBLIC), used to resolve relative paths.
	 */
	private string $root;

	/**
	 * The canonicalised public root, for boundary checks.
	 */
	private string $rootReal;

	public function __construct(?string $publicRoot = null)
	{
		$this->root = $publicRoot ?? (defined('JPATH_PUBLIC') ? JPATH_PUBLIC : JPATH_ROOT);

		$this->rootReal = realpath($this->root) ?: $this->root;
	}

	/**
	 * Resolve an image reference to a safe, renderer-ready value.
	 *
	 * @param   string  $image  The raw image reference from item data or a template.
	 *
	 * @return  ResolvedImage|null  NULL when the reference is not a usable image.
	 *
	 * @since   3.1.0
	 */
	public function resolve(string $image): ?ResolvedImage
	{
		$image = trim($image);

		if ($image === '' || str_contains($image, "\0"))
		{
			return null;
		}

		if (preg_match('#^([a-z][a-z0-9+.-]*):#i', $image, $matches))
		{
			return $this->resolveSchemed(strtolower($matches[1]), $image);
		}

		return $this->resolveLocal($image);
	}

	/**
	 * Handle a value whose prefix looks like a URI scheme.
	 *
	 * @param   string  $scheme  The lowercased scheme.
	 * @param   string  $image   The full value.
	 *
	 * @return  ResolvedImage|null
	 *
	 * @since   3.1.0
	 */
	private function resolveSchemed(string $scheme, string $image): ?ResolvedImage
	{
		switch ($scheme)
		{
			case 'http':
			case 'https':
				return ResolvedImage::url($image);

			case 'data':
				// Only raster data URIs are admissible; a data:text/html payload is not an image.
				return preg_match('#^data:image/(?:png|jpe?g|gif|webp|bmp)#i', $image)
					? ResolvedImage::data($image)
					: null;
		}

		// A Windows absolute path (C:\… or C:/…) merely looks like a scheme; the confinement check
		// in resolveLocal() decides whether it is acceptable.
		if (preg_match('#^[a-z]:[\\\\/]#i', $image))
		{
			return $this->resolveLocal($image);
		}

		// Any other scheme or stream wrapper (file, ftp, phar, php, glob, compress.zlib, …) is never
		// an image reference we are willing to open.
		return null;
	}

	/**
	 * Resolve a scheme-less value as a local path under the site's public root.
	 *
	 * @param   string  $image  The raw value.
	 *
	 * @return  ResolvedImage|null
	 *
	 * @since   3.1.0
	 */
	private function resolveLocal(string $image): ?ResolvedImage
	{
		// Strip Joomla media field decorations (?version or #joomlaImage://…) and percent-encoding.
		$image = preg_split('/[?#]/', $image)[0] ?? '';
		$image = urldecode(trim((string) $image));

		// Normalise directory separators.
		$image = str_replace('\\', '/', $image);

		if ($image === '' || str_contains($image, "\0"))
		{
			return null;
		}

		$candidates = [];

		// A value which is already an absolute path is only acceptable when it lands inside the
		// public root (the boundary check below enforces exactly that).
		if (str_starts_with($image, '/') || preg_match('#^[a-zA-Z]:/#', $image))
		{
			$candidates[] = $image;
		}

		// Everything else is resolved relative to the public root.
		$candidates[] = rtrim($this->root, '/\\') . '/' . ltrim($image, '/');

		foreach ($candidates as $candidate)
		{
			$realPath = realpath($candidate);

			if ($realPath === false || !$this->isInsideRoot($realPath) || !$this->isRasterImage($realPath))
			{
				continue;
			}

			return ResolvedImage::local($realPath);
		}

		return null;
	}

	/**
	 * Is the resolved path inside the site's public root?
	 *
	 * The check is boundary-aware: /foo is not considered inside /foo-bar.
	 *
	 * @param   string  $realPath  A canonicalised absolute path.
	 *
	 * @return  bool
	 *
	 * @since   3.1.0
	 */
	private function isInsideRoot(string $realPath): bool
	{
		$root     = rtrim(str_replace('\\', '/', $this->rootReal), '/');
		$realPath = str_replace('\\', '/', $realPath);

		return $realPath === $root || str_starts_with($realPath, $root . '/');
	}

	/**
	 * Does the file exist, and does its content identify it as a decodable raster image?
	 *
	 * This single probe verifies readability and blocks non-image content (including SVG) regardless
	 * of its extension.
	 *
	 * @param   string  $path  Absolute filesystem path.
	 *
	 * @return  bool
	 *
	 * @since   3.1.0
	 */
	private function isRasterImage(string $path): bool
	{
		$info = @getimagesize($path);

		return $info !== false && in_array($info[2] ?? null, self::ALLOWED_IMAGE_TYPES, true);
	}
}
