<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Tasks;

use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use function delete_transient;
use function get_transient;
use function is_array;
use function is_int;
use function max;
use function md5;
use function min;
use function set_transient;
use function time;
use const HOUR_IN_SECONDS;

/**
 * Tracks a task while its cron event is running, so the admin page can show its progress (via the Heartbeat API).
 * Stored in a transient that expires after an hour, in case a task dies without clearing it.
 * @package TheFrosty\WpUpgradeTaskRunner\Tasks
 */
final class TaskProgress
{

    public const string FIELD_MESSAGE = 'message';
    public const string FIELD_PERCENT = 'percent';
    public const string FIELD_STARTED = 'started';
    private const string TRANSIENT_PREFIX = 'wp_upgrade_task_runner_progress_';
    private const int EXPIRATION = HOUR_IN_SECONDS;
    private const int PERCENT_MIN = 0;
    private const int PERCENT_MAX = 100;

    /**
     * Mark a task as running.
     * @param UpgradeModel $model
     */
    public static function start(UpgradeModel $model): void
    {
        set_transient(
            self::getTransientName($model),
            [
                self::FIELD_MESSAGE => '',
                self::FIELD_PERCENT => null,
                self::FIELD_STARTED => time(),
            ],
            self::EXPIRATION
        );
    }

    /**
     * Update a running task's progress.
     * @param UpgradeModel $model
     * @param string $message A short description of the current step.
     * @param int|null $percent Optional. Percent complete (0-100).
     */
    public static function update(UpgradeModel $model, string $message, ?int $percent = null): void
    {
        $progress = self::get($model) ?? [self::FIELD_STARTED => time()];
        $progress[self::FIELD_MESSAGE] = $message;
        $progress[self::FIELD_PERCENT] = is_int($percent) ?
            max(self::PERCENT_MIN, min(self::PERCENT_MAX, $percent)) :
            null;
        set_transient(self::getTransientName($model), $progress, self::EXPIRATION);
    }

    /**
     * Get a running task's progress, or null when it isn't running.
     * @param UpgradeModel $model
     * @return array{message: string, percent: int|null, started: int}|null
     */
    public static function get(UpgradeModel $model): ?array
    {
        $progress = get_transient(self::getTransientName($model));

        return is_array($progress) ? $progress : null;
    }

    /**
     * Mark a task as no longer running.
     * @param UpgradeModel $model
     */
    public static function clear(UpgradeModel $model): void
    {
        delete_transient(self::getTransientName($model));
    }

    /**
     * Transient names are limited to 172 characters; the option key is a slugged class name, so hash it.
     * @param UpgradeModel $model
     * @return string
     */
    private static function getTransientName(UpgradeModel $model): string
    {
        return self::TRANSIENT_PREFIX . md5(Option::getOptionKey($model));
    }
}
