<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Api;

use cli\progress\Bar;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskProgress;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskSchedule;
use WP_CLI\NoOp;
use function defined;
use function esc_attr;
use function function_exists;
use function WP_CLI\Utils\make_progress_bar;
use const WP_CLI;

/**
 * Class AbstractTaskRunner
 * @package TheFrosty\WpUpgradeTaskRunner\Api
 *
 * phpcs:disable SlevomatCodingStandard.Classes.SuperfluousAbstractClassNaming.SuperfluousPrefix
 */
abstract class AbstractTaskRunner implements TaskRunnerInterface
{

    /**
     * These constants are overridden by each task with a string. They're intentionally left untyped here: a typed
     * parent constant is a fatal error for any child that redeclares it untyped, which would break every existing
     * task class. Tasks can (and should) type theirs: `public const string DATE = '2026-12-06';`.
     */
    public const DATE = null;
    public const DESCRIPTION = null;
    public const TITLE = null;

    /**
     * Dispatch the migration task.
     *
     * @param UpgradeModel $model
     */
    abstract public function dispatch(UpgradeModel $model): void;

    /**
     * Trigger events when the task is complete.
     *
     * @param UpgradeModel $model
     * @return bool
     */
    public function complete(UpgradeModel $model): bool
    {
        $options = Option::getOptions();
        $options[Option::getOptionKey($model)] ??= [
            Option::SETTING_DATE => $this->getDate(),
            Option::SETTING_TASK_RUNNER => esc_attr(static::class),
            Option::SETTING_USER => $model->getUserId(),
        ];

        return Option::updateOption($options);
    }

    /**
     * Schedule a one off cron event for the task, unless it's already scheduled.
     * Since 3.0.2 the event runs on `TaskSchedule::HOOK` with scalar args (see `TaskSchedule`).
     *
     * @param string $class Unused since 3.0.2 (was the cron hook); kept for the interface.
     * @param UpgradeModel $model The task's model.
     *
     * phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     */
    public function scheduleEvent(string $class, UpgradeModel $model): void
    {
        TaskSchedule::schedule($model);
    }

    /**
     * Clear the task's scheduled cron event, in-case it isn't cleared automatically.
     *
     * @param string $class Unused since 3.0.2 (was the cron hook); kept for the interface.
     * @param UpgradeModel $model The task's model.
     */
    public function clearScheduledEvent(string $class, UpgradeModel $model): void
    {
        TaskSchedule::clear($model);
    }
    // phpcs:enable

    /**
     * Report a step of a running task. Shown live on the admin page (via the Heartbeat API) when the task was
     * started from there.
     * @param UpgradeModel $model The model passed to `dispatch()`.
     * @param string $message A short description of the current step.
     * @param int|null $percent Optional. Percent complete (0-100).
     */
    protected function reportProgress(UpgradeModel $model, string $message, ?int $percent = null): void
    {
        TaskProgress::update($model, $message, $percent);
    }

    /**
     * Create a new CLI Progress Bar.
     * @param string $message
     * @param int $count
     * @return Bar|NoOp|null
     */
    protected function makeProgressBar(string $message, int $count): Bar|NoOp|null
    {
        if (!defined('WP_CLI') || !WP_CLI || !function_exists('\WP_CLI\Utils\make_progress_bar')) {
            return null;
        }

        return make_progress_bar($message, $count);
    }

    /**
     * Get the current UTC date as an RFC 850 formatted string.
     *
     * @return string
     */
    private function getDate(): string
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'))->format(DateTimeInterface::RFC850);
    }
}
