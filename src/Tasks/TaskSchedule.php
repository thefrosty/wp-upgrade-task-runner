<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Tasks;

use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use function _get_cron_array;
use function is_array;
use function time;
use function wp_get_scheduled_event;
use function wp_schedule_single_event;
use function wp_unschedule_event;

/**
 * Schedules tasks as one-off cron events.
 *
 * Every task runs through one hook, `HOOK`, with scalar args: the task's option key and the ID of the user who ran
 * it. Cron args are serialized into the `cron` option, so they can't hold the task itself: an anonymous task class
 * can't be serialized at all (#110), and a named one would be stored, and unserialized on every cron run, whole.
 * `TaskLoader` looks the task up by its key when the event runs.
 * @package TheFrosty\WpUpgradeTaskRunner\Tasks
 */
final class TaskSchedule
{

    public const string HOOK = 'wp_upgrade_task_runner/run_task';
    private const int ARG_KEY = 0;
    private const int ARG_USER_ID = 1;

    /**
     * Schedule a task to run now (on the next cron run), unless it's already scheduled.
     * @param UpgradeModel $model
     * @return bool Whether an event was scheduled.
     */
    public static function schedule(UpgradeModel $model): bool
    {
        if (self::isScheduled($model)) {
            return false;
        }

        return wp_schedule_single_event(time(), self::HOOK, self::getArgs($model)) === true;
    }

    /**
     * Unschedule a task's pending event(s), whichever user scheduled them.
     * @param UpgradeModel $model
     */
    public static function clear(UpgradeModel $model): void
    {
        $key = Option::getOptionKey($model);
        foreach (self::getCrons() as $timestamp => $hooks) {
            foreach ($hooks[self::HOOK] ?? [] as $event) {
                $args = $event['args'] ?? [];
                if (($args[self::ARG_KEY] ?? null) === $key) {
                    wp_unschedule_event($timestamp, self::HOOK, $args);
                }
            }
        }
    }

    /**
     * Is the task scheduled? Also matches an event scheduled by 3.0.x (hooked to the task class, with the model as
     * its arg) that hasn't run yet.
     * @param UpgradeModel $model
     * @return bool
     */
    public static function isScheduled(UpgradeModel $model): bool
    {
        $key = Option::getOptionKey($model);
        $legacy_hook = $model->getTaskRunner()::class;
        foreach (self::getCrons() as $hooks) {
            if (isset($hooks[$legacy_hook])) {
                return true;
            }
            foreach ($hooks[self::HOOK] ?? [] as $event) {
                if (($event['args'][self::ARG_KEY] ?? null) === $key) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Get the task's scheduled event (as scheduled by the model's user), or false.
     * @param UpgradeModel $model
     * @return object|false
     */
    public static function getEvent(UpgradeModel $model): object|false
    {
        return wp_get_scheduled_event(self::HOOK, self::getArgs($model));
    }

    /**
     * The cron args for a task.
     * @param UpgradeModel $model
     * @return array{0: string, 1: int}
     */
    public static function getArgs(UpgradeModel $model): array
    {
        return [
            self::ARG_KEY => Option::getOptionKey($model),
            self::ARG_USER_ID => $model->getUserId(),
        ];
    }

    /**
     * The cron array: timestamp => hook => event hash => event.
     * @return array<int, array<string, array<string, array{args?: array}>>>
     */
    private static function getCrons(): array
    {
        $crons = _get_cron_array();

        return is_array($crons) ? $crons : [];
    }
}
