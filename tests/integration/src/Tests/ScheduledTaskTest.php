<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;

/**
 * The "Remove old OpenGraph images" scheduled task (plg_task_socialmagick).
 *
 * Run the way a real site runs it from cron: `cli/joomla.php scheduler:run --id=…` inside the php
 * container, against a task row shaped like the one com_scheduler's form saves.
 *
 * @since 3.1.0
 */
class ScheduledTaskTest extends AbstractE2ETestCase
{
	private int $taskId = 0;

	protected function setUp(): void
	{
		parent::setUp();

		$now          = gmdate('Y-m-d H:i:s');
		$this->taskId = $this->db()->insert('#__scheduler_tasks', [
			'title'           => 'E2E Remove old OpenGraph images',
			'type'            => 'socialmagick.removeoldimages',
			'execution_rules' => json_encode(['rule-type' => 'interval-days', 'interval-days' => '1', 'exec-day' => '1', 'exec-time' => '00:00']),
			'cron_rules'      => json_encode(['type' => 'interval', 'exp' => 'P1D']),
			'state'           => 1,
			'params'          => json_encode(['olderthan' => 'P1D', 'individual_log' => false, 'log_file' => '', 'notifications' => []]),
			'created'         => $now,
			'created_by'      => (int) $this->fixture('users', 'admin'),
			'next_execution'  => $now,
		]);
	}

	protected function tearDown(): void
	{
		$this->db()->query('DELETE FROM #__scheduler_tasks WHERE id = ?', [$this->taskId]);

		parent::tearDown();
	}

	public function testOnlyImagesOlderThanTheCutOffAreRemoved(): void
	{
		$this->clearGeneratedImages();

		$this->frontendPage($this->newBrowser(), $this->articleQuery('public'));
		$this->frontendPage($this->newBrowser(), $this->articleQuery('override'));

		$images = $this->generatedImages();

		$this->assertCount(2, $images, 'Setup: two front-end requests should have generated two images.');

		[$old, $fresh] = $images;

		// Age one image to three days; the task is configured for "older than one day".
		$this->cli()->run(['touch', '-d', '3 days ago', '/var/www/html/' . $old]);

		[$exitCode, $output] = $this->runTask();

		$this->assertSame(0, $exitCode, $output);
		$this->assertSame([$fresh], $this->generatedImages(), 'The task did not remove exactly the stale image.');
		$this->assertSame(0, (int) $this->db()->value('SELECT last_exit_code FROM #__scheduler_tasks WHERE id = ?', [$this->taskId]));
	}

	public function testTheTaskCopesWithNoGeneratedImagesFolder(): void
	{
		// A site that never rendered an image, or where someone emptied media/: the folder is not part
		// of the installed package.
		$this->cli()->run(['rm', '-rf', '/var/www/html/' . self::GENERATED_DIR]);

		[$exitCode, $output] = $this->runTask();

		$this->assertOrKnownIssue(
			(int) $this->db()->value('SELECT last_exit_code FROM #__scheduler_tasks WHERE id = ?', [$this->taskId]) === 0,
			14,
			"The task fails when media/com_socialmagick/generated does not exist: ImagesModel::removeOldImages() lets RecursiveDirectoryIterator throw.\n"
			. sprintf("scheduler:run exited %d:\n%s", $exitCode, $output)
		);
	}

	/**
	 * Run the task through Joomla's console, as cron would.
	 *
	 * @return  array{0: int, 1: string}
	 */
	private function runTask(): array
	{
		return $this->cli()->joomla(['scheduler:run', '--id=' . $this->taskId]);
	}
}
