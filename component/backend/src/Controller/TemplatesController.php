<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Controller;

\defined('_JEXEC') || die;

use Akeeba\Component\SocialMagick\Administrator\Mixin\ControllerCopyTrait;
use Akeeba\Component\SocialMagick\Administrator\Mixin\ControllerEvents;
use Akeeba\Component\SocialMagick\Administrator\Mixin\ControllerRegisterTasksTrait;
use Akeeba\Component\SocialMagick\Administrator\Mixin\ControllerReusableModelsTrait;
use Akeeba\Component\SocialMagick\Administrator\Model\ImagesModel;
use Akeeba\Component\SocialMagick\Administrator\Model\TemplateModel;
use Exception;
use InvalidArgumentException;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Router\Route;
use Joomla\Input\Input;
use Throwable;

/**
 * MVC Controller for the Templates list view.
 *
 * @since 3.0.0
 */
class TemplatesController extends AdminController
{
	use ControllerEvents;
	use ControllerCopyTrait;
	use ControllerReusableModelsTrait;
	use ControllerRegisterTasksTrait;

	protected $text_prefix = 'COM_SOCIALMAGICK_TEMPLATES';

	public function __construct(
		$config = [],
		?MVCFactoryInterface $factory = null,
		?CMSApplication $app = null,
		?Input $input = null,
		?FormFactoryInterface $formFactory = null
	)
	{
		parent::__construct($config, $factory, $app, $input, $formFactory);

		// Templates have no workflow transitions: AdminController::runTransition ends in a
		// fatal when reached as templates.runTransition (security.md L15).
		$this->unregisterTask('runTransition');
	}

	public function getModel($name = 'Template', $prefix = 'Administrator', $config = ['ignore_request' => true])
	{
		return parent::getModel($name, $prefix, $config);
	}

	/**
	 * Regenerates a preview image for a SocialMagick template
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   3.0.0
	 */
	public function regeneratePreview()
	{
		$this->checkToken();

		/**
		 * Rendering a preview writes a caller-designed image into the public generated-images folder,
		 * and reads whatever file the caller names as the sample, static or base image. That is an
		 * edit-level capability: opening the list (core.manage) must not be enough.
		 */
		$identity = $this->app?->getIdentity();

		if (
			!$identity?->authorise('core.create', $this->option)
			&& !$identity?->authorise('core.edit', $this->option)
		)
		{
			throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$previewData     = $this->input->get('preview', [], 'array');
		$templateOptions = $this->input->get('jform', [], 'array');
		$text            = is_string($previewData['text'] ?? null) ? $previewData['text'] : '';
		$sampleImage     = is_string($previewData['sampleImage'] ?? null) ? $previewData['sampleImage'] : 'erensever';
		$textDebug       = ($previewData['textdebug'] ?? false) === '1'
			|| ($previewData['textdebug'] ?? false) === 1
			|| ($previewData['textdebug'] ?? false) === true;

		/** @var TemplateModel $model */
		$model = $this->getModel();

		// The sample image must be one of the bundled examples; anything else is a caller-chosen path.
		if (!array_key_exists($sampleImage, $model->getSampleImageData()))
		{
			throw new InvalidArgumentException(Text::_('COM_SOCIALMAGICK_PREVIEW_ERR_INVALID_SAMPLE'), 400);
		}

		// Run the submitted options through the same validation a save would get. The preview does
		// not save a title, so an empty one must not fail validation.
		$form = $model->getForm($templateOptions, false);

		if ($form !== false)
		{
			$form->setFieldAttribute('title', 'required', 'false');

			$templateOptions = $model->validate($form, $templateOptions);

			if ($templateOptions === false)
			{
				throw new InvalidArgumentException(Text::_('COM_SOCIALMAGICK_PREVIEW_ERR_INVALID_OPTIONS'), 400);
			}
		}

		try
		{
			$url = $model->getPreviewImage($templateOptions, $text, $sampleImage, $textDebug);
		}
		catch (Throwable)
		{
			// A failed preview is not an error worth a stack trace; the client shows a placeholder.
			$url = null;
		}

		// Always answer with valid JSON: an explicit null, never the literal string NULL.
		$this->app?->setHeader('Content-Type', 'application/json; charset=utf-8', true);

		echo json_encode(['image' => $url]);

		$this->app->close();
	}

	/**
	 * Removes all generated OpenGraph images from the cache
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   3.0.0
	 */
	public function purge()
	{
		$this->checkToken();

		if (!$this->app?->getIdentity()?->authorise('core.admin', $this->option))
		{
			throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		/** @var ImagesModel $model */
		$model  = $this->getModel('Images');
		$purged = $model->removeAllImages();

		$type    = $purged ? 'success' : 'error';
		$message = $purged
			? 'COM_SOCIALMAGICK_TEMPLATE_LBL_PURGED'
			: 'COM_SOCIALMAGICK_TEMPLATE_LBL_NOT_PURGED';

		$this->setRedirect(
			Route::_(
				'index.php?option=' . $this->option . '&view=' . $this->view_list
				. $this->getRedirectToListAppend(),
				false
			),
			Text::_($message),
			$type
		);
	}

	/**
	 * Returns the total size of the generated images folder in bytes, formatted as JSON.
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   3.0.0
	 */
	public function imagestotalsize(): void
	{
		$this->checkToken();

		if (!$this->app?->getIdentity()?->authorise('core.admin', 'com_socialmagick'))
		{
			throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		/** @var ImagesModel $model */
		$model = $this->getModel('Images');
		$total = $model->getTotalSize();

		echo <<< JSON
{"total": $total}
JSON;

	}
}