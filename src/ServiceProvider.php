<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner;

use Psr\Container\ContainerInterface;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUtilities\Plugin\DefaultServiceProvider;
use function dirname;

/**
 * Class ServiceProvider
 * Registers the default request & view entries (from `DefaultServiceProvider`) plus the plugin's own services.
 * @package TheFrosty\WpUpgradeTaskRunner
 */
class ServiceProvider extends DefaultServiceProvider
{

    /**
     * Container ID of the current request.
     * @deprecated 3.0.0 Use `DefaultServiceProvider::REQUEST` (or `Request::class`).
     */
    public const string HTTP_FOUNDATION_REQUEST = self::REQUEST;
    public const string TASK_LOADER = 'upgrade.task_loader';
    public const string UPGRADE_PROVIDER = 'upgrade.provider';

    /**
     * Get the container entries to register.
     * @return array<string, mixed>
     */
    public function getDefinitions(): array
    {
        return [
            ...parent::getDefinitions(),
            self::TASK_LOADER => static fn(): TaskLoader => new TaskLoader(),
            self::UPGRADE_PROVIDER => static fn(ContainerInterface $container): Upgrade => new Upgrade($container),
        ];
    }

    /**
     * Directories the shared View loads templates from.
     * @return string[]
     */
    protected function getViewPaths(): array
    {
        return [dirname(__DIR__) . '/views/'];
    }
}
