<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner;

use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\ServiceProvider;
use TheFrosty\WpUpgradeTaskRunner\Tasks\ExampleMigrationTask;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use TheFrosty\WpUpgradeTaskRunner\Upgrade\DbUpgrade;
use function add_action;
use function add_filter;
use function delete_option;
use function remove_all_actions;
use function remove_all_filters;

/**
 * Class UpgradeTest
 * @package TheFrosty\Tests\WpUpgradeTaskRunner
 */
#[CoversClass(Upgrade::class)]
class UpgradeTest extends WpUnitTestCase
{

    private Upgrade $upgrade;

    private int $admin_user_id;

    private int $author_user_id;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->upgrade = new Upgrade($this->container);
        $this->upgrade->setPlugin($this->plugin);
        $this->admin_user_id = $this->createUser('administrator');
        $this->author_user_id = $this->createUser('author');
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        unset($this->upgrade);
        parent::tearDown();
    }

    /**
     * Test Construct
     */
    public function testConstruct(): void
    {
        $this->assertInstanceOf(Upgrade::class, $this->upgrade);
    }

    /**
     * Test class constants.
     */
    public function testConstants(): void
    {
        $constants = $this->getReflection($this->upgrade)->getConstants();

        $this->assertNotEmpty($constants, \sprintf('No constants found in %s', Upgrade::class));
        $this->assertArrayHasKey(
            'AJAX_ACTION',
            $constants,
            \sprintf('AJAX_ACTION constant not found in %s', Upgrade::class)
        );
        $this->assertArrayHasKey(
            'UPGRADES_LIST_TABLE_ACTION',
            $constants,
            \sprintf('UPGRADES_LIST_TABLE_ACTION constant not found in %s', Upgrade::class)
        );
        $this->assertArrayHasKey(
            'MENU_SLUG',
            $constants,
            \sprintf('MENU_SLUG constant not found in %s', Upgrade::class)
        );
    }

    /**
     * Test addHooks().
     */
    public function testAddHooks(): void
    {
        $this->assertTrue(\method_exists($this->upgrade, 'addHooks'));
        $provider = $this->getMockProvider(Upgrade::class, [$this->container]);
        $provider->expects($this->exactly(3))
                 ->method(self::METHOD_ADD_FILTER)
                 ->willReturn(true);
        /** @var Upgrade $provider */
        $provider->addHooks();
    }

    /**
     * Test addDashboardPage() is available.
     */
    public function testAddDashboardPage(): void
    {
        \wp_set_current_user($this->admin_user_id);
        $GLOBALS['hook_suffix'] = $this->getSettingsPage($this->upgrade);
        \set_current_screen($this->getSettingsPage($this->upgrade));
        $this->assertTrue(\method_exists($this->upgrade, 'addDashboardPage'));
        $addDashboardPage = $this->getReflection($this->upgrade)->getMethod('addDashboardPage');
        $addDashboardPage->invoke($this->upgrade);

        $page_url = \menu_page_url($this->upgrade::MENU_SLUG, false);
        $this->assertNotEmpty($page_url, 'No dashboard page found');
    }

    /**
     * Test addDashboardPage() when the current user is an admin.
     */
    public function testAddDashboardPageWithAdmin(): void
    {
        \wp_set_current_user($this->admin_user_id);
        $this->assertTrue(\method_exists($this->upgrade, 'addDashboardPage'));
        $addDashboardPage = $this->getReflection($this->upgrade)->getMethod('addDashboardPage');
        $addDashboardPage->invoke($this->upgrade);

        $settingsPage = $this->getReflection($this->upgrade)->getProperty('settings_page');
        $this->assertTrue(
            \is_string($settingsPage->getValue($this->upgrade)),
            'An admin should have access to view the settings page'
        );
    }

    /**
     * Test addDashboardPage() when the current user is a non-admin.
     */
    public function testAddDashboardPageWithNonAdmin(): void
    {
        \wp_set_current_user($this->author_user_id);
        $GLOBALS['hook_suffix'] = $this->getSettingsPage($this->upgrade);
        \set_current_screen($this->getSettingsPage($this->upgrade));
        $this->assertTrue(\method_exists($this->upgrade, 'addDashboardPage'));
        $addDashboardPage = $this->getReflection($this->upgrade)->getMethod('addDashboardPage');
        $addDashboardPage->invoke($this->upgrade);

        $settingsPage = $this->getReflection($this->upgrade)->getProperty('settings_page');
        $this->assertNull(
            $settingsPage->getValue($this->upgrade),
            'An author doesn\'t have access to view the settings page'
        );
    }

    /**
     * Test enqueueScripts()
     */
    public function testEnqueueScripts(): void
    {
        \wp_set_current_user($this->admin_user_id);
        $GLOBALS['hook_suffix'] = $this->getSettingsPage($this->upgrade);
        \set_current_screen($this->getSettingsPage($this->upgrade));
        $this->assertTrue(\method_exists($this->upgrade, 'enqueueScripts'));

        \do_action('admin_enqueue_scripts', $this->getSettingsPage($this->upgrade));
        $addDashboardPage = $this->getReflection($this->upgrade)->getMethod('addDashboardPage');
        $addDashboardPage->invoke($this->upgrade);

        $enqueueScripts = $this->getReflection($this->upgrade)->getMethod('enqueueScripts');
        $enqueueScripts->invoke($this->upgrade, $this->getSettingsPage($this->upgrade));

        $this->markTestIncomplete('This test has not been fixed yet.');
        $this->assertTrue(
            \wp_script_is('upgrade-task-runner', 'registered'),
            'Upgrade Task Runner JS not registered'
        );
        $this->assertTrue(
            \wp_style_is('upgrade-task-runner', 'registered'),
            'Upgrade Task Runner CSS not registered'
        );
    }

    /**
     * With a single registered task, `TAG_SETTINGS_PAGE_LOADED` listeners still get an array of models.
     * `do_action()` would unwrap an array holding exactly one object, so `DbUpgrade::maybeRunUpgrade(array)` threw a
     * TypeError (#107).
     */
    public function testSettingsPageLoadedWithOneTask(): void
    {
        $task_loader = $this->container->get(ServiceProvider::TASK_LOADER);
        $this->assertInstanceOf(TaskLoader::class, $task_loader);
        add_filter(TaskLoader::REGISTER_TASKS_TAG, static fn(array $tasks): array => [
            ...$tasks,
            new ExampleMigrationTask(),
        ]);
        $this->getReflection($task_loader)->getMethod('registerTasks')->invoke($task_loader);
        $task_loader->registerFields();
        $this->assertCount(1, $task_loader->getFields());

        $received = null;
        add_action(
            Upgrade::TAG_SETTINGS_PAGE_LOADED,
            static function (mixed $models) use (&$received): void {
                $received = $models;
            }
        );
        (new DbUpgrade())->addHooks();
        $this->upgrade->setRequest(new Request());

        try {
            $this->getReflection($this->upgrade)->getMethod('maybeExecute')->invoke($this->upgrade);
        } finally {
            remove_all_actions(Upgrade::TAG_SETTINGS_PAGE_LOADED);
            remove_all_actions(Upgrade::UPGRADES_LIST_TABLE_ACTION);
            remove_all_filters(TaskLoader::REGISTER_TASKS_TAG);
            delete_option(Upgrade::OPTION_NAME . '_version');
        }

        $this->assertIsArray($received);
        $this->assertCount(1, $received);
        $this->assertContainsOnlyInstancesOf(UpgradeModel::class, $received);
    }

    /**
     * Get the Settings Page string value.
     * @param Upgrade $upgrade
     * @return string
     * @throws \ReflectionException
     */
    private function getSettingsPage(Upgrade $upgrade): string
    {
        static $value;
        $this->assertTrue(\property_exists($this->upgrade, 'settings_page'));

        if (empty($value)) {
            $settings_page = $this->getReflection($upgrade)->getProperty('settings_page');
            $value = $settings_page->getValue($upgrade) ?? 'dashboard_page_upgrade-task-runner';
        }

        return \strval($value);
    }
}
