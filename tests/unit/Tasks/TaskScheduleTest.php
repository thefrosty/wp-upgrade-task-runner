<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner\Tasks;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\Tests\WpUpgradeTaskRunner\WpUnitTestCase;
use TheFrosty\WpUpgradeTaskRunner\Api\AbstractTaskRunner;
use TheFrosty\WpUpgradeTaskRunner\Models\TaskStatus;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskSchedule;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use function _set_cron_array;
use function add_filter;
use function delete_option;
use function do_action_ref_array;
use function is_int;
use function is_string;
use function remove_all_actions;
use function remove_all_filters;

/**
 * Class TaskScheduleTest
 * Uses an anonymous task class, as registered in #107: it can't be serialized, so it can't be a cron arg (#110).
 * @package TheFrosty\Tests\WpUpgradeTaskRunner\Tasks
 */
#[CoversClass(TaskSchedule::class)]
#[CoversClass(TaskLoader::class)]
#[CoversClass(AbstractTaskRunner::class)]
class TaskScheduleTest extends WpUnitTestCase
{

    private const int USER_ID = 7;

    private AbstractTaskRunner $runner;

    private UpgradeModel $model;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        _set_cron_array([]);
        $this->runner = new class extends AbstractTaskRunner {
            public const string DATE = '2026-12-06';
            public const string DESCRIPTION = 'Adds our custom Super Admin role and additional configuration.';
            public const string TITLE = 'CORE New Install Setup';

            /** @var UpgradeModel[] The models this task was dispatched with. */
            public array $dispatched = [];

            public function dispatch(UpgradeModel $model): void
            {
                $this->dispatched[] = $model;
                $this->clearScheduledEvent(self::class, $model);
                $this->complete($model);
            }
        };
        $this->model = new UpgradeModel([
            UpgradeModel::FIELD_DATE => $this->runner::DATE,
            UpgradeModel::FIELD_TITLE => $this->runner::TITLE,
            UpgradeModel::FIELD_DESCRIPTION => $this->runner::DESCRIPTION,
            UpgradeModel::FIELD_TASK_RUNNER => $this->runner,
        ]);
        $this->model->setUserId(self::USER_ID);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        _set_cron_array([]);
        remove_all_filters(TaskLoader::REGISTER_TASKS_TAG);
        remove_all_actions(TaskSchedule::HOOK);
        remove_all_actions($this->runner::class);
        delete_option(Upgrade::OPTION_NAME);
        parent::tearDown();
    }

    /**
     * An anonymous task schedules with scalar args (no "Serialization ... is not allowed"), only once.
     */
    public function testSchedule(): void
    {
        $this->runner->scheduleEvent($this->runner::class, $this->model);

        $this->assertTrue(TaskSchedule::isScheduled($this->model));
        $this->assertSame(TaskStatus::Scheduled, TaskStatus::fromModel($this->model));
        $event = TaskSchedule::getEvent($this->model);
        $this->assertIsObject($event);
        $this->assertSame(TaskSchedule::HOOK, $event->hook);
        $this->assertSame([Option::getOptionKey($this->model), self::USER_ID], $event->args);
        $this->assertTrue(is_string($event->args[0]) && is_int($event->args[1]));

        // Already scheduled, even by another user.
        $other_user = clone $this->model;
        $other_user->setUserId(self::USER_ID + 1);
        $this->assertFalse(TaskSchedule::schedule($other_user));
    }

    /**
     * Clearing removes the task's event, whichever user scheduled it.
     */
    public function testClear(): void
    {
        TaskSchedule::schedule($this->model);
        $other_user = clone $this->model;
        $other_user->setUserId(0);

        $this->runner->clearScheduledEvent($this->runner::class, $other_user);

        $this->assertFalse(TaskSchedule::isScheduled($this->model));
        $this->assertSame(TaskStatus::Pending, TaskStatus::fromModel($this->model));
    }

    /**
     * The cron event finds the task by its key, runs it as the scheduling user, and never runs a completed task.
     */
    public function testScheduledEventRunsTask(): void
    {
        $task_loader = new TaskLoader();
        add_filter(TaskLoader::REGISTER_TASKS_TAG, fn(array $tasks): array => [...$tasks, $this->runner]);
        $reflection = $this->getReflection($task_loader);
        $reflection->getMethod('registerTasks')->invoke($task_loader);
        $reflection->getMethod('registerTasksListeners')->invoke($task_loader);
        TaskSchedule::schedule($this->model);

        do_action_ref_array(TaskSchedule::HOOK, TaskSchedule::getArgs($this->model));

        $this->assertCount(1, $this->runner->dispatched);
        $this->assertSame(self::USER_ID, $this->runner->dispatched[0]->getUserId());
        $this->assertSame(TaskStatus::Completed, TaskStatus::fromModel($this->model));
        $this->assertSame(self::USER_ID, Option::getOptions()[Option::getOptionKey($this->model)][Option::SETTING_USER]);
        $this->assertFalse(TaskSchedule::isScheduled($this->model));

        do_action_ref_array(TaskSchedule::HOOK, TaskSchedule::getArgs($this->model));
        $this->assertCount(1, $this->runner->dispatched);
    }

    /**
     * An unknown key does nothing.
     */
    public function testUnknownTask(): void
    {
        $task_loader = new TaskLoader();
        $this->getReflection($task_loader)->getMethod('runScheduledTask')->invoke($task_loader, 'not-a-task', 1);

        $this->assertSame([], $this->runner->dispatched);
        $this->assertSame([], Option::getOptions());
    }
}
