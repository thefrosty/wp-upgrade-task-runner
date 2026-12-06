<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner;

use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;
use ReflectionObject;
use TheFrosty\WpUpgradeTaskRunner\ServiceProvider;
use TheFrosty\WpUtilities\Plugin\Plugin;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use WP_UnitTestCase;
use function array_merge;
use function dirname;

/**
 * Class WpUnitTestCase
 * @package TheFrosty\Tests\WpUpgradeTaskRunner
 */
class WpUnitTestCase extends WP_UnitTestCase
{

    public const string METHOD_ADD_FILTER = 'addFilter';
    protected const string PLUGIN_SLUG = 'upgrade-task-runner';

    protected ContainerInterface $container;

    protected Plugin $plugin;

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
        unset($this->container, $this->plugin);
        parent::tearDown();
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
