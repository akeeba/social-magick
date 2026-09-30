<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\Adapter;

use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\ResolvedImage;

defined('_JEXEC') || die();

/**
 * Interface for the OpenGraph image renderer implementations.
 *
 * @since  1.0.0
 */
interface AdapterInterface
{
	/**
	 * Image renderer constructor.
	 *
	 * @param   int   $quality    Quality of generated images, 10 to 100
	 * @param   bool  $debugText  Should I add bounding boxes to the text rendering?
	 */
	public function __construct(int $quality = 80, bool $debugText = false);

	/**
	 * Generate an OpenGraph image based on a template and some simple parameters
	 *
	 * @param   string             $text        The text to render.
	 * @param   array              $template    The template to apply. Its `base-image` key, when set,
	 *                                          carries a ResolvedImage instance.
	 * @param   string             $outFile     Full filesystem path of the image file to be saved.
	 * @param   ResolvedImage|null  $extraImage  An additional image to be layered, already resolved
	 *                                           to a confined local path, a URL or a data URI.
	 *
	 * @since   1.0.0
	 */
	public function makeImage(string $text, array $template, string $outFile, ?ResolvedImage $extraImage): void;

	/**
	 * Is this renderer supported on this server?
	 *
	 * @return  bool
	 *
	 * @since   1.0.0
	 */
	public function isSupported(): bool;

	/**
	 * Returns an MD5 key based on the renderer's options.
	 *
	 * This is based on the renderer class name, and the text debug and quality settings.
	 *
	 * @return  string
	 *
	 * @since   1.0.0
	 */
	public function getOptionsKey(): string;
}