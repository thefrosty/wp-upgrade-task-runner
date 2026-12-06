<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner;

use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\ParameterBag;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Tasks\TaskLoader;
use TheFrosty\WpUtilities\Plugin\AbstractContainerProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use function __;
use function absint;
use function add_dashboard_page;
use function apply_filters;
use function array_find;
use function check_ajax_referer;
use function class_exists;
use function count;
use function current_user_can;
use function do_action;
use function esc_html__;
use function get_current_user_id;
use function is_string;
use function number_format_i18n;
use function rawurldecode;
use function remove_query_arg;
use function sanitize_title_with_dashes;
use function sprintf;
use function wp_enqueue_script;
use function wp_enqueue_style;
use function wp_get_scheduled_event;
use function wp_localize_script;
use function wp_register_script;
use function wp_register_style;
use function wp_safe_redirect;
use function wp_send_json_error;
use function wp_send_json_success;
use function wp_verify_nonce;
use const ABSPATH;

/**
 * Class Upgrade
 * @package TheFrosty\WpUpgradeTaskRunner
 */
class Upgrade extends AbstractContainerProvider implements HttpFoundationRequestInterface
{

    use HttpFoundationRequestTrait;

    public const string AJAX_ACTION = 'wp_upgrade_schedule_task_event';
    public const string UPGRADES_LIST_TABLE_ACTION = 'wp_upgrade_task_runner_screen';
    public const string MENU_SLUG = 'upgrade-task-runner';
    public const string NONCE_NAME = '_task_runner_execute_nonce';
    public const string OPTION_NAME = 'wp_upgrade_task_runner';
    public const string TAG_SETTINGS_PAGE_LOADED = 'wp_upgrade_task_runner/settings_page_loaded';
    public const string TAG_VIEW_SETTINGS_PAGE_CAP = 'wp_upgrade_task_runner/view_settings_page_cap';
    public const string TAG_UPGRADE_TASKS_CAP = 'wp_upgrade_task_runner/upgrade_tasks_cap';
    public const string REQUEST_ITEM = 'item';
    public const string REQUEST_USER_ID = 'userId';
    private const string NONCE_KEY = 'task_runner_migration_upgrades_nonce_%s';
    private const string SCRIPT_HANDLE = 'upgrade-task-runner';
    private const string SCRIPT_HANDLE_DIALOG = 'upgrade-task-runner-dialog';

    /**
     * UpgradesListTable object.
     * @var UpgradesListTable|null $list_table
     */
    private ?UpgradesListTable $list_table = null;

    /**
     * Settings page ID (hook suffix), or null when the current user can't view the page.
     * @var string|null $settings_page
     */
    private ?string $settings_page = null;

    /**
     * TaskLoader object.
     * @var TaskLoader $task_loader
     */
    private readonly TaskLoader $task_loader;

    /**
     * Upgrade constructor.
     * @param ContainerInterface $container The container is required: it provides the TaskLoader.
     */
    public function __construct(ContainerInterface $container)
    {
        parent::__construct($container);
        $this->task_loader = $container->get(ServiceProvider::TASK_LOADER);
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction('admin_menu', [$this, 'addDashboardPage']);
        $this->addAction('admin_enqueue_scripts', [$this, 'enqueueScripts']);
        $this->addAction('wp_ajax_' . self::AJAX_ACTION, [$this, 'scheduleTaskRunnerEvent']);
    }

    /**
     * Helper to return the correct nonce key value for each upgrade model item.
     * @param string $title Current upgrade title from the UpgradeModel.
     * @return string
     */
    public function getNonceKeyValue(string $title): string
    {
        return sprintf(self::NONCE_KEY, sanitize_title_with_dashes($title));
    }

    /**
     * Get the UpgradesListTable object.
     * @return UpgradesListTable|null
     */
    public function getListTable(): ?UpgradesListTable
    {
        return $this->list_table;
    }

    /**
     * Register our dashboard page.
     * `add_dashboard_page()` returns false if the current user doesn't have the capability.
     */
    protected function addDashboardPage(): void
    {
        if (!class_exists('WP_List_Table')) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
        }
        $this->list_table = new UpgradesListTable($this->getContainer());
        $settings_page = add_dashboard_page(
            esc_html__('Data Migration &amp; Upgrade Tasks', 'wp-upgrade-task-runner'),
            sprintf(__('Migration Tasks %s', 'wp-upgrade-task-runner'), $this->getUpgradeCountHtml()),
            apply_filters(self::TAG_VIEW_SETTINGS_PAGE_CAP, 'list_users'),
            self::MENU_SLUG,
            function (): void {
                include $this->getPlugin()->getPath('/views/wp-admin/settings-pages/upgrades.php');
            }
        );
        if (!is_string($settings_page)) {
            return;
        }

        $this->settings_page = $settings_page;
        $this->task_loader->registerScreenId($settings_page);
        $this->addAction('load-' . $settings_page, [$this, 'maybeExecute']);
    }

    /**
     * Enqueue our dialog script and style so we can enable dialog popups on the upgrade/migration
     * page when a tasks description length is too long.
     * @param string $hook_suffix Admin page suffix.
     */
    protected function enqueueScripts(string $hook_suffix): void
    {
        if ($this->settings_page !== $hook_suffix) {
            return;
        }

        wp_register_script(
            self::SCRIPT_HANDLE_DIALOG,
            $this->getPlugin()->getUrl('/assets/dialog.js'),
            ['jquery', 'jquery-ui-core', 'jquery-ui-dialog'],
            VERSION,
            ['in_footer' => true]
        );
        wp_register_script(
            self::SCRIPT_HANDLE,
            $this->getPlugin()->getUrl('/assets/upgrades.js'),
            ['heartbeat', 'wp-hooks'],
            VERSION,
            ['in_footer' => true]
        );
        wp_register_style(self::SCRIPT_HANDLE, $this->getPlugin()->getUrl('/assets/upgrades.css'), [], VERSION);
        wp_enqueue_style('wp-jquery-ui-dialog');
        wp_enqueue_style(self::SCRIPT_HANDLE);
        wp_enqueue_script(self::SCRIPT_HANDLE_DIALOG);
        wp_localize_script(
            self::SCRIPT_HANDLE_DIALOG,
            'wpUpgradeTaskRunnerDialog',
            [
                'i18n' => [
                    'title' => esc_html__('Migrations &amp; Upgrades', 'wp-upgrade-task-runner'),
                ],
            ]
        );
        wp_enqueue_script(self::SCRIPT_HANDLE);
        wp_localize_script(
            self::SCRIPT_HANDLE,
            'wpUpgradeTaskRunner',
            [
                'currentUserId' => get_current_user_id(),
                'heartbeatKey' => Heartbeat::DATA_KEY,
                'nonceKeyName' => self::NONCE_NAME,
            ]
        );
    }

    /**
     * On our settings page, check for our item and a valid nonce key so we
     * can execute a single task to our cron.
     */
    protected function maybeExecute(): void
    {
        do_action(self::TAG_SETTINGS_PAGE_LOADED, $this->task_loader->getFields(), $this->getRequest());
        $query = $this->getRequest()->query;
        if (!$query->has(self::NONCE_NAME) || !$query->has(self::REQUEST_ITEM)) {
            return;
        }

        $nonce_action = $this->getNonceKeyValue(rawurldecode($query->getString(self::REQUEST_ITEM)));
        if (!wp_verify_nonce($query->getString(self::NONCE_NAME), $nonce_action)) {
            return;
        }

        $this->triggerTaskRunnerScheduleEvent($query);

        wp_safe_redirect(remove_query_arg([self::NONCE_NAME]));
        exit;
    }

    /**
     * AJAX listener to trigger a scheduled event.
     */
    protected function scheduleTaskRunnerEvent(): void
    {
        $this->task_loader->registerFields();
        $request = $this->getRequest()->request;
        if (!$request->has(self::NONCE_NAME) || !$request->has(self::REQUEST_ITEM)) {
            wp_send_json_error(['error' => 'bad request']);
        }

        $nonce_action = $this->getNonceKeyValue($request->getString(self::REQUEST_ITEM));
        if (!check_ajax_referer($nonce_action, self::NONCE_NAME, false)) {
            wp_send_json_error(['error' => 'bad nonce']);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['error' => 'incorrect capabilities']);
        }

        $model = $this->triggerTaskRunnerScheduleEvent($request);
        if ($model instanceof UpgradeModel) {
            wp_send_json_success([
                'event' => wp_get_scheduled_event($model->getTaskRunner()::class, [$model]),
                'key' => Option::getOptionKey($model),
                'state' => Heartbeat::getState($model),
            ]);
        }

        wp_send_json_error(['error' => 'cron schedule not set']);
    }

    /**
     * Trigger the Task Runner and Schedule a one off event.
     * Be sure to check for `$bag->has(self::REQUEST_ITEM)` before calling this method.
     * @param ParameterBag $bag
     * @return UpgradeModel|null
     */
    private function triggerTaskRunnerScheduleEvent(ParameterBag $bag): ?UpgradeModel
    {
        $title = rawurldecode($bag->getString(self::REQUEST_ITEM));
        $model = array_find(
            $this->task_loader->getFields(),
            static fn(UpgradeModel $model): bool => $model->getTitle() === $title
        );

        if (!$model instanceof UpgradeModel || !empty(Option::getOptions()[Option::getOptionKey($model)])) {
            return null;
        }

        $model->setUserId(absint($bag->getInt(self::REQUEST_USER_ID)));
        $model->getTaskRunner()->scheduleEvent($model->getTaskRunner()::class, $model);

        return $model;
    }

    /**
     * Return the HTML to output the current count of migrations that are pending.
     * @since 2.2.0 Add dashicon warning icon to flag negative counts
     * @return string
     */
    private function getUpgradeCountHtml(): string
    {
        $count = $this->getUpgradeCount();

        return sprintf(
            '&nbsp;<span class="update-plugins count-%1$s"><span class="plugin-count">%2$s</span></span>%3$s',
            absint($count),
            number_format_i18n($count),
            $count < 0 ? '<span class="dashicons dashicons-warning"></span>' : ''
        );
    }

    /**
     * Return the numeric value of migrations that are pending.
     * This gets the total number of fields in the TaskLoader and subtracts the number
     * of upgrade tasks that have been run in the database.
     * @return int
     */
    private function getUpgradeCount(): int
    {
        return count($this->task_loader->getFields()) - count(Option::getOptions());
    }
}
