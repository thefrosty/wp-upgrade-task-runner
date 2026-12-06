<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Cli;

use Psr\Container\ContainerInterface;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\ServiceProvider;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUtilities\Plugin\WpHooksInterface;
use WP_CLI;
use function absint;
use function count;
use function esc_html;
use function esc_html__;
use function is_string;
use function sanitize_title_with_dashes;
use function sprintf;
use function str_replace;
use function WP_CLI\Utils\get_flag_value;
use function WP_CLI\Utils\make_progress_bar;

/**
 * Class DispatchTasks
 *
 * @package TheFrosty\WpUpgradeTaskRunner\Cli
 */
class DispatchTasks implements WpHooksInterface
{

    public const string COMMAND = 'upgrade-task-runner';
    private const string FLAG_TASK = 'task';
    private const string FLAG_USER = 'user';

    /**
     * DispatchTasks constructor.
     *
     * @param ContainerInterface $container
     */
    public function __construct(private readonly ContainerInterface $container)
    {
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        WP_CLI::add_command(self::COMMAND, function (array $args, array $assoc_args): void {
            $this->dispatchTaskRunner($args, $assoc_args);
        });
    }

    /**
     * Dispatch all registered tasks (not already run).
     *
     * ## OPTIONS
     *
     * [--task=<class>]
     * : The fully qualified registered task to run.
     * ---
     *
     * [--user=<id>]
     * : The user ID to associate with running said task(s).
     * ---
     *
     * @param array $args
     * @param array $assoc_args
     *
     * phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     */
    private function dispatchTaskRunner(array $args, array $assoc_args): void
    {
        $task = get_flag_value($assoc_args, self::FLAG_TASK);
        $task = is_string($task) && $task !== '' ? $task : null;
        $options = Option::getOptions();
        $run = [];
        $task_loader = $this->container->get(ServiceProvider::TASK_LOADER);
        if (!$task_loader instanceof TaskLoader) {
            WP_CLI::error('Error, undefined TaskLoader.');
        }

        $task_loader->registerFields();
        $fields = $task_loader->getFields();
        if (empty($fields)) {
            WP_CLI::error('Error, no tasks registered, fields are empty.');
        }

        $progress = make_progress_bar(esc_html__('Running Tasks', 'wp-upgrade-task-runner'), count($fields));
        $task_key = $task !== null ? sanitize_title_with_dashes(str_replace('\\', '-', $task)) : null;

        foreach ($fields as $field) {
            $option_key = Option::getOptionKey($field);
            if (empty($options[$option_key]) && ($task_key === null || $option_key === $task_key)) {
                $field->setUserId(absint(get_flag_value($assoc_args, self::FLAG_USER, 0)));
                $field->getTaskRunner()->dispatch($field);
                $run[] = $field->getTaskRunner()::class;
            }
            $progress->tick();
        }

        $progress->finish();

        if (!empty($run)) {
            WP_CLI::success(sprintf(
                esc_html__('Completed %s tasks.', 'wp-upgrade-task-runner'),
                count($run)
            ));

            return;
        }

        if ($task !== null) {
            WP_CLI::line(sprintf('No task found for "%s".', esc_html($task)));

            return;
        }
        WP_CLI::line('No tasks run.');
    }
}
