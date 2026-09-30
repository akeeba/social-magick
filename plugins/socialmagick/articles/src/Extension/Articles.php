<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\SocialMagick\Articles\Extension;

defined('_JEXEC') || die;

use Akeeba\Component\SocialMagick\Administrator\Library\ImageGenerator\ImageGenerator;
use Akeeba\Component\SocialMagick\Administrator\Library\JoomlaMedia\MediaProviderHelper;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\CategoryRetrievalTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ExtraImageFetchTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\InheritanceAwareMergeTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ItemVisibilityTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\ParametersRetriever\ParamsFromRegistryTrait;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\AbstractPlugin;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event\ItemDescriptionEvent;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event\ItemImageEvent;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event\ItemParametersEvent;
use Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event\ItemTitleEvent;
use Akeeba\Plugin\System\SocialMagick\Extension\Traits\ImageGeneratorHelperTrait;
use Akeeba\Plugin\System\SocialMagick\Extension\Traits\ParametersRetrieverTrait;
use Exception;
use Joomla\CMS\Event\Model as JoomlaModel;
use Joomla\CMS\Menu\MenuItem;
use Joomla\Component\Content\Administrator\Model\ArticleModel;
use Joomla\Component\Content\Administrator\Table\ArticleTable;
use Joomla\Event\Priority;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Throwable;
use function defined;

final class Articles extends AbstractPlugin
{
	use ParamsFromRegistryTrait;
	use InheritanceAwareMergeTrait;
	use CategoryRetrievalTrait;
	use ExtraImageFetchTrait;
	use ItemVisibilityTrait;
	use ParametersRetrieverTrait;
	use ImageGeneratorHelperTrait;

	/**
	 * Cached parameters per article ID
	 *
	 * @since 3.0.0
	 */
	private array $articleParameters = [];

	/**
	 * Article objects per article ID
	 *
	 * @var   array<object>
	 * @since 3.0.0
	 */
	private array $articlesById = [];

	/**
	 * Cached parameters **FOR ARTICLES** per category ID
	 *
	 * @since 3.0.0
	 */
	private array $categoryArticleParameters = [];

	/**
	 * A cached copy of com_content's ArticleModel
	 *
	 * @var   ArticleModel
	 * @since 3.0.0
	 */
	private ArticleModel $articleModel;

	public function __construct($config = [])
	{
		parent::__construct($config);

		$this->supportedComponent    = 'com_content';
		$this->itemInjectedForms     = [
			'com_content.article'                => 'socialmagick_article',
			'com_categories.categorycom_content' => 'socialmagick_category',
		];
		$this->itemDataKey           = 'attribs';
		$this->menuItemInjectedForms = [
			'categories' => 'socialmagick_menu_category',
			'category'   => 'socialmagick_menu_category',
			'*'          => 'socialmagick_menu_article',
		];
	}

	public static function getSubscribedEvents(): array
	{
		return array_merge(
			parent::getSubscribedEvents(),
			[
				'onContentBeforeSave'  => ['onContentBeforeSave', Priority::MIN],
				'onContentAfterSave'   => ['onContentAfterSave', Priority::MIN],
				'onContentChangeState' => ['onContentChangeState', Priority::MIN],
			]
		);
	}

	/** @inheritDoc */
	public function onSocialMagickItemImage(ItemImageEvent $event): void
	{
		$menuItem  = $event->getMenuItem();
		$input     = $event->getInput();
		$params    = $event->getParams();
		$articleId = $this->getArticleIdFromMenuItem($menuItem, $input);

		if (empty($articleId))
		{
			return;
		}

		$contentObject = $this->getArticleById($articleId);

		if (empty($contentObject))
		{
			return;
		}

		$template = $params->get('template');

		if (empty($template))
		{
			return;
		}

		$templateOptions = (new ImageGenerator($this->getComponentParams(), $this->getDatabase()))
			->getTemplateOptions($template);
		$imageSource     = $templateOptions['image_source'] ?? 'customfullintro';
		$customFieldName = $templateOptions['image_field'] ?? 'ogimage';

		$extraImage = $this->getExtraImage($imageSource, $contentObject, $customFieldName);

		if (!$extraImage)
		{
			return;
		}

		$event->addResult($extraImage);
	}

	/** @inheritDoc */
	public function onSocialMagickItemTitle(ItemTitleEvent $event): void
	{
		$menuItem  = $event->getMenuItem();
		$input     = $event->getInput();
		$params    = $event->getParams();
		$articleId = $this->getArticleIdFromMenuItem($menuItem, $input);

		if (empty($articleId))
		{
			return;
		}

		$contentObject = $this->getArticleById($articleId);

		if (empty($contentObject))
		{
			return;
		}

		$template = $params->get('template');

		if (empty($template))
		{
			return;
		}

		$templateOptions = (new ImageGenerator($this->getComponentParams(), $this->getDatabase()))
			->getTemplateOptions($template);
		$useArticle      = ($templateOptions['use_article'] ?? 1) == 1;

		if (!$useArticle)
		{
			return;
		}

		$event->addResult($contentObject->title);
	}

	/** @inheritDoc */
	public function onSocialMagickItemDescription(ItemDescriptionEvent $event): void
	{
		$menuItem  = $event->getMenuItem();
		$input     = $event->getInput();
		$params    = $event->getParams();
		$articleId = $this->getArticleIdFromMenuItem($menuItem, $input);

		if (empty($articleId))
		{
			return;
		}

		$contentObject = $this->getArticleById($articleId);

		if (empty($contentObject))
		{
			return;
		}

		$metaDesc = trim($contentObject->metadesc ?: '');

		if (empty($metaDesc))
		{
			return;
		}

		$event->addResult($metaDesc);
	}

	/** @inheritDoc */
	public function onSocialMagickItemParameters(ItemParametersEvent $event): void
	{
		$menuItem  = $event->getMenuItem();
		$input     = $event->getInput();
		$articleId = $this->getArticleIdFromMenuItem($menuItem, $input);

		if (empty($articleId))
		{
			return;
		}

		// An article the current visitor cannot see must contribute nothing at all, not even its
		// category's settings.
		if (empty($this->getArticleById($articleId)))
		{
			return;
		}

		$event->addResult($this->getArticleParameters($articleId));
	}

	/**
	 * Handles saving articles. Implements automatic image generation.
	 *
	 * @param   JoomlaModel\BeforeSaveEvent  $event
	 *
	 * @return  void
	 * @throws  Exception
	 */
	public function onContentBeforeSave(JoomlaModel\BeforeSaveEvent $event): void
	{
		// We are only interested in doing something when saving an article.
		if ($event->getContext() !== 'com_content.article')
		{
			return;
		}

		/**
		 * The article is being saved deliberately by an authorised user: do not apply the front-end
		 * visibility checks to it. They would read the still-unwritten (or still-unpublished)
		 * database row and suppress the parameters of the very item being saved.
		 */
		$this->bypassItemVisibilityCheck = true;

		try
		{
			/** @var ArticleTable $article */
			$article   = $event->getItem();
			$articleId = $article->getId();
			$isNew     = empty($articleId);

			$parametersRetriever = $this->getParamsRetriever();
			$imageGenerator      = $this->getImageGenerator();
			$fakeInput           = new Input([
				'option' => 'com_content',
				'view'   => 'article',
				'id'     => $isNew ? 0 : $articleId,
			]);

			$postData = $this->getApplication()->getInput()->post->get('jform');
			$postData = is_array($postData) ? $postData : [];
			$smData   = $postData['socialmagick'] ?? [];
			$smData   = is_array($smData) ? $smData : [];

			/**
			 * Apply the same limits as the form injection: a user barred by the "Allow Frontend
			 * Editing" or "Limit OpenGraph Settings To These Groups" options may not set any
			 * SocialMagick options through the save request, no matter what they smuggle into the
			 * raw POST (security.md M2). Super Users are never limited.
			 */
			if ($this->limitedByFrontendEditing() || $this->limitedByUserGroups())
			{
				$smData = [];
			}

			// Only the keys which drive automatic image generation are accepted, only as scalars,
			// and "-1" (inherit) is not an override.
			$smData = array_intersect_key($smData, array_flip(['autoimage_generate', 'autoimage_template', 'template']));
			$smData = array_filter($smData, fn($x) => is_scalar($x) && !in_array($x, ['-1', ''], true));

			// autoimage_generate must be one of the documented choices.
			if (isset($smData['autoimage_generate']) && !in_array($smData['autoimage_generate'], ['never', 'intro', 'full', 'both'], true))
			{
				unset($smData['autoimage_generate']);
			}

			// The chosen templates must exist and be enabled.
			$templates = $imageGenerator->getTemplates() ?? [];

			foreach (['template', 'autoimage_template'] as $templateKey)
			{
				if (!isset($smData[$templateKey]))
				{
					continue;
				}

				$templateId = (int) $smData[$templateKey];

				if ($templateId <= 0 || !array_key_exists($templateId, $templates))
				{
					unset($smData[$templateKey]);
				}
			}

			$params              = $parametersRetriever->getApplicableOGParameters(null, $fakeInput, $smData);
			$params['template']  = $params['autoimage_template'] ?? 2;

			// Is automatic image generation enabled?
			$autoImage = $params['autoimage_generate'] ?? 'never';

			if ($autoImage === 'never' && !$imageGenerator->isAvailable())
			{
				// Nope. We are not supposed to generate images automatically. Go away.
				return;
			}

			// Check if we actually **need** to generate any new images automatically.
			$imageRegistry = new Registry($article->images ?: '{}');
			$needsIntro    = in_array($autoImage, ['intro', 'both']) && !$imageRegistry->get('image_intro', null);
			$needsFull     = in_array($autoImage, ['full', 'both']) && !$imageRegistry->get('image_fulltext', null);

			if (!$needsIntro && !$needsFull)
			{
				// Nothing to do. Go away.
				return;
			}

			global $socialMagickText;

			$socialMagickText = $article->title;

			$arguments = $parametersRetriever->getOpenGraphImageGeneratorArguments($params, null, $fakeInput);

			unset($arguments['force']);

			$arguments['articleId'] = $articleId;

			$mediaUri = $imageGenerator->getAutoImage(...$arguments);

			if (!$mediaUri)
			{
				// We failed to save the generated image. Sorry, can't do anythign else here :(
				return;
			}

			$mpHelper            = new MediaProviderHelper($this->getApplication(), $this->getComponentParams());
			$actualThingToInsert = $mpHelper->mediaUriToMediaFieldWeirdUriThing($mediaUri);

			if ($needsIntro)
			{
				$imageRegistry->set('image_intro', $actualThingToInsert);
				$imageRegistry->set('image_intro_alt', '');
				$imageRegistry->set('image_intro_caption', '');
			}

			if ($needsFull)
			{
				$imageRegistry->set('image_fulltext', $actualThingToInsert);
				$imageRegistry->set('image_fulltext_alt', '');
				$imageRegistry->set('image_fulltext_caption', '');
			}

			$article->images = $imageRegistry->toString('JSON');
		}
		finally
		{
			$this->bypassItemVisibilityCheck = false;
		}
	}

	/**
	 * Purges the auto-generated image of an article that is (no longer) publicly visible.
	 *
	 * The generated OpenGraph images are public by definition, but an image that exists only to
	 * describe a hidden item should not stay published once the item becomes hidden
	 * (security.md L4). Deleting a file that does not exist is a no-op, so running this on every
	 * save and state change is cheap.
	 *
	 * @param   JoomlaModel\AfterSaveEvent  $event
	 *
	 * @return  void
	 *
	 * @since   3.1.0
	 */
	public function onContentAfterSave(JoomlaModel\AfterSaveEvent $event): void
	{
		if ($event->getContext() !== 'com_content.article')
		{
			return;
		}

		$item = $event->getItem();

		is_object($item) && $this->purgeAutoImageForHiddenItem($item);
	}

	/**
	 * Purges the auto-generated images of articles moved to a non-public state from the list view.
	 *
	 * @param   JoomlaModel\AfterChangeStateEvent  $event
	 *
	 * @return  void
	 *
	 * @since   3.1.0
	 */
	public function onContentChangeState(JoomlaModel\AfterChangeStateEvent $event): void
	{
		if ($event->getContext() !== 'com_content.article')
		{
			return;
		}

		foreach ($event->getPks() as $pk)
		{
			try
			{
				$item = $this->getArticleModel()->getItem((int) $pk);
			}
			catch (Exception)
			{
				continue;
			}

			is_object($item) && $this->purgeAutoImageForHiddenItem($item);
		}
	}

	/**
	 * Deletes an article's auto-generated image files unless the article is publicly visible.
	 *
	 * The article's own `images` field tells us exactly which files exist to describe it — the
	 * file name alone would not, because a brand-new article's image is generated before the
	 * article has an id (known issue #4) and is therefore named after id 0, not the article.
	 * Only files inside the configured auto-image subdirectory are touched: an image the user
	 * chose themselves lives elsewhere and must survive.
	 *
	 * @param   object  $article  The article record.
	 *
	 * @return  void
	 *
	 * @since   3.1.0
	 */
	private function purgeAutoImageForHiddenItem(object $article): void
	{
		if ($this->isArticlePubliclyVisible($article))
		{
			return;
		}

		try
		{
			$app      = $this->getApplication();
			$cParams  = $this->getComponentParams();
			$mpHelper = new MediaProviderHelper($app, $cParams);
			$adapter  = $mpHelper->getAdapter((string) $cParams->get('autoimage_adapter', $mpHelper->getDefaultAdapterName()));
			$subDir   = trim((string) $cParams->get('autoimage_subdirectory', ''), '/');

			if ($subDir === '')
			{
				return;
			}

			$images = $article->images ?? '{}';
			$images = is_string($images) ? json_decode($images, true) : (array) $images;
			$images = is_array($images) ? $images : [];

			foreach (['image_intro', 'image_fulltext'] as $key)
			{
				$value = (string) ($images[$key] ?? '');

				if ($value === '')
				{
					continue;
				}

				// Strip the #joomlaImage:// fragment (and any query), then make the site-relative
				// path relative to the adapter's root (the local images adapter is rooted at images/).
				$path = preg_replace('/[?#].*$/', '', $value);
				$path = preg_replace('#^images/#', '', (string) $path);

				if (!str_starts_with($path, $subDir . '/'))
				{
					continue;
				}

				try
				{
					$adapter->delete($path);
				}
				catch (Throwable)
				{
					// The file does not exist (or the adapter refused): nothing to purge.
				}
			}
		}
		catch (Throwable)
		{
			// Best effort only; never break saving an article over a purge failure.
		}
	}

	/**
	 * Is this article visible to an anonymous visitor, ignoring the current request's user?
	 *
	 * @param   object  $article  The article record.
	 *
	 * @return  bool
	 *
	 * @since   3.1.0
	 */
	private function isArticlePubliclyVisible(object $article): bool
	{
		if ((int) ($article->state ?? 0) !== 1)
		{
			return false;
		}

		if ((int) ($article->access ?? 1) !== 1)
		{
			return false;
		}

		if (!$this->isWithinPublicationWindow($article))
		{
			return false;
		}

		$categoryId = (int) ($article->catid ?? 0);

		if ($categoryId > 0)
		{
			$category = $this->getCategoryById($categoryId);

			if (!is_object($category) || (int) ($category->published ?? 0) !== 1 || (int) ($category->access ?? 1) !== 1)
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Gets the additional image to apply to the article
	 *
	 * @param   string|null  $imageSource      The image source type
	 * @param   object|null  $contentObject    The content item where the image data and custom fields are.
	 * @param   string|null  $customFieldName  The name of the Joomla! Custom Field when `$imageSource` is `custom`.
	 *
	 * @return  string|null  The (hopefully relative) image path. NULL if no image is found or applicable.
	 *
	 * @since   3.0.0
	 */
	private function getExtraImage(?string $imageSource, ?object $contentObject = null, ?string $customFieldName = null): ?string
	{
		switch ($imageSource)
		{
			default:
				return null;

			case 'fullintro':
				return $this->getExtraImage('fulltext', $contentObject)
					?? $this->getExtraImage('intro', $contentObject);

			case 'introfull':
				return $this->getExtraImage('intro', $contentObject)
					?? $this->getExtraImage('fulltext', $contentObject);

			case 'customfullintro':
				return $this->getExtraImage('custom', $contentObject)
					?? $this->getExtraImage('fulltext', $contentObject)
					?? $this->getExtraImage('intro', $contentObject);

			case 'customintrofull':
				return $this->getExtraImage('custom', $contentObject)
					?? $this->getExtraImage('intro', $contentObject)
					?? $this->getExtraImage('fulltext', $contentObject);

			case 'intro':
			case 'fulltext':
				return $this->getImageFromItem($contentObject, 'images', 'image_' . $imageSource);

			case 'custom':
				return $this->getImageFromCustomField($contentObject, $customFieldName ?? '', 'com_content.article');
		}
	}

	/**
	 * Returns an article record given an article ID.
	 *
	 * @param   int|null  $id  The article ID.
	 *
	 * @return  object|null
	 *
	 * @since   3.0.0
	 */
	private function getArticleById(?int $id): ?object
	{
		if (isset($this->articlesById[$id]))
		{
			return $this->articlesById[$id];
		}

		try
		{
			$article = $id === null
				? null
				: ($this->getArticleModel()->getItem($id) ?: null);

			// Never hand out an article the current visitor could not see on the front-end: its
			// title, image and settings end up in public meta tags and public image files.
			if (is_object($article) && !$this->isItemVisibleToCurrentVisitor($article))
			{
				$article = null;
			}

			$this->articlesById[$id] = $article;
		}
		catch (Exception)
		{
			$this->articlesById[$id] = null;
		}

		return $this->articlesById[$id];
	}

	/**
	 * Get the numeric article ID from the Joomla menu item, and the current request.
	 *
	 * @param   MenuItem|null  $activeMenuItem  The Joomla! menu item to handle.
	 * @param   Input|null     $input           The Joomla! input object
	 *
	 * @return  int|null
	 * @since   3.0.0
	 */
	private function getArticleIdFromMenuItem(?MenuItem $activeMenuItem = null, ?Input $input = null): ?int
	{
		if (empty($activeMenuItem))
		{
			//return null;
		}

		$menuOption    = $activeMenuItem?->query['option'] ?? '';
		$currentOption = $input?->getCmd('option', $menuOption) ?? $menuOption;

		if (empty($menuOption) && !empty($currentOption))
		{
			$menuOption = $currentOption;
		}

		if (!empty($menuOption) && ($menuOption !== $currentOption))
		{
			$menuOption = $currentOption;
		}

		// We can only handle com_content menu items here.
		if ($menuOption != 'com_content')
		{
			return null;
		}

		$task        = $input?->getCmd('task', $activeMenuItem->query['task'] ?? '')
			?? $activeMenuItem->query['task'];
		$defaultView = '';

		if (strpos($task, '.') !== false)
		{
			[$defaultView,] = explode('.', $task);
		}

		$view = $input?->getCmd('view', ($activeMenuItem->query['view'] ?? '') ?: $defaultView);

		return match ($view)
		{
			// Only the article view displays the item named by `id`. The Featured and Archive views are
			// list views: they ignore `id`, so reading it here would attach a different (possibly
			// hidden) article's OpenGraph data to the list page.
			'article' => $input?->getInt('id', $activeMenuItem->query['id'] ?? null),
			default => null,
		};
	}

	/**
	 * Get the SocialMagick parameters for an article.
	 *
	 * @param   int  $id  The article ID.
	 *
	 * @return  array
	 *
	 * @since   3.0.0
	 */
	private function getArticleParameters(int $id): array
	{
		// Return cached results quickly.
		if (isset($this->articleParameters[$id]))
		{
			return $this->articleParameters[$id];
		}

		$article = $this->getArticleById($id);

		if (!is_object($article))
		{
			return $this->articleParameters[$id] = [];
		}

		// Get the article parameters from the category, and from the article itself.
		$catParams     = $this->getCategoryParameters($article->catid, 'article_');
		$articleParams = $this->getParamsFromRegistry(new Registry($article->attribs));

		// Return article parameters by merging the parameters coming from categories and the article itself.
		return $this->articleParameters[$id] = $this->inheritanceAwareMerge($catParams, $articleParams);
	}

	/**
	 * Retrieves the article model instance.
	 *
	 * This method ensures the article model is initialised and returned. If the model
	 * is not already set, it will be created using the MVC factory with a specific configuration.
	 *
	 * @return  ArticleModel  The article model instance.
	 * @throws  Exception
	 * @since   3.0.0
	 */
	private function getArticleModel(): ArticleModel
	{
		$factory = $this->getApplication()->bootComponent('com_content')->getMVCFactory();

		return $this->articleModel ??= $factory->createModel('Article', 'Administrator', ['ignore_request' => true]);
	}
}