<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\Task\SocialMagick\Extension;

defined('_JEXEC') || die;

use Akeeba\Component\SocialMagick\Administrator\Model\ImagesModel;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Task\Task;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Event\SubscriberInterface;

class SocialMagick extends CMSPlugin implements SubscriberInterface
{
	use TaskPluginTrait;

	/** @inheritDoc */
	private const TASKS_MAP = [
		'socialmagick.removeoldimages' => [
			'langConstPrefix' => 'PLG_TASK_SOCIALMAGICK_TASK_REMOVEOLDIMAGES',
			'form'            => 'removeoldimages',
			'method'          => 'removeOldImages',
		],
	];

	/**
	 * Affects constructor behavior. If true, language files will be loaded automatically.
	 *
	 * @var    boolean
	 * @since  3.0.0
	 */
	protected $autoloadLanguage = true;

	/** @inheritDoc */
	public static function getSubscribedEvents(): array
	{
		// This task is disabled if the Akeeba Backup component is not installed or has been unpublished
		if (!ComponentHelper::isEnabled('com_socialmagick'))
		{
			return [];
		}

		return [
			'onTaskOptionsList'    => 'advertiseRoutines',
			'onExecuteTask'        => 'executeRoutine',
			'onContentPrepareForm' => 'enhanceTaskItemForm',
		];
	}

	/**
	 * Runs the requested routine, converting PHP errors into exceptions.
	 *
	 * Joomla's Task::run() only catches \Exception. A \Error would leave the task locked and its failed
	 * run unrecorded, which also stalls the lazy scheduler until the lock times out.
	 *
	 * @param   ExecuteTaskEvent  $event
	 *
	 * @return  void
	 * @throws  \Exception
	 * @since   3.1.0
	 */
	public function executeRoutine(ExecuteTaskEvent $event): void
	{
		try
		{
			$this->standardRoutineHandler($event);
		}
		catch (\Error $e)
		{
			throw new \RuntimeException(get_class($e) . ': ' . $e->getMessage(), (int) $e->getCode(), $e);
		}
	}

	/**
	 * Handles the `socialmagick.removeoldimages` scheduled task.
	 *
	 * @param   ExecuteTaskEvent  $event
	 *
	 * @return  int
	 * @throws  \Exception
	 * @since   3.0.0
	 */
	private function removeOldImages(ExecuteTaskEvent $event): int
	{
		// Get some basic information about the task at hand.
		/** @var Task $task */
		$params    = $event->getArgument('params') ?: (new \stdClass());
		$olderThan = $this->validateInterval($params->olderthan ?? 'P1W');

		/** @var MVCFactoryInterface $factory */
		$factory = $this->getApplication()->bootComponent('com_socialmagick')->getMvcFactory();
		/** @var ImagesModel $model */
		$model = $factory->createModel('Images', 'Administrator', ['ignore_request' => true]);

		$model->removeOldImages($olderThan);

		return Status::OK;
	}

	/**
	 * Makes sure the "older than" task parameter is a date interval specification.
	 *
	 * Task parameters are JSON-decoded from the database; nothing guarantees their type or format.
	 *
	 * @param   mixed  $olderThan  The raw task parameter.
	 *
	 * @return  string
	 * @throws  \InvalidArgumentException  When it is not a string DateInterval accepts.
	 * @since   3.1.0
	 */
	private function validateInterval(mixed $olderThan): string
	{
		$message = 'Invalid "olderthan" task parameter: expected a date interval such as P1W.';

		if (!is_string($olderThan))
		{
			throw new \InvalidArgumentException($message);
		}

		try
		{
			new \DateInterval($olderThan);
		}
		catch (\Exception $e)
		{
			throw new \InvalidArgumentException($message, 0, $e);
		}

		return $olderThan;
	}
}