<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner\Upgrade;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\Tests\WpUpgradeTaskRunner\WpUnitTestCase;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\ServiceProvider;
use TheFrosty\WpUpgradeTaskRunner\Tasks\ExampleMigrationTask;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use TheFrosty\WpUpgradeTaskRunner\Upgrade\WeeklyCleanup;
use function add_action;
use function add_filter;
use function delete_option;
use function delete_transient;
use function get_transient;
use function remove_all_actions;
use function remove_all_filters;
use function wp_set_current_user;

/**
 * Class WeeklyCleanupTest
 * @package TheFrosty\Tests\WpUpgradeTaskRunner\Upgrade
 */
#[CoversClass(WeeklyCleanup::class)]
#[CoversClass(Option::class)]
class WeeklyCleanupTest extends WpUnitTestCase
{

    private const string REMOVED_TASK_KEY = 'project-tasks-removedtask';
    private const array COMPLETED = [
        Option::SETTING_DATE => 'Sunday, 06-Dec-26 20:00:00 UTC',
        Option::SETTING_TASK_RUNNER => 'Project\Tasks\RemovedTask',
        Option::SETTING_USER => 0,
    ];

    private WeeklyCleanup $cleanup;

    private TaskLoader $task_loader;

    private string $registered_key;

    /**
     * Set up: the example task is registered & completed, plus a completed task that's no longer registered.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->cleanup = new WeeklyCleanup($this->container);
        $task_loader = $this->container->get(ServiceProvider::TASK_LOADER);
        self::assertInstanceOf(TaskLoader::class, $task_loader);
        add_filter(TaskLoader::REGISTER_TASKS_TAG, static fn(array $tasks): array => [
            ...$tasks,
            new ExampleMigrationTask(),
        ]);
        $this->getReflection($task_loader)->getMethod('registerTasks')->invoke($task_loader);
        $task_loader->registerFields();
        $this->task_loader = $task_loader;
        $this->registered_key = Option::getOptionKey($task_loader->getFields()[0]);
        Option::updateOption([
            $this->registered_key => self::COMPLETED,
            self::REMOVED_TASK_KEY => self::COMPLETED,
        ]);
        wp_set_current_user($this->createUser('administrator'));
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        remove_all_filters(TaskLoader::REGISTER_TASKS_TAG);
        remove_all_filters(WeeklyCleanup::TAG_ENABLED);
        remove_all_actions(WeeklyCleanup::TAG_ARCHIVED);
        delete_transient(WeeklyCleanup::TRANSIENT);
        delete_option(Upgrade::OPTION_NAME);
        delete_option(Option::OPTION_LEGACY);
        parent::tearDown();
    }

    /**
     * Unregistered tasks are moved to the legacy option, the weekly transient is set and the action fires.
     */
    public function testArchivesUnregisteredTasks(): void
    {
        $fired = [];
        add_action(WeeklyCleanup::TAG_ARCHIVED, static function (array $keys) use (&$fired): void {
            $fired = $keys;
        });

        $this->cleanup();

        $this->assertSame([$this->registered_key => self::COMPLETED], Option::getOptions());
        $this->assertSame([self::REMOVED_TASK_KEY => self::COMPLETED], Option::getLegacyOptions());
        $this->assertSame([self::REMOVED_TASK_KEY], $fired);
        $this->assertNotFalse(get_transient(WeeklyCleanup::TRANSIENT));
    }

    /**
     * Nothing runs again until the transient expires.
     */
    public function testRunsOnceAWeek(): void
    {
        $this->cleanup();
        Option::updateOption([...Option::getOptions(), self::REMOVED_TASK_KEY => self::COMPLETED]);
        $this->cleanup();

        $this->assertArrayHasKey(self::REMOVED_TASK_KEY, Option::getOptions());
    }

    /**
     * The cleanup can be turned off with a filter.
     */
    public function testDisabled(): void
    {
        add_filter(WeeklyCleanup::TAG_ENABLED, '__return_false');
        $this->cleanup();

        $this->assertArrayHasKey(self::REMOVED_TASK_KEY, Option::getOptions());
        $this->assertFalse(get_transient(WeeklyCleanup::TRANSIENT));
    }

    /**
     * Users who can't run tasks don't trigger it.
     */
    public function testRequiresCapability(): void
    {
        wp_set_current_user($this->createUser('subscriber'));
        $this->cleanup();

        $this->assertArrayHasKey(self::REMOVED_TASK_KEY, Option::getOptions());
    }

    /**
     * With no registered tasks (e.g. not loaded for this request), nothing is archived.
     */
    public function testNoRegisteredTasks(): void
    {
        $this->assertSame([], Option::archiveUnregistered([]));
        $this->assertCount(2, Option::getOptions());

        remove_all_filters(TaskLoader::REGISTER_TASKS_TAG);
        $this->getReflection($this->task_loader)->getMethod('registerTasks')->invoke($this->task_loader);
        $this->task_loader->registerFields();
        $this->cleanup();

        $this->assertCount(2, Option::getOptions());
        $this->assertFalse(get_transient(WeeklyCleanup::TRANSIENT));
    }

    /**
     * Call the (protected) `admin_init` callback.
     */
    private function cleanup(): void
    {
        $this->getReflection($this->cleanup)->getMethod('maybeCleanup')->invoke($this->cleanup);
    }
}
