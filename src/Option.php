<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner;

use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use function array_any;
use function array_diff_key;
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_replace;
use function get_option;
use function is_array;
use function sanitize_title_with_dashes;
use function str_replace;
use function update_option;

/**
 * Class Option
 * @package TheFrosty\WpUpgradeTaskRunner
 */
class Option
{

    public const string SETTING_DATE = 'date';
    public const string SETTING_TASK_RUNNER = 'task_runner';
    public const string SETTING_USER = 'user';
    public const string OPTION_LEGACY = '_wp_upgrade_task_runner_legacy';
    private const string OPTION_VERSION = Upgrade::OPTION_NAME . '_version';

    /**
     * Get the options.
     * @return array<string, array{date: string, task_runner: string, user: int}|string>
     */
    public static function getOptions(): array
    {
        return (array)get_option(Upgrade::OPTION_NAME, []);
    }

    /**
     * Update the options.
     * @param array $options
     * @return bool
     */
    public static function updateOption(array $options): bool
    {
        return update_option(Upgrade::OPTION_NAME, $options, true);
    }

    /**
     * Get the option key.
     * @param UpgradeModel $model
     * @return string
     */
    public static function getOptionKey(UpgradeModel $model): string
    {
        return sanitize_title_with_dashes(str_replace('\\', '-', $model->getTaskRunner()::class));
    }

    /**
     * Move completed tasks that are no longer registered from the options to the legacy option (for safe keeping),
     * so they stop counting against the pending task count. Does nothing when no tasks are registered, since that
     * usually means they weren't loaded for this request rather than that they were all removed, or while v1
     * entries still need `DbUpgrade`.
     * @param UpgradeModel[] $models The registered task models.
     * @return string[] The option keys of the archived tasks.
     */
    public static function archiveUnregistered(array $models): array
    {
        // v1 entries are keyed by title, so none match a registered key: archiving them before `DbUpgrade` converts
        // them would make those (completed) tasks pending again.
        if (empty($models) || self::hasV1Entries()) {
            return [];
        }

        $registered = array_map(self::getOptionKey(...), $models);
        $options = self::getOptions();
        $archived = array_diff_key($options, array_flip($registered));
        if ($archived === []) {
            return [];
        }

        self::updateOption(array_intersect_key($options, array_flip($registered)));
        update_option(self::OPTION_LEGACY, array_replace(self::getLegacyOptions(), $archived), false);

        return array_map(static fn(int|string $key): string => (string)$key, array_keys($archived));
    }

    /**
     * Get the archived (legacy) task options.
     * @return array
     */
    public static function getLegacyOptions(): array
    {
        return (array)get_option(self::OPTION_LEGACY, []);
    }

    /**
     * Does the option still hold v1 entries? v1 saved `sanitize_title($title) => 'date string'`; v2 saves
     * `{task class slug} => [date, task_runner, user]` (see `AbstractTaskRunner::complete()`).
     * @return bool
     */
    public static function hasV1Entries(): bool
    {
        return array_any(self::getOptions(), static fn(mixed $value): bool => !is_array($value));
    }

    /**
     * Get the DB version.
     * @return string
     */
    public static function getVersion(): string
    {
        return (string)get_option(self::OPTION_VERSION, '');
    }

    /**
     * Set the DB version.
     * @param string $version
     * @return bool
     */
    public static function setVersion(string $version): bool
    {
        return update_option(self::OPTION_VERSION, $version, false);
    }
}
