<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Cli;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use TheFrosty\WpUpgradeTaskRunner\Models\TaskStatus;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use Throwable;
use WP_CLI;
use WP_CLI\Fetchers\User as UserFetcher;
use WP_User;
use function absint;
use function array_filter;
use function array_map;
use function array_values;
use function count;
use function esc_html__;
use function get_user_by;
use function is_array;
use function is_int;
use function is_string;
use function sanitize_title_with_dashes;
use function sprintf;
use function str_replace;
use function trim;
use function WP_CLI\Utils\format_items;
use function WP_CLI\Utils\get_flag_value;
use function WP_CLI\Utils\make_progress_bar;

/**
 * Run and list the registered upgrade tasks.
 *
 * ## EXAMPLES
 *
 *     # List every registered task and its status.
 *     $ wp upgrade-task-runner list
 *
 *     # Run all pending tasks.
 *     $ wp upgrade-task-runner run
 *
 * @package TheFrosty\WpUpgradeTaskRunner\Cli
 */
final class TaskCommand
{

    public const string FIELD_TITLE = 'title';
    public const string FIELD_DATE = 'date';
    public const string FIELD_TASK = 'task';
    public const string FIELD_STATUS = 'status';
    public const string FIELD_COMPLETED = 'completed';
    public const string FIELD_USER = 'user';
    public const array DEFAULT_FIELDS = [
        self::FIELD_TITLE,
        self::FIELD_DATE,
        self::FIELD_TASK,
        self::FIELD_STATUS,
        self::FIELD_COMPLETED,
        self::FIELD_USER,
    ];
    private const string CONFIG_USER = 'user';
    private const string DATE_FORMAT = 'Y-m-d';
    private const string FLAG_FIELDS = 'fields';
    private const string FLAG_FORMAT = 'format';
    private const string FLAG_STATUS = 'status';
    private const string FLAG_TASK = 'task';
    private const string FORMAT_TABLE = 'table';
    private const string NOT_AVAILABLE = '';

    /**
     * TaskCommand constructor.
     * @param TaskLoader $task_loader
     */
    public function __construct(private readonly TaskLoader $task_loader)
    {
    }

    /**
     * Run all registered tasks that haven't run yet.
     *
     * ## OPTIONS
     *
     * [--task=<class>]
     * : Only run this registered task (its fully qualified class name).
     *   Omit the option to run all pending tasks. An empty value is an error.
     *
     * The task(s) are saved as run by the user passed with WP-CLI's global `--user=<id|login|email>`, or by no user
     * (`0`) without it.
     *
     * ## EXAMPLES
     *
     *     # Run all pending tasks.
     *     $ wp upgrade-task-runner run
     *
     *     # Run one task, as user 1 (WP-CLI's global `--user`).
     *     $ wp upgrade-task-runner run --task='Project\Tasks\SomeTask' --user=1
     *
     * @param array $args Positional arguments (unused).
     * @param array $assoc_args Associative arguments.
     *
     * phpcs:disable SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter
     */
    public function run(array $args, array $assoc_args): void
    {
        $task = get_flag_value($assoc_args, self::FLAG_TASK);
        $task = is_string($task) ? trim($task) : $task;

        // An empty shell variable in --task="$TASK" must not select every pending migration.
        if ($task !== null && (!is_string($task) || $task === '')) {
            WP_CLI::error('Provide a task class with --task or omit the option to run all pending tasks.');

            return;
        }
        $task_key = $task !== null ? sanitize_title_with_dashes(str_replace('\\', '-', $task)) : null;
        $fields = $this->getFields();
        $user_id = $this->getUserId();
        $run = [];

        $progress = make_progress_bar(esc_html__('Running Tasks', 'wp-upgrade-task-runner'), count($fields));
        foreach ($fields as $field) {
            $option_key = Option::getOptionKey($field);
            if (empty(Option::getOptions()[$option_key]) && ($task_key === null || $option_key === $task_key)) {
                $field->setUserId($user_id);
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
            WP_CLI::line(sprintf('No pending task found for "%s".', $task));

            return;
        }
        WP_CLI::line('No tasks run.');
    }

    /**
     * List the registered tasks and their status.
     *
     * ## OPTIONS
     *
     * [--status=<status>]
     * : Only list tasks with this status.
     * ---
     * options:
     *   - pending
     *   - scheduled
     *   - completed
     * ---
     *
     * [--fields=<fields>]
     * : Comma-separated list of fields to show. Defaults to all fields.
     *
     * [--format=<format>]
     * : Render output in a particular format.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     *   - yaml
     *   - count
     * ---
     *
     * ## AVAILABLE FIELDS
     *
     * * title
     * * date
     * * task
     * * status
     * * completed
     * * user
     *
     * ## EXAMPLES
     *
     *     # List every registered task.
     *     $ wp upgrade-task-runner list
     *
     *     # List the pending tasks' class names.
     *     $ wp upgrade-task-runner list --status=pending --fields=task --format=csv
     *
     * @subcommand list
     * @param array $args Positional arguments (unused).
     * @param array $assoc_args Associative arguments.
     */
    public function listTasks(array $args, array $assoc_args): void
    {
        $status = TaskStatus::tryFrom((string)get_flag_value($assoc_args, self::FLAG_STATUS, ''));
        $items = array_map($this->toRow(...), $this->getFields());
        if ($status instanceof TaskStatus) {
            $items = array_values(
                array_filter($items, static fn(array $item): bool => $item[self::FIELD_STATUS] === $status->value)
            );
        }

        format_items(
            (string)get_flag_value($assoc_args, self::FLAG_FORMAT, self::FORMAT_TABLE),
            $items,
            get_flag_value($assoc_args, self::FLAG_FIELDS, self::DEFAULT_FIELDS)
        );
    }

    /**
     * The ID of the user passed with WP-CLI's global `--user=<id|login|email>`, or `0` when it isn't passed.
     * CLI requests have no logged-in user, so the global option is read explicitly rather than relying on the
     * current user; WP-CLI has already rejected a `--user` that matches no user before the command runs.
     * @return int
     */
    private function getUserId(): int
    {
        // Every global is in WP-CLI's config (`null` when not passed), so this doesn't warn "Unknown config option".
        $user = WP_CLI::get_config(self::CONFIG_USER);
        if (!is_string($user) && !is_int($user)) {
            return 0;
        }

        $user = new UserFetcher()->get($user);

        return $user instanceof WP_User ? $user->ID : 0;
    }

    /**
     * Get the registered task fields, exiting with an error when there are none.
     * @return UpgradeModel[]
     */
    private function getFields(): array
    {
        $this->task_loader->registerFields();
        $fields = $this->task_loader->getFields();
        if (empty($fields)) {
            WP_CLI::error('No tasks registered.');
        }

        return $fields;
    }

    /**
     * Build a `list` row for a task.
     * @param UpgradeModel $model
     * @return array<string, string>
     */
    private function toRow(UpgradeModel $model): array
    {
        $option = Option::getOptions()[Option::getOptionKey($model)] ?? null;

        return [
            self::FIELD_TITLE => $model->getTitle(),
            self::FIELD_DATE => $model->getDate()->format(self::DATE_FORMAT),
            self::FIELD_TASK => $model->getTaskRunner()::class,
            self::FIELD_STATUS => TaskStatus::fromModel($model)->value,
            self::FIELD_COMPLETED => $this->getCompletedDate($option),
            self::FIELD_USER => $this->getCompletedUser($option),
        ];
    }

    /**
     * Get the completed date (ISO 8601, UTC) from the saved option. Legacy (v1) options saved only the date string.
     * @param array|string|null $option
     * @return string
     */
    private function getCompletedDate(array|string|null $option): string
    {
        $date = is_array($option) ? ($option[Option::SETTING_DATE] ?? null) : $option;
        if (!is_string($date) || $date === '') {
            return self::NOT_AVAILABLE;
        }

        try {
            return new DateTimeImmutable($date, new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM);
        } catch (Throwable) {
            return $date;
        }
    }

    /**
     * Get the login of the user who ran the task, from the saved option.
     * @param array|string|null $option
     * @return string
     */
    private function getCompletedUser(array|string|null $option): string
    {
        $user_id = is_array($option) ? absint($option[Option::SETTING_USER] ?? 0) : 0;
        $user = $user_id > 0 ? get_user_by('ID', $user_id) : false;

        return $user instanceof WP_User ? $user->user_login : self::NOT_AVAILABLE;
    }
}
