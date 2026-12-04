<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\SocialMagick\IntegrationTest\Tests;

defined('_JEXEC') or die;

use Akeeba\SocialMagick\IntegrationTest\AbstractE2ETestCase;
use PHPUnit\Framework\Attributes\DataProvider;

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

		// Each test must only ever see its own run in the scheduler's log.
		$this->cli()->run(['rm', '-f', '/var/www/html/administrator/logs/joomla_scheduler.php']);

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

		$this->assertSame(
			0,
			(int) $this->db()->value('SELECT last_exit_code FROM #__scheduler_tasks WHERE id = ?', [$this->taskId]),
			sprintf("The task fails when media/com_socialmagick/generated does not exist. scheduler:run exited %d:\n%s", $exitCode, $output)
		);
	}

	public function testAPhpErrorIsRecordedAsAFailedRunAndReleasesTheLock(): void
	{
		// No task parameter reaches a PHP \Error once they are validated, so break the installed model instead.
		$model  = '/var/www/html/administrator/components/com_socialmagick/src/Model/ImagesModel.php';
		$backup = '/tmp/ImagesModel.php.e2e';

		$this->mustRun(['cp', '-p', $model, $backup]);

		try
		{
			$this->mustRun([
				'php', '-r',
				'$code = preg_replace(\'/function removeOldImages\\([^{]*\\{/\', \'$0 throw new \\TypeError("E2E injected fault");\', file_get_contents($argv[1]), 1, $count);'
				. ' if ($count !== 1) { exit(1); } file_put_contents($argv[1], $code);',
				$model,
			]);

			[, $output] = $this->runTask();
		}
		finally
		{
			$this->mustRun(['cp', '-p', $backup, $model]);
			$this->mustRun(['rm', '-f', $backup]);
		}

		$this->assertRunRecordedAsFailed($output);
		$this->assertStringContainsString('TypeError: E2E injected fault', $this->schedulerLog(), $output);
	}

	/**
	 * @return  array<string, array{0: mixed}>
	 */
	public static function invalidOlderThanProvider(): array
	{
		return [
			'array'               => [['P1D']],
			'object'              => [['interval' => 'P1D']],
			'number'              => [7],
			'not a date interval' => ['yesterday-ish'],
			'empty string'        => [''],
		];
	}

	#[DataProvider('invalidOlderThanProvider')]
	public function testAnInvalidOlderThanParameterFailsTheTaskWithoutRemovingAnything(mixed $olderThan): void
	{
		$this->clearGeneratedImages();
		$this->frontendPage($this->newBrowser(), $this->articleQuery('public'));

		$images = $this->generatedImages();

		$this->assertCount(1, $images, 'Setup: one front-end request should have generated one image.');
		$this->cli()->run(['touch', '-d', '3 years ago', '/var/www/html/' . $images[0]]);

		$this->db()->query(
			'UPDATE #__scheduler_tasks SET params = ? WHERE id = ?',
			[json_encode(['olderthan' => $olderThan, 'individual_log' => false, 'log_file' => '', 'notifications' => []]), $this->taskId]
		);

		[, $output] = $this->runTask();

		$this->assertRunRecordedAsFailed($output);
		$this->assertSame($images, $this->generatedImages(), 'An invalid task parameter must not remove anything.');
		$this->assertStringContainsString('Invalid "olderthan" task parameter', $this->schedulerLog(), $output);
	}

	private function assertRunRecordedAsFailed(string $output): void
	{
		$count = fn(string $condition): int => (int) $this->db()->value(
			'SELECT COUNT(*) FROM #__scheduler_tasks WHERE id = ? AND ' . $condition,
			[$this->taskId]
		);

		$this->assertSame(1, $count('locked IS NULL'), "The task was left locked.\n" . $output);
		$this->assertSame(1, $count('times_failed = 1'), "The failed run was not counted.\n" . $output);
		$this->assertSame(1, $count('last_exit_code <> 0'), "The failed run was not recorded.\n" . $output);
	}

	private function schedulerLog(): string
	{
		return $this->mustRun(['cat', '/var/www/html/administrator/logs/joomla_scheduler.php']);
	}

	/**
	 * @param   string[]  $command
	 */
	private function mustRun(array $command): string
	{
		[$exitCode, $output] = $this->cli()->run($command);

		$this->assertSame(0, $exitCode, implode(' ', $command) . "\n" . $output);

		return $output;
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
