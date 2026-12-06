<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Models;

use TheFrosty\WpUpgradeTaskRunner\Option;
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

        return self::isScheduled($model->getTaskRunner()::class) ? self::Scheduled : self::Pending;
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
