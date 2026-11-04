<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator;

defined('_JEXEC') || die();

use Akeeba\Component\SocialMagick\Administrator\Library\FileDistributor\FileDistributor;
use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\Adapter\AdapterInterface;
use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\Adapter\GDAdapter;
use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\Adapter\ImagickAdapter;
use Akeeba\Component\SocialMagick\Administrator\Library\JoomlaMedia\MediaProviderHelper;
use DateInterval;
use Exception;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\Path;
use Joomla\Registry\Registry;
use Throwable;

/**
 * Automatic OpenGraph image generator.
 *
 * @since       1.0.0
 */
final class ImageGenerator implements DatabaseAwareInterface
{
	use DatabaseAwareTrait;

	/**
	 * The CMS application we are running under
	 *
	 * @var   CMSApplication
	 * @since 2.0.0
	 */
	private CMSApplication $app;

	/**
	 * Is this plugin in Development Mode? In this case the images are forcibly generated.
	 *
	 * @since 1.0.0
	 */
	private bool $devMode = false;

	/**
	 * OpenGraph image templates, loaded from the database
	 *
	 * @var   array
	 * @since 1.0.0
	 */
	private array $templates = [];

	/**
	 * Path relative to the site's root where the generated images will be saved
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	private string $outputFolder = '';

	/**
	 * The image renderer we'll be using
	 *
	 * @var   AdapterInterface
	 * @since 1.0.0
	 */
	private AdapterInterface $renderer;

	/**
	 * Resolves template image references (the base image) to safe, renderer-ready values.
	 *
	 * @var   ImageResolver
	 * @since 3.1.0
	 */
	private ImageResolver $imageResolver;

	/**
	 * Number of subfolder levels for generated images
	 *
	 * @var   int
	 * @since 1.0.0
	 */
	private int $folderLevels = 1;

	/**
	 * The image format to use for generated images.
	 *
	 * @var   string
	 * @since 3.0.0
	 */
	private string $imageType;

	/**
	 * ImageGenerator constructor.
	 *
	 * @param   Registry  $cParams  The component parameters. Used to set up internal properties.
	 *
	 * @since   1.0.0
	 */
	public function __construct(Registry $cParams, DatabaseInterface $db)
	{
		$this->setDatabase($db);
		$this->devMode       = $cParams->get('devmode', 0) == 1;
		$this->outputFolder  = 'media/com_socialmagick/generated';
		$this->imageType     = $cParams->get('imagetype', 'jpg') ?: 'jpg';
		$this->imageResolver = new ImageResolver();

		// Make sure the output folder exists. The path must be absolute: a relative one resolves against PHP's
		// working directory (administrator/ in the back-end) and Joomla refuses it under open_basedir.
		$absoluteOutputFolder = Path::clean(JPATH_PUBLIC . '/' . $this->outputFolder);

		if (!@is_dir($absoluteOutputFolder))
		{
			Folder::create($absoluteOutputFolder);
		}

		$rendererType = $cParams->get('library', 'auto');
		$textDebug    = $cParams->get('textdebug', '0') == 1;
		$quality      = $cParams->get('quality', '95');

		$this->loadImageTemplates();

		switch ($rendererType)
		{
			case 'imagick':
				$this->renderer = new ImagickAdapter($quality, $textDebug);
				break;

			case 'gd':
				$this->renderer = new GDAdapter($quality, $textDebug);
				break;

			case 'auto':
			default:
				$this->renderer = new ImagickAdapter($quality, $textDebug);

				if (!$this->renderer->isSupported())
				{
					$this->renderer = new GDAdapter($quality, $textDebug);
				}

				break;
		}
	}

	/**
	 * Generates an OpenGraph image given set parameters, and sets appropriate meta tags.
	 *
	 * @param   string             $text        Text to overlay on the image.
	 * @param   int                $templateId  Preset template ID.
	 * @param   ResolvedImage|null  $extraImage  An additional image to layer below template.
	 * @param   bool               $force       Should I override an already set OpenGraph image?
	 *
	 * @return  void
	 *
	 * @since   1.0.0
	 */
	public function applyOGImage(string $text, int|string $templateId, ?ResolvedImage $extraImage = null, bool $force = false): void
	{
		$templateId = (int) $templateId;
		// Don't try if the server requirements are not met
		if (!$this->isAvailable())
		{
			return;
		}

		// Make sure we have a front-end, HTML document — otherwise OG images are pointless
		try
		{
			$app      = $this->app;
			$document = $app->getDocument();
		}
		catch (Throwable $e)
		{
			return;
		}

		if (!($document instanceof HtmlDocument))
		{
			return;
		}

		// Only run if there's not already an OpenGraph image set or if we're told to forcibly apply one. OpenGraph tags
		// are `property` meta tags; getMetaData() looks at `name` ones unless told otherwise.
		$ogImage = $document->getMetaData('og:image', 'property');

		if (!empty($ogImage) && !$force)
		{
			return;
		}

		// Try to generate (or get an already generated) image
		try
		{
			$imageData      = $this->createOGImage($text, $templateId, $extraImage);
			$imageURL       = $imageData['imageURL'];
			$templateHeight = $imageData['height'];
			$templateWidth  = $imageData['width'];
		}
		catch (Exception $e)
		{
			return;
		}

		if (empty($imageURL))
		{
			// There was an error generating the image. We can't set up the OpenGraph properties.
			return;
		}

		// Set the page metadata
		$document->setMetaData('og:image', $imageURL, 'property');
		$document->setMetaData('og:image:alt', stripcslashes($text), 'property');
		$document->setMetaData('og:image:height', $templateHeight, 'property');
		$document->setMetaData('og:image:width', $templateWidth, 'property');
	}

	/**
	 * Try to generate, or get an already generated, OpenGraph image.
	 *
	 * @param   string             $text        Text to overlay on the image.
	 * @param   int                $templateId  Preset template ID.
	 * @param   ResolvedImage|null  $extraImage  An additional image to layer below template.
	 *
	 * @return  array{imageURL: string|null, height: int|null, width: int|null}|null[]
	 * @since   3.0.0
	 */
	public function createOGImage(string $text, int $templateId, ?ResolvedImage $extraImage = null): array
	{
		// Try to generate (or get an already generated) image
		try
		{
			return $this->getOGImage(
				$text,
				$this->getTemplateOptions($templateId),
				$extraImage
			);
		}
		catch (Exception)
		{
			return [
				'imageURL' => null,
				'height'   => null,
				'width'    => null,
			];
		}
	}

	/**
	 * Returns the array of parsed templates.
	 *
	 * This is used by the plugin to create an event that returns the templates, used by teh custom XML form field which
	 * allows the user to select a template in menu items.
	 *
	 * @return  array
	 *
	 * @since   1.0.0
	 */
	public function getTemplates(): array
	{
		return $this->templates;
	}

	/**
	 * Are all the requirements met to automatically generate OpenGraph images?
	 *
	 * @return  bool
	 *
	 * @since   1.0.0
	 */
	public function isAvailable(): bool
	{
		return $this->renderer->isSupported();
	}

	/**
	 * Returns the normalised template options for a given template ID.
	 *
	 * @param   int  $templateId  The template ID.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	public function getTemplateOptions(int|string $templateId): array
	{
		$templateId = (int) $templateId;
		return array_merge([
			'base-image'           => '',
			'template-w'           => 1200,
			'template-h'           => 630,
			'base-color'           => '#000000',
			'base-color-alpha'     => 1,
			'overlay_text'         => 1,
			'text-font'            => '',
			'font-size'            => 24,
			'text-color'           => '#ffffff',
			'text-width'           => 1200,
			'text-height'          => 630,
			'text-align'           => 'left',
			'text-y-center'        => 1,
			'text-y-adjust'        => 0,
			'text-y-absolute'      => 0,
			'text-x-center'        => 1,
			'text-x-adjust'        => 0,
			'text-x-absolute'      => 0,
			'use-article-image'    => 0,
			'image-z'              => 'under',
			'image-cover'          => 1,
			'image-width'          => 1200,
			'image-height'         => 630,
			'image-x'              => 0,
			'image-y'              => 0,
			'image-anchor'         => 'center',
			'image_object_size'    => 0,
			'image_object_padding' => 0,
		], $this->templates[$templateId] ?? []);
	}

	/**
	 * Auto-generates an article image file using the OpenGraph image generator and return its Joomla! media URI.
	 *
	 * Every call writes a new, randomly named file (see getAutoImageFileName()).
	 *
	 * @param   string              $text        The text to render
	 * @param   int                 $templateId
	 * @param   ResolvedImage|null  $extraImage  The resolved extra image to render
	 *
	 * @return  ?string  The Joomla! media URI of the created image; NULL on failure.
	 *
	 * @throws Exception
	 * @since   3.0.0
	 */
	public function getAutoImage(string $text, int|string $templateId, ?ResolvedImage $extraImage): ?string
	{
		$templateId = (int) $templateId;
		// Get some Joomla settings, and the component's options
		$app            = Factory::getApplication();
		$defaultTempDir = @is_dir(JPATH_ROOT . '/tmp') && @is_writable(JPATH_ROOT . '/tmp')
			? JPATH_ROOT . '/tmp'
			: sys_get_temp_dir();
		$tempDir        = $app->get('tmp_path', $defaultTempDir) ?: $defaultTempDir;
		$cParams        = ComponentHelper::getParams('com_socialmagick');

		// Figure out the filename and type of the generated image
		$mpHelper  = new MediaProviderHelper($app, $cParams);
		$extension = $cParams->get('imagetype', 'jpg') ?: 'jpg';
		$extension = in_array($extension, ['jpg', 'png', 'webp']) ? $extension : 'webp';
		$mediaUri  = $mpHelper->makeMediaURI($this->getAutoImageFileName($extension));

		try
		{
			// We will be generating an image into a temp file first.
			$tempFile = tempnam($tempDir, 'aksmgk_') . '.' . $extension;

			// Create the image into a temporary file.
			$this->renderer->makeImage($text, $this->resolveTemplateImages($this->getTemplateOptions($templateId)), $tempFile, $extraImage);

			// Get the image data from the temporary file.
			$fileData = @file_get_contents($tempFile);

			// If reading the temp file failed, well, shoot.
			if ($fileData === false)
			{
				throw new \RuntimeException('Unable to read temp file');
			}

			// Return the Joomla! media URI
			return $mpHelper->saveImage($fileData, $mediaUri);
		}
		catch (Throwable)
		{
			// In case of an error return NULL to indicate an error.
			return null;
		}
		finally
		{
			// Finally, remove the temporary image file if we had created one.
			if (isset($tempFile) && $tempFile !== false)
			{
				@unlink($tempFile);
			}
		}
	}

	/**
	 * Returns the generated OpenGraph image and its information.
	 *
	 * Note: We accept template options instead of a template ID to make previewing an as-yet-unsaved template possible.
	 * The preview only needs to pass some sample text, the current form data cast as an array, and a sample image to
	 * generate an image which can be used to preview the OpenGraph results. Simple, eh?
	 *
	 * @param   string              $text             The text to render
	 * @param   array               $templateOptions  The options of the OpenGraph image template
	 * @param   ResolvedImage|null  $extraImage       The resolved extra image to render
	 *
	 * @return  array{imageURL: string, width: int, height: int}
	 *
	 * @since  1.0.0
	 */
	public function getOGImage(string $text, array $templateOptions, ?ResolvedImage $extraImage): array
	{
		$templateOptions  = $this->resolveTemplateImages($templateOptions);
		$templateWidth    = $templateOptions['template-w'] ?? 1200;
		$templateHeight   = $templateOptions['template-h'] ?? 630;

		// Get the generated image filename and URL
		$outputFolder     = trim($this->outputFolder, '/\\');
		$outputFolder     = str_replace('\\', '/', $outputFolder);
		$filename         = Path::clean(sprintf("%s/%s/%s.%s",
			JPATH_PUBLIC,
			$outputFolder,
			md5(
				$text
				. serialize($templateOptions)
				. ($extraImage === null ? '' : $extraImage->type . ':' . $extraImage->value)
				. $this->renderer->getOptionsKey()
			),
			$this->imageType
		));
		$filename         = FileDistributor::ensureDistributed(dirname($filename), basename($filename), $this->folderLevels);
		$realRelativePath = ltrim(substr($filename, strlen(JPATH_PUBLIC)), '/');
		$imageUrl         = Uri::root() . $realRelativePath;

		// If the file exists return early
		if (@file_exists($filename) && !$this->devMode)
		{
			/**
			 * Update the image file's modification and last access time.
			 *
			 * Why not just modify the just access time? On many production servers, especially those using solid state
			 * drives, the server administrators mount filesystems with the `noatime` or `relatime` flag. This does not
			 * update the last access time of the file either at all (`noatime`), or if the last access time is within
			 * the last 24 hours to reduce disk I/O.
			 *
			 * While `relatime` would work for our caching purposes, the fact that there are still servers out there
			 * using the legacy `noatime` means that we cannot rely on last access time. Thus, we have to update the
			 * last modification time even though it's technically wrong.
			 */
			touch($filename);

			$mediaVersion = (string) @filemtime($filename);

			return [
				'imageURL' => $imageUrl . '?' . $mediaVersion,
				'width'    => $templateWidth,
				'height'   => $templateHeight,
			];
		}

		// Create the folder if it doesn't already exist
		$imageOutputFolder = dirname($filename);

		if (!@is_dir($imageOutputFolder) && !@mkdir($imageOutputFolder, 0755, true))
		{
			Folder::create($imageOutputFolder);
		}

		try
		{
			$this->renderer->makeImage($text, $templateOptions, $filename, $extraImage);
		}
		catch (Exception $e)
		{
			return [
				'imageURL' => null,
				'width'    => 0,
				'height'   => 0,
			];
		}

		$mediaVersion = (string) @filemtime($filename);

		return [
			'imageURL' => $imageUrl . '?' . $mediaVersion,
			'width'    => $templateWidth,
			'height'   => $templateHeight,
		];
	}

	/**
	 * A new file name for an article's auto-generated image.
	 *
	 * The name is random, not derived from the article id. A brand-new article's image is
	 * generated in onContentBeforeSave, before the article has an id: an id-derived name made
	 * every new article share — and overwrite — the same file. Renaming the file once the id
	 * exists is no fix either, since onContentAfterSave listeners which run earlier (e.g. Smart
	 * Search) would record the old path. Nothing needs a predictable name: the article's own
	 * `images` field records which file it owns, and that is what the clean-up reads. A random
	 * name also cannot be guessed from the article id (security.md L5).
	 *
	 * @param   string  $extension  The image file extension, without the dot.
	 *
	 * @return  string
	 *
	 * @since   3.1.0
	 */
	private function getAutoImageFileName(string $extension): string
	{
		return bin2hex(random_bytes(16)) . '.' . $extension;
	}

	/**
	 * Set the CMS application object
	 *
	 * @param   CMSApplication  $app
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	public function setApplication(CMSApplication $app): void
	{
		$this->app = $app;
	}

	/**
	 * Resolve the template's base image reference through the image resolver.
	 *
	 * The template options array keeps its shape; `base-image` becomes either NULL (no base image, or
	 * the reference could not be resolved to a safe value) or a ResolvedImage instance the adapters
	 * consume directly.
	 *
	 * @param   array  $templateOptions  The raw template options.
	 *
	 * @return  array
	 *
	 * @since   3.1.0
	 */
	private function resolveTemplateImages(array $templateOptions): array
	{
		$baseImage = $templateOptions['base-image'] ?? null;

		if (!is_string($baseImage) || trim($baseImage) === '')
		{
			$templateOptions['base-image'] = null;

			return $templateOptions;
		}

		$templateOptions['base-image'] = $this->imageResolver->resolve($baseImage);

		return $templateOptions;
	}

	/**
	 * Get image hashes older than this many days
	 *
	 * @param   int  $days       Number of days since last access
	 * @param   int  $maxImages  Maximum number of images to return in a single operation
	 *
	 * @return  array  The image hashes fulfilling the criteria
	 *
	 * @throws Exception
	 * @since  1.0.0
	 */
	private function getOldImages(int $days = 180, int $maxImages = 50): array
	{
		$db    = $this->getDatabase();
		$jNow  = new Date();
		$jThen = $jNow->sub(new DateInterval(sprintf('P%dD', $days)));
		$query = $db->getQuery(true)
			->select($db->qn('hash'))
			->from('#__socialmagick_images')
			->where($db->qn('last_access') . ' <= ' . $db->q($jThen->toSql()))
			->setLimit(min($maxImages, 1));

		return $db->setQuery($query)->loadColumn() ?? [];
	}

	/**
	 * Load the image templates from the database
	 *
	 * @return  void
	 *
	 * @since   3.0.0
	 */
	private function loadImageTemplates(): void
	{
		$this->templates = [];

		/** @var DatabaseDriver $db */
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select([
				$db->quoteName('id'),
				$db->quoteName('params'),
			])
			->from($db->quoteName('#__socialmagick_templates'))
			->where($db->quoteName('enabled') . ' = 1');

		try
		{
			$this->templates = array_map(
				fn($params) => json_decode($params, true),
				$db->setQuery($query)->loadAssocList('id', 'params')
			);
		}
		catch (Throwable)
		{
			// Swallow the exception; we just have no templates.
		}
	}
}