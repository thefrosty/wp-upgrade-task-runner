<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionObject;
use TheFrosty\WpUpgradeTaskRunner\ServiceProvider;
use TheFrosty\WpUtilities\Plugin\Plugin;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use function array_merge;
use function dirname;
use function function_exists;
use function set_current_screen;
use function uniqid;
use function wp_delete_user;
use function wp_insert_user;
use function wp_set_current_user;
use const ABSPATH;

/**
 * Class WpUnitTestCase
 * WordPress is loaded by the WP test suite bootstrap, but tests extend PHPUnit's TestCase: `WP_UnitTestCase`
 * doesn't support PHPUnit 10+. So there's no factory or per-test DB rollback; use `createUser()` and clean up
 * anything else a test writes.
 * @package TheFrosty\Tests\WpUpgradeTaskRunner
 */
class WpUnitTestCase extends TestCase
{

    public const string METHOD_ADD_FILTER = 'addFilter';
    protected const string PLUGIN_SLUG = 'upgrade-task-runner';

    protected ContainerInterface $container;

    protected Plugin $plugin;

    /**
     * Users created by `createUser()`, deleted on tear down.
     * @var int[]
     */
    private array $user_ids = [];

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        // Set the filename to the root of the plugin (not the test plugin (so we have asset access without mocks).
        $filename = dirname(__DIR__, 2) . '/upgrade-task-runner.php';
        $this->plugin = PluginFactory::create(self::PLUGIN_SLUG, $filename);
        $container = $this->plugin->getContainer();
        self::assertInstanceOf(ContainerInterface::class, $container);
        if (!$container->has(ServiceProvider::TASK_LOADER)) {
            $this->plugin->addServiceProvider(new ServiceProvider());
        }
        $this->container = $container;
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        wp_set_current_user(0);
        set_current_screen('front');
        if (!function_exists('wp_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        foreach ($this->user_ids as $user_id) {
            wp_delete_user($user_id);
        }
        unset($this->container, $this->plugin);
        parent::tearDown();
    }

    /**
     * Create a user with a role; it's deleted on tear down.
     * @param string $role
     * @return int The user ID.
     */
    protected function createUser(string $role): int
    {
        $login = uniqid($role . '_', false);
        $user_id = wp_insert_user([
            'role' => $role,
            'user_email' => $login . '@example.org',
            'user_login' => $login,
            'user_pass' => uniqid('', true),
        ]);
        self::assertIsInt($user_id);
        $this->user_ids[] = $user_id;

        return $user_id;
    }

    /**
     * Gets an instance of the \ReflectionObject.
     * @param object $argument
     * @return ReflectionObject
     */
    protected function getReflection(object $argument): ReflectionObject
    {
        static $reflector = [];

        return $reflector[$argument::class] ??= new ReflectionObject($argument);
    }

    /**
     * Mock `$className`.
     * @param class-string $className
     * @param array|null $constructorArgs
     * @param string[]|null $setMethods
     * @return MockObject
     */
    protected function getMockProvider(
        string $className,
        ?array $constructorArgs = null,
        ?array $setMethods = null
    ): MockObject {
        $mockBuilder = $this->getMockBuilder($className);
        if ($constructorArgs) {
            $mockBuilder->setConstructorArgs($constructorArgs);
        }

        return $mockBuilder->onlyMethods(array_merge([self::METHOD_ADD_FILTER], $setMethods ?? []))->getMock();
    }
}
