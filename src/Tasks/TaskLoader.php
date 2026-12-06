<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Tasks;

use ArrayIterator;
use IteratorAggregate;
use TheFrosty\WpUpgradeTaskRunner\Api\TaskRunnerInterface;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModelFactory;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use TheFrosty\WpUpgradeTaskRunner\UpgradesListTable;
use TheFrosty\WpUtilities\Plugin\HooksTrait;
use TheFrosty\WpUtilities\Plugin\WpHooksInterface;
use function absint;
use function add_action;
use function apply_filters;
use function array_column;
use function array_filter;
use function array_find;
use function array_map;
use function array_values;
use function esc_attr;
use function in_array;

/**
 * Class TaskLoader
 * @package TheFrosty\WpUpgradeTaskRunner\Tasks
 * @implements IteratorAggregate<int, TaskRunnerInterface>
 */
class TaskLoader implements IteratorAggregate, WpHooksInterface
{

    use HooksTrait;

    public const string REGISTER_TASKS_TAG = 'wp_upgrade_task_runner/register_tasks';

    /**
     * Upgrade screen ID (hook suffix of the settings page).
     * @var string $screen_id
     */
    private string $screen_id = '';

    /**
     * UpdateModel fields.
     * @var UpgradeModel[] $fields
     */
    private array $fields = [];

    /**
     * Task Runners.
     * @var TaskRunnerInterface[] $tasks
     */
    private array $tasks = [];

    /**
     * Create the actions.
     */
    public function addHooks(): void
    {
        $this->addAction('plugins_loaded', [$this, 'registerTasks'], 12);
        $this->addAction('plugins_loaded', [$this, 'registerTasksListeners'], 14);
        $this->addAction('_admin_menu', [$this, 'registerFields']);
        $this->addAction(Upgrade::UPGRADES_LIST_TABLE_ACTION, [$this, 'registerUpgradeTasksList']);
    }

    /**
     * Return the fields that have been registered.
     * @return UpgradeModel[]
     */
    public function getFields(): array
    {
        return $this->fields;
    }

    /**
     * Register the screen ID.
     * @param string $screen_id
     */
    public function registerScreenId(string $screen_id): void
    {
        $this->screen_id = $screen_id;
    }

    /**
     * Get the registered screen ID.
     * @return string
     */
    public function getScreenId(): string
    {
        return $this->screen_id;
    }

    /**
     * Provides an iterator over the $tasks property.
     * @return ArrayIterator<int, TaskRunnerInterface>
     */
    public function getIterator(): ArrayIterator
    {
        return new ArrayIterator($this->tasks);
    }

    /**
     * Register our fields array of objects. This is called early (on `_admin_menu`) so we can calculate the number
     * of upgrades that need to be run to show a count in the menu. Public so AJAX & CLI requests (which don't
     * fire `_admin_menu`) can build the fields on demand.
     * @since 3.0.0 Public (was protected and invoked via reflection).
     */
    public function registerFields(): void
    {
        $this->fields = array_values(
            array_filter(
                array_map(UpgradeModelFactory::createModel(...), $this->getTaskRunnerArray()),
                static fn(?UpgradeModel $model): bool => $model instanceof UpgradeModel
            )
        );
    }

    /**
     * Register all task objects on `plugins_loaded`.
     */
    protected function registerTasks(): void
    {
        $tasks = (array)apply_filters(self::REGISTER_TASKS_TAG, []);
        $this->tasks = array_values(
            array_filter($tasks, static fn(mixed $task): bool => $task instanceof TaskRunnerInterface)
        );
    }

    /**
     * Listen for scheduled tasks (`TaskSchedule::HOOK`). Tasks that have already run (saved in the DB) never run again.
     * While a task runs it's tracked in `TaskProgress`, so the admin page can show it as running.
     *
     * Each task class also keeps its pre-3.0.2 listener (hooked to the class name, with the model as the arg), so an
     * event scheduled before updating still runs.
     */
    protected function registerTasksListeners(): void
    {
        $this->addAction(TaskSchedule::HOOK, [$this, 'runScheduledTask'], 10, 2);

        $completed = array_column(Option::getOptions(), Option::SETTING_TASK_RUNNER);
        foreach ($this as $task_runner) {
            $tag = $task_runner::class;
            if (in_array(esc_attr($tag), $completed, true)) {
                continue;
            }

            add_action($tag, static function (UpgradeModel $model) use ($task_runner): void {
                self::dispatchTask($task_runner, $model);
            });
        }
    }

    /**
     * Run a scheduled task, found by its option key.
     * @param string $key The task's option key (see `TaskSchedule::getArgs()`).
     * @param int|string $user_id The ID of the user who scheduled it.
     */
    protected function runScheduledTask(string $key, int|string $user_id = 0): void
    {
        if ($this->fields === []) {
            $this->registerFields();
        }

        $model = array_find(
            $this->fields,
            static fn(UpgradeModel $model): bool => Option::getOptionKey($model) === $key
        );
        if (!$model instanceof UpgradeModel || !empty(Option::getOptions()[$key])) {
            return;
        }

        $model->setUserId(absint($user_id));
        self::dispatchTask($model->getTaskRunner(), $model);
    }

    /**
     * Register the upgrades to the upgrade list table.
     * @param UpgradesListTable $list_table UpgradesListTable object passed in on the action.
     */
    protected function registerUpgradeTasksList(UpgradesListTable $list_table): void
    {
        $list_table->registerUpgrades($this->fields);
    }

    /**
     * Helper to get the tasks as an array of UpgradeModel fields, to avoid setting new tasks manually.
     * @return array<int, array<string, mixed>>
     */
    private function getTaskRunnerArray(): array
    {
        return array_map(
            static fn(TaskRunnerInterface $runner): array => [
                UpgradeModel::FIELD_DATE => $runner::DATE,
                UpgradeModel::FIELD_TITLE => $runner::TITLE,
                UpgradeModel::FIELD_DESCRIPTION => $runner::DESCRIPTION,
                UpgradeModel::FIELD_TASK_RUNNER => $runner,
            ],
            $this->tasks
        );
    }

    /**
     * Dispatch a task, tracked as running in `TaskProgress` (cleared even when the task throws).
     * @param TaskRunnerInterface $task_runner
     * @param UpgradeModel $model
     */
    private static function dispatchTask(TaskRunnerInterface $task_runner, UpgradeModel $model): void
    {
        TaskProgress::start($model);
        try {
            $task_runner->dispatch($model);
        } finally {
            TaskProgress::clear($model);
        }
    }
}
