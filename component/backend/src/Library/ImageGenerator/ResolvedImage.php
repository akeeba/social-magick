<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator;

defined('_JEXEC') || die();

/**
 * An image reference resolved to something the renderers can safely consume.
 *
 * The value carried by each type is:
 * - TYPE_LOCAL: an absolute, realpath'd filesystem path inside the site's public root, already
 *   verified to exist, be readable and be a decodable raster image.
 * - TYPE_URL: an http(s) URL, to be fetched by PHP and decoded from the response bytes.
 * - TYPE_DATA: a data: URI with a raster image MIME type, to be decoded from its payload.
 *
 * @since 3.1.0
 */
final class ResolvedImage
{
	public const TYPE_LOCAL = 'local';
	public const TYPE_URL   = 'url';
	public const TYPE_DATA  = 'data';

	/**
	 * Private constructor. Use the named constructors.
	 *
	 * @param   string  $type   One of the TYPE_* constants.
	 * @param   string  $value  The normalised value (see the class docblock).
	 */
	private function __construct(
		public readonly string $type,
		public readonly string $value,
	)
	{
	}

	public static function local(string $path): self
	{
		return new self(self::TYPE_LOCAL, $path);
	}

	public static function url(string $url): self
	{
		return new self(self::TYPE_URL, $url);
	}

	public static function data(string $uri): self
	{
		return new self(self::TYPE_DATA, $uri);
	}
}
