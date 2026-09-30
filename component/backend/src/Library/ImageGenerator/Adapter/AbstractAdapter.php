<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\Adapter;

use Akeeba\Component\SocialMagick\Administrator\Library\FaceDetect\AdapterInterface as FaceDetectInterface;
use Akeeba\Component\SocialMagick\Administrator\Library\FaceDetect\AWS;
use Akeeba\Component\SocialMagick\Administrator\Library\FaceDetect\Google;
use Akeeba\Component\SocialMagick\Administrator\Library\FaceDetect\ViolaJones;
use Akeeba\Component\SocialMagick\Administrator\Library\FaceDetect\ViolaJones\Classifier\Classifier;
use Akeeba\Component\SocialMagick\Administrator\Library\FaceDetect\ViolaJones\ObjectDetector;
use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\ResolvedImage;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Http\HttpFactory;
use Throwable;

defined('_JEXEC') || die();

/**
 * Abstract implementation of the OpenGraph image renderer.
 *
 * @since  1.0.0
 */
abstract class AbstractAdapter implements AdapterInterface
{
	/**
	 * Should I create bounding boxes around the rendered text?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	protected bool $debugText = false;

	/**
	 * Generated image quality, 0 (maximum compression) to 100 (uncompressed / lossless compression).
	 *
	 * @var   int
	 * @since 1.0.0
	 */
	protected int $quality = 75;

	/** @inheritDoc */
	public function __construct(int $quality = 80, bool $debugText = false)
	{
		$this->quality   = max(min($quality, 100), 0);
		$this->debugText = $debugText;
	}

	/** @inheritDoc */
	public function getOptionsKey(): string
	{
		return md5(
			get_class($this) . '_' .
			($this->debugText ? 'textDebug_' : '') .
			'q' . $this->quality
		);
	}


	/**
	 * The maximum number of bytes fetched from a remote URL or decoded from a data URI.
	 *
	 * @var   int
	 * @since 3.1.0
	 */
	private const MAX_SOURCE_BYTES = 20971520;

	/**
	 * Turn a resolved image into raw image bytes, whatever its type.
	 *
	 * Local files are read from disk; data URIs are decoded; URLs are fetched over HTTP with a
	 * timeout. Returns NULL when the bytes cannot be obtained.
	 *
	 * @param   ResolvedImage  $image  The resolved image.
	 *
	 * @return  string|null
	 *
	 * @since   3.1.0
	 */
	protected function resolvedImageToBlob(ResolvedImage $image): ?string
	{
		switch ($image->type)
		{
			case ResolvedImage::TYPE_LOCAL:
				$data = @file_get_contents($image->value);

				return $data === false ? null : $data;

			case ResolvedImage::TYPE_DATA:
				return $this->decodeDataUri($image->value);

			case ResolvedImage::TYPE_URL:
				return $this->fetchUrl($image->value);
		}

		return null;
	}

	/**
	 * Decode a data: URI into raw bytes.
	 *
	 * @param   string  $uri  The data URI (already allow-listed to a raster image MIME type).
	 *
	 * @return  string|null
	 *
	 * @since   3.1.0
	 */
	private function decodeDataUri(string $uri): ?string
	{
		$comma = strpos($uri, ',');

		if ($comma === false)
		{
			return null;
		}

		$metadata = substr($uri, 5, $comma - 5);
		$payload  = substr($uri, $comma + 1);

		if (stripos($metadata, ';base64') !== false)
		{
			$data = base64_decode($payload, true);

			return $data === false ? null : $data;
		}

		return rawurldecode($payload);
	}

	/**
	 * Fetch an http(s) URL into memory, with a timeout and a size cap.
	 *
	 * @param   string  $url  The URL (already allow-listed to http/https by ImageResolver).
	 *
	 * @return  string|null
	 *
	 * @since   3.1.0
	 */
	private function fetchUrl(string $url): ?string
	{
		try
		{
			$response = HttpFactory::getHttp(['timeout' => 15])->get($url);

			if ($response->code < 200 || $response->code >= 300)
			{
				return null;
			}

			$body = $response->body ?? '';

			return strlen($body) > self::MAX_SOURCE_BYTES ? null : $body;
		}
		catch (Throwable)
		{
			return null;
		}
	}

	/**
	 * Pre-processes the text before rendering.
	 *
	 * This method removes Emoji and Dingbats, collapses double spaces into single spaces and converts all whitespace
	 * into spaces. Finally, it converts non-ASCII characters into HTML entities so that GD can render them correctly.
	 *
	 * @param   string  $text
	 *
	 * @return  string
	 *
	 * @since   1.0.0
	 */
	protected function preProcessText(string $text, bool $htmlEntities = true)
	{
		$text = $this->stripEmoji($text);
		$text = preg_replace('/\s/', ' ', $text);
		$text = preg_replace('/\s{2,}/', ' ', $text);

		return $htmlEntities ? htmlentities($text) : $text;
	}

	/**
	 * Normalize the extension of an image file and return it without the dot.
	 *
	 * @param   string  $file  The image file path or file name
	 *
	 * @return  string|null
	 *
	 * @since   1.0.0
	 */
	protected function getNormalizedExtension(string $file): ?string
	{
		if (empty($file))
		{
			return null;
		}

		$extension = pathinfo($file, PATHINFO_EXTENSION);

		switch (strtolower($extension))
		{
			// JPEG files come in different extensions
			case 'jpg':
			case 'jpe':
			case 'jpeg':
				return 'jpg';

			default:
				return $extension;
		}
	}

	/**
	 * Normalise the path to a font file.
	 *
	 * Only a bare font file name is accepted — anything else (an absolute path, a relative path,
	 * a stream wrapper) is discarded. The file must exist in the plugin's fonts folder; otherwise we
	 * fall back to the OpenSans Bold font shipped with the component (security.md L1).
	 *
	 * @param   string  $font
	 *
	 * @return  string
	 *
	 * @since   1.0.0
	 */
	protected function normalizeFont(string $font): string
	{
		$fontDir = rtrim(JPATH_PUBLIC, '/\\') . '/media/com_socialmagick/fonts';
		$font    = basename(trim($font));

		if ($font === '' || $font === '.' || $font === '..' || !@is_file($fontDir . '/' . $font) || !@is_readable($fontDir . '/' . $font))
		{
			return $fontDir . '/OpenSans-Bold.ttf';
		}

		return $fontDir . '/' . $font;
	}

	/**
	 * Convert a hexadecimal color string to an array of Red, Green, Blue and Alpha values.
	 *
	 * @param   string  $hex
	 *
	 * @return  int[]  The [R,G,B,A] array of the color.
	 *
	 * @since   1.0.0
	 */
	protected function hexToRGBA(string $hex): array
	{
		// Uppercase the hex color string
		$hex = strtoupper($hex);

		// Remove the hash sign in front
		if (substr($hex, 0, 1) === '#')
		{
			$hex = substr($hex, 1);
		}

		// Convert ABC to AABBCC
		if (strlen($hex) === 3)
		{
			$bits = str_split($hex, 1);
			$hex  = $bits[0] . $bits[0] . $bits[1] . $bits[1] . $bits[2] . $bits[2];
		}

		// Make sure the hex color string is exactly 8 characters (format: RRGGBBAA
		if (strlen($hex) < 8)
		{
			$hex = str_pad(str_pad($hex, 6, '0'), 8, 'F');
		}

		$hex = substr($hex, 0, 8);

		$hexBytes = str_split($hex, 2);

		$ret = [0, 0, 0, 255];

		foreach ($hexBytes as $index => $hexByte)
		{
			$ret[$index] = hexdec($hexByte);
		}

		return $ret;
	}

	/**
	 * Set the PHP time limit, if possible.
	 *
	 * @param   int  $limit  Time limit in seconds.
	 *
	 *
	 * @since   1.0.0
	 */
	protected function setTimeLimit(int $limit = 0)
	{
		if (!function_exists('set_time_limit'))
		{
			return;
		}

		@set_time_limit($limit);
	}

	/**
	 * Resize an $x x $y pixels image so that it can be cropped to $refX x $refY without leaving empty areas.
	 *
	 * If the images is narrower or shorter than $refX x $refY we will still have empty areas.
	 *
	 * @param   int  $x     The original image's width
	 * @param   int  $y     The original image's height
	 * @param   int  $refX  The reference width we need to achieve
	 * @param   int  $refY  The reference height we need to achieve
	 *
	 * @return  int[]  The resize dimensions for best fit resize.
	 * @since   3.0.0
	 */
	protected function getBestFitDimensions(int $x, int $y, int $refX, int $refY): array
	{
		if ($x < $refX || $y < $refY)
		{
			return [$x, $y];
		}

		$newX = $refX;
		$newY = (int) floor($y * ($newX / $x));

		if ($newY >= $refY)
		{
			return [$newX, $newY];
		}

		$newY = $refY;
		$newX = (int) floor($x * ($refY / $y));

		return [$newX, $newY];
	}

	/**
	 * Applies an X-Y transform to the clip origin point so that the clipping stays with the image boundaries.
	 *
	 * For example, let's say you have a 200x200 pixels source, and you want to clip a 100x100 image from the origin
	 * point (50, 50) with a transform of (70, 10).
	 *
	 * This would be an invalid transform because the new origin point becomes (120, 60), therefore the opposite corner
	 * of the clip region would be (220, 160) which is outside the image boundaries.
	 *
	 * This method would restrict the X-transform in this case to 50 i.e. return [50,50]. The new origin point would now
	 * be (100, 60), therefore the opposite corner of the clip region becomes (200, 160) which is well within the image
	 * boundaries.
	 *
	 * @param   int  $sourceWidth   Source image width
	 * @param   int  $sourceHeight  Source image height
	 * @param   int  $originX       X coordinate of the clip region's origin point
	 * @param   int  $originY       Y coordinate of the clip region's origin point
	 * @param   int  $copyWidth     Clipping width
	 * @param   int  $copyHeight    Clipping height
	 * @param   int  $transformX    The desired transform (nudge) of the origin point on the X axis
	 * @param   int  $transformY    A desired transform (nudge) of the origin point on the Y axis
	 *
	 * @return  array
	 */
	protected function nudgeClipRegion(int $sourceWidth, int $sourceHeight, int $originX, int $originY, int $copyWidth, int $copyHeight, int $transformX, int $transformY): array
	{
		$newOriginX = $originX + $transformX;
		$newOriginY = $originY + $transformY;

		if ($newOriginX < 0)
		{
			$transformX += abs($newOriginX);
		}
		elseif ($newOriginX + $copyWidth > $sourceWidth)
		{
			$transformX -= ($newOriginX + $copyWidth) - $sourceWidth;
		}

		if ($newOriginY < 0)
		{
			$transformY += abs($newOriginY);
		}
		elseif ($newOriginY + $copyHeight > $sourceHeight)
		{
			$transformY -= ($newOriginY + $copyHeight) - $sourceHeight;
		}

		return [$transformX, $transformY];
	}

	/**
	 * Strip Emoji and Dingbats off a string
	 *
	 * @param   string  $string  The string to process
	 *
	 * @return  string  The cleaned up string
	 *
	 * @since   1.0.0
	 */
	private function stripEmoji(string $string): string
	{

		// Match Emoticons
		$regex_emoticons = '/[\x{1F600}-\x{1F64F}]/u';
		$clear_string    = preg_replace($regex_emoticons, '', $string);

		// Match Miscellaneous Symbols and Pictographs
		$regex_symbols = '/[\x{1F300}-\x{1F5FF}]/u';
		$clear_string  = preg_replace($regex_symbols, '', $clear_string);

		// Match Transport And Map Symbols
		$regex_transport = '/[\x{1F680}-\x{1F6FF}]/u';
		$clear_string    = preg_replace($regex_transport, '', $clear_string);

		// Match Miscellaneous Symbols
		$regex_misc   = '/[\x{2600}-\x{26FF}]/u';
		$clear_string = preg_replace($regex_misc, '', $clear_string);

		// Match Dingbats
		$regex_dingbats = '/[\x{2700}-\x{27BF}]/u';
		$clear_string   = preg_replace($regex_dingbats, '', $clear_string);

		return $clear_string;
	}

	/**
	 * The face detection methods selectable in the component options, mapped to their classes.
	 *
	 * A fixed map, not a namespace concatenation: the config value picks an entry here and can
	 * never conjure an arbitrary class name for class_exists() to autoload (security.md L12).
	 *
	 * @var   array<string, class-string>
	 * @since 3.1.0
	 */
	private const FACE_DETECT_CLASSES = [
		'ViolaJones' => ViolaJones::class,
		'Google'     => Google::class,
		'AWS'        => AWS::class,
	];

	/**
	 * Get the focus coordinates of the detected objects.
	 *
	 * The focus coordinates are the centre point across all detected objects.
	 *
	 * @param   mixed  $image  The image resource to analyse
	 *
	 * @return  array<int|null>
	 * @since   3.0.0
	 */
	protected function getObjectCoordinates($image): array
	{
		// Use the detector specified in the component's configuration.
		$method = (string) (ComponentHelper::getParams('com_socialmagick')
			->get('facedetect_method', 'ViolaJones') ?: 'ViolaJones');

		$className = self::FACE_DETECT_CLASSES[$method] ?? ViolaJones::class;

		if (!class_exists($className) || !in_array(FaceDetectInterface::class, class_implements($className)))
		{
			$className = ViolaJones::class;
		}

		$detector = new $className();

		return $detector->getCoordinates($image);
	}

	/**
	 * Figure out Extra Image resizing and crop origin based on the detected objects
	 *
	 * @param   int|null  $featureX1      Top left X coordinate of the detected objects' area
	 * @param   int|null  $featureY1      Top left Y coordinate of the detected objects' area
	 * @param   int|null  $featureX2      Bottom right X coordinate of the detected objects' area
	 * @param   int|null  $featureY2      Bottom right Y coordinate of the detected objects' area
	 * @param   float     $scalingFactor  Current image scaling factor
	 * @param   int       $desiredSize    Desired feature size
	 *
	 * @return  array{changeScale: bool, scalingFactor: float, originX: int, originY: int}
	 * @since   3.0.0
	 */
	protected function resizeUsingDetectedObjects(
		?int  $featureX1,
		?int  $featureY1,
		?int  $featureX2,
		?int  $featureY2,
		float $scalingFactor,
		int   $desiredSize,
		int   $objectPadding
	): array
	{
		$ret = [
			'changeScale'   => false,
			'scalingFactor' => $scalingFactor,
			'originX'       => $featureX1 === null ? null : intval($featureX1 * $scalingFactor),
			'originY'       => $featureY1 === null ? null : intval($featureY1 * $scalingFactor),
		];

		// No object feature detected; keep the scaling factor as-is.
		if ($featureX1 === null || $featureY1 === null || $featureX2 === null || $featureY2 === null)
		{
			return $ret;
		}

		// No desired size is set or is an invalid value. Keep the image as-is.
		if ($desiredSize <= 0)
		{
			return $ret;
		}

		// Make sure the padding is valid
		while ($objectPadding > 1 && $objectPadding >= intdiv($desiredSize, 2))
		{
			$objectPadding = intdiv($objectPadding, 2);
		}

		// We will adjust the desired size by removing twice the padding.
		$desiredSize = $desiredSize - $objectPadding;
		$ret['originX'] = max(0, $ret['originX'] - $objectPadding);
		$ret['originY'] = max(0, $ret['originY'] - $objectPadding);

		// That's the maximum size of the detected object in the scaled image
		$featureSize = intval($scalingFactor * max($featureX2 - $featureX1, $featureY1 - $featureY2));

		// If the object is EQUAL TO than the desired size, do nothing.
		if ($featureSize === $desiredSize)
		{
			return $ret;
		}

		// If the object is SMALLER than the desired size, we have to centre it into the desired size.
		if ($featureSize < $desiredSize)
		{
			// Note that we can't ask the crop point to be outside the image to avoid black bars showing.
			$offset         = intdiv($desiredSize - $featureSize, 2);
			$ret['originX'] = max(0, intval($featureX1 * $scalingFactor) - $offset - $objectPadding);
			$ret['originY'] = max(0, intval($featureY1 * $scalingFactor) - $offset - $objectPadding);

			return $ret;
		}

		// If the object is LARGER than the desired size, we have to change the scaling factor.
		$newScale = ($desiredSize / $featureSize) * $scalingFactor;
		$ret['changeScale'] = true;
		$ret['scalingFactor'] = $newScale;
		$ret['originX'] = max(0, intval($featureX1 * $newScale) - $objectPadding);
		$ret['originY'] = max(0, intval($featureY1 * $newScale) - $objectPadding);

		return $ret;
	}
}