<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Upgrade;

use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\ServiceProvider;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use function apply_filters;
use function current_user_can;
use function do_action;
use function get_transient;
use function set_transient;
use function time;
use function wp_doing_ajax;
use const WEEK_IN_SECONDS;

/**
 * Class WeeklyCleanup
 * Once a week, archive completed tasks that are no longer registered (see `Option::archiveUnregistered()`), so
 * the pending task count stays right without clicking the `TaskCountCheck` notice.
 *
 * It runs on an admin page load rather than a WP-Cron event on purpose: tasks are often registered only in some
 * contexts, and a cron request that registered fewer tasks would archive (and so re-enable) tasks that already
 * ran. On `admin_init` the tasks are registered exactly as they are for the settings page.
 * @package TheFrosty\WpUpgradeTaskRunner\Upgrade
 */
class WeeklyCleanup extends AbstractContainerProvider
{

    public const string TAG_ENABLED = 'wp_upgrade_task_runner/weekly_cleanup';
    public const string TAG_ARCHIVED = 'wp_upgrade_task_runner/tasks_archived';
    public const string TRANSIENT = 'wp_upgrade_task_runner_weekly_cleanup';
    private const int INTERVAL = WEEK_IN_SECONDS;

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_init', [$this, 'maybeCleanup']);
    }

    /**
     * Archive unregistered tasks, at most once a week.
     * Skipped on AJAX & `admin-post.php` requests (no admin menu, so no registered fields) and for users who can't
     * run tasks.
     */
    protected function maybeCleanup(): void
    {
        if (
            wp_doing_ajax() ||
            !apply_filters(self::TAG_ENABLED, true) ||
            get_transient(self::TRANSIENT) !== false ||
            !current_user_can(apply_filters(Upgrade::TAG_UPGRADE_TASKS_CAP, 'promote_users'))
        ) {
            return;
        }

        $task_loader = $this->getContainer()?->get(ServiceProvider::TASK_LOADER);
        if (!$task_loader instanceof TaskLoader || empty($task_loader->getFields())) {
            return;
        }

        $archived = Option::archiveUnregistered($task_loader->getFields());
        set_transient(self::TRANSIENT, time(), self::INTERVAL);
        if ($archived !== []) {
            /**
             * Fires after the weekly cleanup archived completed tasks that are no longer registered.
             * @param string[] $archived The archived tasks' option keys (see `Option::OPTION_LEGACY`).
             */
            do_action(self::TAG_ARCHIVED, $archived);
        }
    }
}
