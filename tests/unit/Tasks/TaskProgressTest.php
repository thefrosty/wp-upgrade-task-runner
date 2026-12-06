<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner\Tasks;

use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use TheFrosty\Tests\WpUpgradeTaskRunner\WpUnitTestCase;
use TheFrosty\WpUpgradeTaskRunner\Api\AbstractTaskRunner;
use TheFrosty\WpUpgradeTaskRunner\Models\TaskStatus;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskProgress;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use function add_filter;
use function delete_option;
use function do_action;
use function remove_all_actions;
use function remove_all_filters;

/**
 * Class TaskProgressTest
 * @package TheFrosty\Tests\WpUpgradeTaskRunner\Tasks
 */
#[CoversClass(TaskProgress::class)]
#[CoversClass(TaskLoader::class)]
class TaskProgressTest extends WpUnitTestCase
{

    private AbstractTaskRunner $runner;

    private UpgradeModel $model;

    /**
     * Set up: a task runner that records what it saw while running, then throws.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->runner = new class extends AbstractTaskRunner {
            public const DATE = '2026-12-06';
            public const DESCRIPTION = 'Reports progress, then fails.';
            public const TITLE = 'Progress Test Task';

            /** @var array<string, mixed> What the task saw while running. */
            public array $seen = [];

            public function dispatch(UpgradeModel $model): void
            {
                $this->seen['status'] = TaskStatus::fromModel($model);
                $this->reportProgress($model, 'Step 1', 150);
                $this->seen['progress'] = TaskProgress::get($model);
                throw new RuntimeException('Task failed.');
            }
        };
        $this->model = new UpgradeModel([
            UpgradeModel::FIELD_DATE => $this->runner::DATE,
            UpgradeModel::FIELD_TITLE => $this->runner::TITLE,
            UpgradeModel::FIELD_DESCRIPTION => $this->runner::DESCRIPTION,
            UpgradeModel::FIELD_TASK_RUNNER => $this->runner,
        ]);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        TaskProgress::clear($this->model);
        remove_all_filters(TaskLoader::REGISTER_TASKS_TAG);
        remove_all_actions($this->runner::class);
        delete_option(Upgrade::OPTION_NAME);
        parent::tearDown();
    }

    /**
     * Start, update (the percent is clamped to 0-100), get & clear.
     */
    public function testLifecycle(): void
    {
        $this->assertNull(TaskProgress::get($this->model));

        TaskProgress::start($this->model);
        $progress = TaskProgress::get($this->model);
        $this->assertIsArray($progress);
        $this->assertSame('', $progress[TaskProgress::FIELD_MESSAGE]);
        $this->assertNull($progress[TaskProgress::FIELD_PERCENT]);
        $this->assertSame(TaskStatus::Running, TaskStatus::fromModel($this->model));

        TaskProgress::update($this->model, 'Halfway', -5);
        $progress = TaskProgress::get($this->model);
        $this->assertSame('Halfway', $progress[TaskProgress::FIELD_MESSAGE]);
        $this->assertSame(0, $progress[TaskProgress::FIELD_PERCENT]);

        TaskProgress::clear($this->model);
        $this->assertNull(TaskProgress::get($this->model));
        $this->assertSame(TaskStatus::Pending, TaskStatus::fromModel($this->model));
    }

    /**
     * The cron listener marks the task as running while it dispatches, and clears it even when the task throws.
     */
    public function testListenerTracksRunningTask(): void
    {
        $task_loader = new TaskLoader();
        add_filter(TaskLoader::REGISTER_TASKS_TAG, fn(array $tasks): array => [...$tasks, $this->runner]);
        $this->getReflection($task_loader)->getMethod('registerTasks')->invoke($task_loader);
        $this->getReflection($task_loader)->getMethod('registerTasksListeners')->invoke($task_loader);

        try {
            do_action($this->runner::class, $this->model);
            $this->fail('The task should have thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Task failed.', $exception->getMessage());
        }

        $this->assertSame(TaskStatus::Running, $this->runner->seen['status']);
        $this->assertSame('Step 1', $this->runner->seen['progress'][TaskProgress::FIELD_MESSAGE]);
        $this->assertSame(100, $this->runner->seen['progress'][TaskProgress::FIELD_PERCENT]);
        $this->assertNull(TaskProgress::get($this->model));
    }
}
