<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner;

use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use function get_option;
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
