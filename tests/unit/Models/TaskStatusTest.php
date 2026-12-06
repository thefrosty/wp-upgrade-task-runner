<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner\Models;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\Tests\WpUpgradeTaskRunner\WpUnitTestCase;
use TheFrosty\WpUpgradeTaskRunner\Models\TaskStatus;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModelFactory;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Tasks\ExampleMigrationTask;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use function delete_option;
use function time;
use function wp_clear_scheduled_hook;
use function wp_schedule_single_event;

/**
 * Class TaskStatusTest
 * @package TheFrosty\Tests\WpUpgradeTaskRunner\Models
 */
#[CoversClass(TaskStatus::class)]
class TaskStatusTest extends WpUnitTestCase
{

    private UpgradeModel $model;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        $model = UpgradeModelFactory::createModel([
            UpgradeModel::FIELD_DATE => ExampleMigrationTask::DATE,
            UpgradeModel::FIELD_TITLE => ExampleMigrationTask::TITLE,
            UpgradeModel::FIELD_DESCRIPTION => ExampleMigrationTask::DESCRIPTION,
            UpgradeModel::FIELD_TASK_RUNNER => new ExampleMigrationTask(),
        ]);
        self::assertInstanceOf(UpgradeModel::class, $model);
        $this->model = $model;
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        wp_clear_scheduled_hook(ExampleMigrationTask::class);
        delete_option(Upgrade::OPTION_NAME);
        parent::tearDown();
    }

    /**
     * A task that hasn't run, and isn't scheduled, is pending.
     */
    public function testPending(): void
    {
        $this->assertSame(TaskStatus::Pending, TaskStatus::fromModel($this->model));
    }

    /**
     * A scheduled task is found regardless of the model (user ID) it was scheduled with.
     */
    public function testScheduled(): void
    {
        $scheduled = clone $this->model;
        $scheduled->setUserId(1);
        wp_schedule_single_event(time(), ExampleMigrationTask::class, [$scheduled]);

        $this->assertSame(TaskStatus::Scheduled, TaskStatus::fromModel($this->model));
    }

    /**
     * A task saved in the options is completed.
     */
    public function testCompleted(): void
    {
        Option::updateOption([
            Option::getOptionKey($this->model) => [
                Option::SETTING_DATE => 'now',
                Option::SETTING_TASK_RUNNER => ExampleMigrationTask::class,
                Option::SETTING_USER => 0,
            ],
        ]);

        $this->assertSame(TaskStatus::Completed, TaskStatus::fromModel($this->model));
    }
}
