<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner;

use TheFrosty\WpUpgradeTaskRunner\Models\TaskStatus;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskProgress;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use function apply_filters;
use function array_filter;
use function current_user_can;
use function in_array;
use function is_array;
use function is_string;
use function wp_strip_all_tags;

/**
 * Class Heartbeat
 * Answers the admin page's Heartbeat requests with the status (and progress) of the tasks it is watching, so a
 * scheduled task's state updates without a page reload.
 * @package TheFrosty\WpUpgradeTaskRunner
 */
class Heartbeat extends AbstractContainerProvider
{

    public const string DATA_KEY = 'wp_upgrade_task_runner';
    public const string FIELD_STATUS = 'status';
    public const string FIELD_LABEL = 'label';
    public const string FIELD_ICON = 'icon';
    public const string FIELD_MESSAGE = 'message';
    public const string FIELD_PERCENT = 'percent';
    private const int ARG_COUNT = 2;
    private const int PRIORITY = 10;

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addFilter('heartbeat_received', [$this, 'heartbeatReceived'], self::PRIORITY, self::ARG_COUNT);
    }

    /**
     * Add the watched tasks' state to the Heartbeat response.
     * The request sends the option keys of the tasks it's watching under `DATA_KEY`.
     * @param array $response Heartbeat response.
     * @param array $data Heartbeat request data.
     * @return array
     */
    protected function heartbeatReceived(array $response, array $data): array
    {
        $keys = $data[self::DATA_KEY] ?? null;
        if (!is_array($keys) || $keys === []) {
            return $response;
        }

        if (!current_user_can(apply_filters(Upgrade::TAG_VIEW_SETTINGS_PAGE_CAP, 'list_users'))) {
            return $response;
        }

        $task_loader = $this->getContainer()?->get(ServiceProvider::TASK_LOADER);
        if (!$task_loader instanceof TaskLoader) {
            return $response;
        }

        $keys = array_filter($keys, is_string(...));
        $task_loader->registerFields();
        $states = [];
        foreach ($task_loader->getFields() as $model) {
            $key = Option::getOptionKey($model);
            if (in_array($key, $keys, true)) {
                $states[$key] = self::getState($model);
            }
        }
        $response[self::DATA_KEY] = $states;

        return $response;
    }

    /**
     * Get a task's state for the response.
     * @param UpgradeModel $model
     * @return array{status: string, label: string, icon: string, message: string, percent: int|null}
     */
    public static function getState(UpgradeModel $model): array
    {
        $status = TaskStatus::fromModel($model);
        $progress = $status === TaskStatus::Running ? TaskProgress::get($model) : null;

        return [
            self::FIELD_STATUS => $status->value,
            self::FIELD_LABEL => wp_strip_all_tags($status->getLabel()),
            self::FIELD_ICON => $status->getIcon(),
            self::FIELD_MESSAGE => wp_strip_all_tags((string)($progress[TaskProgress::FIELD_MESSAGE] ?? '')),
            self::FIELD_PERCENT => $progress[TaskProgress::FIELD_PERCENT] ?? null,
        ];
    }
}
