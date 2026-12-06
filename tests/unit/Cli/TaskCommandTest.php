<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner\Cli;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\Tests\WpUpgradeTaskRunner\WpUnitTestCase;
use TheFrosty\WpUpgradeTaskRunner\Cli\TaskCommand;
use TheFrosty\WpUpgradeTaskRunner\Models\TaskStatus;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Tasks\ExampleMigrationTask;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use function add_filter;
use function array_keys;
use function delete_option;
use function get_userdata;
use function remove_all_filters;

/**
 * Class TaskCommandTest
 * `WP_CLI` isn't loaded in the test suite, so this covers the rows `list` renders, not the command output.
 * @package TheFrosty\Tests\WpUpgradeTaskRunner\Cli
 */
#[CoversClass(TaskCommand::class)]
class TaskCommandTest extends WpUnitTestCase
{

    private TaskCommand $command;

    private UpgradeModel $model;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        $task_loader = new TaskLoader();
        add_filter(TaskLoader::REGISTER_TASKS_TAG, static fn(array $tasks): array => [
            ...$tasks,
            new ExampleMigrationTask(),
        ]);
        $this->getReflection($task_loader)->getMethod('registerTasks')->invoke($task_loader);
        $task_loader->registerFields();
        $this->model = $task_loader->getFields()[0];
        $this->command = new TaskCommand($task_loader);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        remove_all_filters(TaskLoader::REGISTER_TASKS_TAG);
        delete_option(Upgrade::OPTION_NAME);
        parent::tearDown();
    }

    /**
     * A pending task's row.
     */
    public function testPendingRow(): void
    {
        $row = $this->getRow();

        $this->assertSame(TaskCommand::DEFAULT_FIELDS, array_keys($row));
        $this->assertSame(ExampleMigrationTask::TITLE, $row[TaskCommand::FIELD_TITLE]);
        $this->assertSame(ExampleMigrationTask::DATE, $row[TaskCommand::FIELD_DATE]);
        $this->assertSame(ExampleMigrationTask::class, $row[TaskCommand::FIELD_TASK]);
        $this->assertSame(TaskStatus::Pending->value, $row[TaskCommand::FIELD_STATUS]);
        $this->assertSame('', $row[TaskCommand::FIELD_COMPLETED]);
        $this->assertSame('', $row[TaskCommand::FIELD_USER]);
    }

    /**
     * A completed task's row has the (UTC) completed date and the user's login.
     */
    public function testCompletedRow(): void
    {
        $user_id = $this->createUser('administrator');
        Option::updateOption([
            Option::getOptionKey($this->model) => [
                Option::SETTING_DATE => 'Sunday, 06-Dec-26 20:00:00 UTC',
                Option::SETTING_TASK_RUNNER => ExampleMigrationTask::class,
                Option::SETTING_USER => $user_id,
            ],
        ]);
        $row = $this->getRow();

        $this->assertSame(TaskStatus::Completed->value, $row[TaskCommand::FIELD_STATUS]);
        $this->assertSame('2026-12-06T20:00:00+00:00', $row[TaskCommand::FIELD_COMPLETED]);
        $this->assertSame(get_userdata($user_id)->user_login, $row[TaskCommand::FIELD_USER]);
    }

    /**
     * A legacy (v1) option saved only the date string.
     */
    public function testLegacyCompletedRow(): void
    {
        Option::updateOption([Option::getOptionKey($this->model) => '2019-03-06 12:00:00']);
        $row = $this->getRow();

        $this->assertSame(TaskStatus::Completed->value, $row[TaskCommand::FIELD_STATUS]);
        $this->assertSame('2019-03-06T12:00:00+00:00', $row[TaskCommand::FIELD_COMPLETED]);
        $this->assertSame('', $row[TaskCommand::FIELD_USER]);
    }

    /**
     * Build the `list` row for the registered task.
     * @return array<string, string>
     */
    private function getRow(): array
    {
        return $this->getReflection($this->command)->getMethod('toRow')->invoke($this->command, $this->model);
    }
}
