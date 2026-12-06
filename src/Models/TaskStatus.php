<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Models;

use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskProgress;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskSchedule;
use function __;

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

        return TaskSchedule::isScheduled($model) ? self::Scheduled : self::Pending;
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
}
