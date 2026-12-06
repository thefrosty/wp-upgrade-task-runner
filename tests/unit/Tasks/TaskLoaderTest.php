<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner\Tasks;

use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use TheFrosty\Tests\WpUpgradeTaskRunner\WpUnitTestCase;
use TheFrosty\WpUpgradeTaskRunner\Api\AbstractTaskRunner;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Tasks\ExampleMigrationTask;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use function add_filter;
use function delete_option;
use function esc_attr;
use function has_action;
use function remove_all_actions;
use function remove_all_filters;

/**
 * Class TaskLoaderTest
 * @package TheFrosty\Tests\WpUpgradeTaskRunner\Tasks
 */
#[CoversClass(TaskLoader::class)]
class TaskLoaderTest extends WpUnitTestCase
{

    private TaskLoader $task_loader;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->task_loader = new TaskLoader();
        add_filter(TaskLoader::REGISTER_TASKS_TAG, static fn(array $tasks): array => [
            ...$tasks,
            new ExampleMigrationTask(),
            new stdClass(), // Not a TaskRunnerInterface: ignored.
            new class extends AbstractTaskRunner {
                // No DATE/TITLE/DESCRIPTION: an invalid model, ignored.
                public function dispatch(UpgradeModel $model): void
                {
                }
            },
        ]);
        $this->getReflection($this->task_loader)->getMethod('registerTasks')->invoke($this->task_loader);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        remove_all_filters(TaskLoader::REGISTER_TASKS_TAG);
        remove_all_actions(ExampleMigrationTask::class);
        delete_option(Upgrade::OPTION_NAME);
        parent::tearDown();
    }

    /**
     * Only TaskRunnerInterface objects are registered.
     */
    public function testRegisterTasks(): void
    {
        $this->assertCount(2, $this->task_loader);
    }

    /**
     * Invalid task runners don't become fields.
     */
    public function testRegisterFields(): void
    {
        $this->task_loader->registerFields();
        $fields = $this->task_loader->getFields();

        $this->assertCount(1, $fields);
        $this->assertInstanceOf(UpgradeModel::class, $fields[0]);
        $this->assertSame(ExampleMigrationTask::TITLE, $fields[0]->getTitle());
    }

    /**
     * Pending tasks get a cron listener; completed tasks don't.
     */
    public function testRegisterTasksListeners(): void
    {
        $method = $this->getReflection($this->task_loader)->getMethod('registerTasksListeners');
        $method->invoke($this->task_loader);
        $this->assertNotFalse(has_action(ExampleMigrationTask::class));

        remove_all_actions(ExampleMigrationTask::class);
        Option::updateOption([
            'example' => [
                Option::SETTING_DATE => 'now',
                Option::SETTING_TASK_RUNNER => esc_attr(ExampleMigrationTask::class),
                Option::SETTING_USER => 0,
            ],
        ]);
        $method->invoke($this->task_loader);
        $this->assertFalse(has_action(ExampleMigrationTask::class));
    }
}
