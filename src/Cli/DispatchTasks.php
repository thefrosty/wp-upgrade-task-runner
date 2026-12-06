<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Cli;

use TheFrosty\WpUpgradeTaskRunner\ServiceProvider;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use WP_CLI;

/**
 * Class DispatchTasks
 * Registers the `wp upgrade-task-runner` command (`run` & `list` subcommands).
 *
 * @package TheFrosty\WpUpgradeTaskRunner\Cli
 */
class DispatchTasks extends AbstractContainerProvider
{

    public const string COMMAND = 'upgrade-task-runner';

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $task_loader = $this->getContainer()?->get(ServiceProvider::TASK_LOADER);
        if (!$task_loader instanceof TaskLoader) {
            return;
        }

        WP_CLI::add_command(self::COMMAND, new TaskCommand($task_loader));
    }
}
