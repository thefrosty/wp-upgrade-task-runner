<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\WpUpgradeTaskRunner\Heartbeat;
use TheFrosty\WpUpgradeTaskRunner\Models\TaskStatus;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\ServiceProvider;
use TheFrosty\WpUpgradeTaskRunner\Tasks\ExampleMigrationTask;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskProgress;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use function add_filter;
use function array_keys;
use function delete_option;
use function remove_all_filters;
use function wp_set_current_user;

/**
 * Class HeartbeatTest
 * @package TheFrosty\Tests\WpUpgradeTaskRunner
 */
#[CoversClass(Heartbeat::class)]
class HeartbeatTest extends WpUnitTestCase
{

    private const array RESPONSE = ['other' => 'data'];

    private Heartbeat $heartbeat;

    private UpgradeModel $model;

    private string $key;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->heartbeat = new Heartbeat($this->container);
        $task_loader = $this->container->get(ServiceProvider::TASK_LOADER);
        self::assertInstanceOf(TaskLoader::class, $task_loader);
        add_filter(TaskLoader::REGISTER_TASKS_TAG, static fn(array $tasks): array => [
            ...$tasks,
            new ExampleMigrationTask(),
        ]);
        $this->getReflection($task_loader)->getMethod('registerTasks')->invoke($task_loader);
        $task_loader->registerFields();
        $this->model = $task_loader->getFields()[0];
        $this->key = Option::getOptionKey($this->model);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        TaskProgress::clear($this->model);
        remove_all_filters(TaskLoader::REGISTER_TASKS_TAG);
        delete_option(Upgrade::OPTION_NAME);
        parent::tearDown();
    }

    /**
     * Requests that don't watch any tasks are passed through.
     */
    public function testNoWatchedTasks(): void
    {
        wp_set_current_user($this->createUser('administrator'));

        $this->assertSame(self::RESPONSE, $this->receive([]));
        $this->assertSame(self::RESPONSE, $this->receive([Heartbeat::DATA_KEY => []]));
        $this->assertSame(self::RESPONSE, $this->receive([Heartbeat::DATA_KEY => 'not-an-array']));
    }

    /**
     * Users who can't view the settings page get nothing.
     */
    public function testRequiresCapability(): void
    {
        wp_set_current_user($this->createUser('subscriber'));

        $this->assertSame(self::RESPONSE, $this->receive([Heartbeat::DATA_KEY => [$this->key]]));
    }

    /**
     * Watched tasks get their state; unknown keys are ignored.
     */
    public function testWatchedTaskState(): void
    {
        wp_set_current_user($this->createUser('administrator'));
        TaskProgress::start($this->model);
        TaskProgress::update($this->model, 'Step 2 of 5', 20);

        $response = $this->receive([Heartbeat::DATA_KEY => [$this->key, 'unknown-task', 123]]);

        $this->assertSame('data', $response['other']);
        $this->assertSame([$this->key], array_keys($response[Heartbeat::DATA_KEY]));
        $state = $response[Heartbeat::DATA_KEY][$this->key];
        $this->assertSame(TaskStatus::Running->value, $state[Heartbeat::FIELD_STATUS]);
        $this->assertSame(TaskStatus::Running->getIcon(), $state[Heartbeat::FIELD_ICON]);
        $this->assertSame('Step 2 of 5', $state[Heartbeat::FIELD_MESSAGE]);
        $this->assertSame(20, $state[Heartbeat::FIELD_PERCENT]);
    }

    /**
     * A completed task has no progress.
     */
    public function testCompletedTaskState(): void
    {
        Option::updateOption([
            $this->key => [
                Option::SETTING_DATE => 'now',
                Option::SETTING_TASK_RUNNER => ExampleMigrationTask::class,
                Option::SETTING_USER => 0,
            ],
        ]);
        $state = Heartbeat::getState($this->model);

        $this->assertSame(TaskStatus::Completed->value, $state[Heartbeat::FIELD_STATUS]);
        $this->assertSame('', $state[Heartbeat::FIELD_MESSAGE]);
        $this->assertNull($state[Heartbeat::FIELD_PERCENT]);
    }

    /**
     * Call the (protected) `heartbeat_received` callback.
     * @param array $data
     * @return array
     */
    private function receive(array $data): array
    {
        return $this->getReflection($this->heartbeat)
            ->getMethod('heartbeatReceived')
            ->invoke($this->heartbeat, self::RESPONSE, $data);
    }
}
