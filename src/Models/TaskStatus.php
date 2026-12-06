<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Models;

use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskProgress;
use function __;
use function _get_cron_array;
use function is_array;

/**
 * The status of a registered task.
 * @package TheFrosty\WpUpgradeTaskRunner\Models
 */
enum TaskStatus: string
{
    case Pending = 'pending';
    case Scheduled = 'scheduled';
    case Running = 'running';
    case Completed = 'completed';

    /**
     * Get the status of a task.
     * @param UpgradeModel $model
     * @return self
     */
    public static function fromModel(UpgradeModel $model): self
    {
        if (!empty(Option::getOptions()[Option::getOptionKey($model)])) {
            return self::Completed;
        }

        if (TaskProgress::get($model) !== null) {
            return self::Running;
        }

        return self::isScheduled($model->getTaskRunner()::class) ? self::Scheduled : self::Pending;
    }

    /**
     * Get the label shown for the status.
     * @return string
     */
    public function getLabel(): string
    {
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts -- PHPCompatibility 9.3 predates enums.
        return match ($this) {
            self::Pending => __('Pending', 'wp-upgrade-task-runner'),
            self::Scheduled => __('Scheduled…', 'wp-upgrade-task-runner'),
            self::Running => __('Running…', 'wp-upgrade-task-runner'),
            self::Completed => __('Completed', 'wp-upgrade-task-runner'),
        };
    }

    /**
     * Get the dashicon class(es) for the status.
     * @return string
     */
    public function getIcon(): string
    {
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts -- PHPCompatibility 9.3 predates enums.
        return match ($this) {
            self::Pending => 'dashicons-no',
            self::Scheduled => 'dashicons-clock',
            self::Running => 'dashicons-update spin',
            self::Completed => 'dashicons-yes',
        };
    }

    /**
     * Is a (single) cron event scheduled for the task runner's hook?
     * The hook is matched regardless of its args: the scheduled model carries the user ID of whoever ran it, so
     * `wp_next_scheduled($hook, [$model])` with a freshly loaded model would never match.
     * @param string $hook The task runner's class name.
     * @return bool
     */
    private static function isScheduled(string $hook): bool
    {
        $crons = _get_cron_array();
        if (!is_array($crons)) {
            return false;
        }

        foreach ($crons as $events) {
            if (isset($events[$hook])) {
                return true;
            }
        }

        return false;
    }
}
