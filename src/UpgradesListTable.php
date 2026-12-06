<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModelFactory;
use TheFrosty\WpUtilities\Plugin\DefaultServiceProvider;
use WP_List_Table;
use WP_User;
use function __;
use function add_action;
use function add_query_arg;
use function apply_filters;
use function array_filter;
use function array_slice;
use function array_values;
use function ceil;
use function count;
use function current_user_can;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function esc_html_x;
use function get_option;
use function get_user_by;
use function human_time_diff;
use function is_array;
use function mb_strlen;
use function mb_substr;
use function rawurlencode;
use function sanitize_html_class;
use function sanitize_text_field;
use function sanitize_title;
use function sprintf;
use function strtolower;
use function usort;
use function wp_create_nonce;
use function wp_kses_post;
use function wp_next_scheduled;
use function wp_nonce_url;
use function wp_timezone;
use function wp_unslash;
use function wpautop;

/**
 * Class UpgradesListTable
 *
 * @package TheFrosty\WpUpgradeTaskRunner
 *
 * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
 * phpcs:disable Generic.Commenting.DocComment.SpacingAfterTagGroup
 * phpcs:disable SlevomatCodingStandard.TypeHints.ParameterTypeHint.MissingNativeTypeHint
 * phpcs:disable SlevomatCodingStandard.TypeHints.ReturnTypeHint.MissingNativeTypeHint
 */
class UpgradesListTable extends WP_List_Table
{

    private const string COLUMN_DATE = UpgradeModel::FIELD_DATE;
    private const string COLUMN_TITLE = UpgradeModel::FIELD_TITLE;
    private const string COLUMN_DESCRIPTION = UpgradeModel::FIELD_DESCRIPTION;
    private const string COLUMN_EXECUTED = 'executed';
    private const int DESCRIPTION_CONCATENATION_LENGTH = 220;
    private const int DESCRIPTION_ELLIPSIS_OFFSET = 20;
    private const string ORDER_ASC = 'asc';
    private const string ORDER_DESC = 'desc';
    private const int PER_PAGE = 30;
    private const string TIME_FORMAT = 'l, M d, Y h:i:s T';

    /**
     * Array of data registered to be updated.
     *
     * @var UpgradeModel[] $upgrade_models
     */
    private array $upgrade_models = [];

    /**
     * UpgradesListTable constructor.
     *
     * @param ContainerInterface $container
     * @see WP_List_Table::__construct()
     */
    public function __construct(private readonly ContainerInterface $container)
    {
        parent::__construct([
            'singular' => __('Upgrade', 'wp-upgrade-task-runner'), // Singular name of the listed records.
            'plural' => __('Upgrades', 'wp-upgrade-task-runner'), // Plural name of the listed records.
            'ajax' => false, // Does this table support ajax?
        ]);
    }

    /**
     * Register a single update or migration to show in the upgrade list table.
     *
     * @param array $fields Incoming fields.
     * @return $this
     */
    public function registerUpgrade(array $fields): static
    {
        $model = UpgradeModelFactory::createModel($fields);
        if ($model instanceof UpgradeModel) {
            $this->upgrade_models[] = $model;
        }

        return $this;
    }

    /**
     * Register multiple updates at once.
     *
     * @param UpgradeModel[] $upgrades Array of UpgradeModel objects.
     */
    public function registerUpgrades(array $upgrades): void
    {
        $this->upgrade_models = [
            ...$this->upgrade_models,
            ...array_values(
                array_filter($upgrades, static fn(mixed $upgrade): bool => $upgrade instanceof UpgradeModel)
            ),
        ];
    }

    /**
     * Return the upgrades data.
     *
     * @return UpgradeModel[]
     */
    public function getUpgradeModels(): array
    {
        $upgrade_data = $this->upgrade_models;
        usort($upgrade_data, $this->usortReorder(...));

        return $upgrade_data;
    }

    /**
     * For more detailed insight into how columns are handled, take a look at
     * WP_List_Table::single_row_columns()
     *
     * @param UpgradeModel $item A singular item (one full row's worth of data)
     * @param string $column_name The name/slug of the column to be processed
     *
     * @return string Text or HTML to be placed inside the column <td>
     */
    public function column_default($item, $column_name): string
    {
        return match ($column_name) {
            self::COLUMN_DATE => $item->getDate()->format((string)get_option('date_format')),
            self::COLUMN_DESCRIPTION => $this->buildDescription($item),
            self::COLUMN_EXECUTED => $this->buildExecuted($item),
            default => '',
        };
    }

    /**
     * The title column.
     *
     * @param UpgradeModel $item A singular item (one full row's worth of data)
     * @return string Text to be placed inside the column <td>
     *
     * @see WP_List_Table::single_row_columns()
     * @throws \Exception An \Exception.
     */
    public function column_title(UpgradeModel $item): string
    {
        $request = $this->getHttpRequest();
        $completed = $this->getCompletedTask($item);
        // Is the event scheduled? Edge case where someone refreshed before cron has run..
        $scheduled = wp_next_scheduled($item->getTaskRunner()::class, [$item]);
        $nonce_action = $this->getUpgrade()->getNonceKeyValue($item->getTitle());

        $actions = match (true) {
            $scheduled !== false => ['run' => '<a href="javascript:void(0)">Scheduled...</a>'],
            $request->query->getString(Upgrade::REQUEST_ITEM) === $item->getTitle() => [
                'run' => '<a href="javascript:void(0)">Running...</a>',
            ],
            $completed !== null => ['run' => $this->buildCompletedAction($completed)],
            default => [
                'run' => sprintf(
                    '<a href="%1$s" class="wp-upgrade-task-runner-item"
onclick="return confirm(\'Do you want to run the &ldquo;%6$s&rdquo; update?\');"
data-action="%2$s" data-item="%3$s" data-nonce="%4$s">%5$s</a>',
                    wp_nonce_url(
                        add_query_arg(
                            [
                                'page' => sanitize_text_field(wp_unslash($request->query->getString('page'))),
                                Upgrade::REQUEST_ITEM => rawurlencode($item->getTitle()),
                            ],
                            ''
                        ),
                        $nonce_action,
                        Upgrade::NONCE_NAME
                    ),
                    Upgrade::AJAX_ACTION,
                    esc_attr($item->getTitle()),
                    wp_create_nonce($nonce_action),
                    esc_html_x('Run', 'Run. meaning to execute a task', 'wp-upgrade-task-runner'),
                    esc_attr($item->getTitle())
                ),
            ],
        };

        // Lower level user check to view tasks.
        $can_run = current_user_can(apply_filters(Upgrade::TAG_UPGRADE_TASKS_CAP, 'promote_users'));
        if ($completed === null && !$can_run) {
            $actions = ['run' => '<a href="javascript:void(0)">You don\'t have permissions to run this task</a>'];
        }

        // Return the title contents.
        return sprintf('%1$s %2$s', $item->getTitle(), $this->row_actions($actions));
    }

    /**
     * The 'cb' column is treated differently than the rest. If including a checkbox
     * column in your table you must create a column_cb() method. If you don't need
     * bulk actions or checkboxes, simply leave the 'cb' entry out of your array.
     *
     * @return array An associative array containing column information: 'slugs'=>'Visible Titles'
     * @see WP_List_Table::single_row_columns()
     */
    public function get_columns(): array
    {
        return [
            self::COLUMN_DATE => __('Date', 'wp-upgrade-task-runner'),
            self::COLUMN_TITLE => __('Title', 'wp-upgrade-task-runner'),
            self::COLUMN_DESCRIPTION => __('Description', 'wp-upgrade-task-runner'),
            self::COLUMN_EXECUTED => __('Executed', 'wp-upgrade-task-runner'),
        ];
    }

    /**
     * This method merely defines which columns should be sortable and makes them
     * clickable - it does not handle the actual sorting. You still need to detect
     * the ORDERBY and ORDER querystring variables within prepare_items() and sort
     * your data accordingly (usually by modifying your query).
     *
     * @return array An associative array containing all the columns that should be sortable:
     *               'slugs'=>array('data_values',bool)
     */
    public function get_sortable_columns(): array
    {
        return [
            self::COLUMN_DATE => [
                self::COLUMN_DATE,
                false,
            ],
        ];
    }

    /**
     * Prepare the output of the items to the page.
     */
    public function prepare_items(): void
    {
        $this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns()];
        $data = $this->getUpgradeModels();
        $total_items = count($data);
        $this->items = array_slice($data, ($this->get_pagenum() - 1) * self::PER_PAGE, self::PER_PAGE);

        $this->set_pagination_args([
            'total_items' => $total_items,
            'per_page' => self::PER_PAGE,
            'total_pages' => (int)ceil($total_items / self::PER_PAGE),
        ]);
    }

    /**
     * Return the current HTTP request.
     *
     * @return Request
     */
    protected function getHttpRequest(): Request
    {
        return $this->container->get(DefaultServiceProvider::REQUEST);
    }

    /**
     * Sort the upgrades by date, in the direction of the `order` query string (default: newest first).
     *
     * @param UpgradeModel $model1
     * @param UpgradeModel $model2
     * @return int
     */
    protected function usortReorder(UpgradeModel $model1, UpgradeModel $model2): int
    {
        $order = strtolower($this->getHttpRequest()->query->getString('order', self::ORDER_DESC));
        $result = $model1->getDate() <=> $model2->getDate();

        return $order === self::ORDER_ASC ? $result : -$result;
    }

    /**
     * Get the Upgrade provider.
     *
     * @return Upgrade
     */
    private function getUpgrade(): Upgrade
    {
        return $this->container->get(ServiceProvider::UPGRADE_PROVIDER);
    }

    /**
     * Get the saved completion data for a task, or null if it hasn't been run.
     * Legacy (v1) options saved only the date string.
     *
     * @param UpgradeModel $item
     * @return array{date: string, user: WP_User|null}|null
     */
    private function getCompletedTask(UpgradeModel $item): ?array
    {
        $option = Option::getOptions()[Option::getOptionKey($item)] ?? null;
        if (empty($option)) {
            return null;
        }

        $user_id = is_array($option) ? ($option[Option::SETTING_USER] ?? 0) : 0;
        $user = !empty($user_id) ? get_user_by('ID', $user_id) : null;

        return [
            Option::SETTING_DATE => (string)(is_array($option) ? ($option[Option::SETTING_DATE] ?? '') : $option),
            Option::SETTING_USER => $user instanceof WP_User ? $user : null,
        ];
    }

    /**
     * Build the "executed" column.
     *
     * @param UpgradeModel $item
     * @return string
     */
    private function buildExecuted(UpgradeModel $item): string
    {
        // Is the event scheduled? Edge case where someone refreshed before cron has run..
        $scheduled = wp_next_scheduled($item->getTaskRunner()::class, [$item]);
        if ($scheduled !== false) {
            return sprintf(
                '<span class="dashicons dashicons-clock" title="%s %s"></span>',
                esc_html__('Scheduled for', 'wp-upgrade-task-runner'),
                esc_attr(human_time_diff($scheduled))
            );
        }

        $completed = $this->getCompletedTask($item);
        if ($completed === null) {
            return '<span class="dashicons dashicons-no"></span>';
        }

        return sprintf(
            '<span title="%s" class="dashicons dashicons-yes"></span>',
            esc_attr(sprintf(
                '%s was run on %s by %s',
                $item->getTitle(),
                $completed[Option::SETTING_DATE],
                $this->getUserLogin($completed[Option::SETTING_USER])
            ))
        );
    }

    /**
     * Build the "Completed on {date} by {user}" row action.
     *
     * @param array{date: string, user: WP_User|null} $completed
     * @return string
     * @throws \Exception When the saved date can't be parsed.
     */
    private function buildCompletedAction(array $completed): string
    {
        $datetime = new DateTimeImmutable($completed[Option::SETTING_DATE], new DateTimeZone('UTC'));

        return sprintf(
            '<a href="javascript:void(0)">%s</a> on %s by %s',
            esc_html__('Completed', 'wp-upgrade-task-runner'),
            sprintf(
                '<time datetime="%s">%s</time>',
                $datetime->format(DateTimeInterface::ATOM),
                $datetime->setTimezone(wp_timezone())->format(self::TIME_FORMAT)
            ),
            esc_html($this->getUserLogin($completed[Option::SETTING_USER]))
        );
    }

    /**
     * Get the user login, or "N/A".
     *
     * @param WP_User|null $user
     * @return string
     */
    private function getUserLogin(?WP_User $user): string
    {
        return $user?->user_login ?? esc_html__('N/A', 'wp-upgrade-task-runner');
    }

    /**
     * Build the description of the upgrade/migration.
     * If the description is longer than the `self::DESCRIPTION_CONCATENATION_LENGTH` we'll
     * concatenate it and return a shortened string with a link to an overlay to read the whole
     * thing.
     * @ref https://gist.github.com/anttiviljami/3cdefd6b5556d80426e66f131a42bef1
     *
     * @param UpgradeModel $item A singular item (one full row's worth of data)
     * @return string
     */
    private function buildDescription(UpgradeModel $item): string
    {
        if (mb_strlen($item->getDescription()) < self::DESCRIPTION_CONCATENATION_LENGTH) {
            return $item->getDescription();
        }

        $dialog_id = sprintf('upgrade-task-dialog-%s', sanitize_title($item->getTitle()));
        add_action('admin_footer', static function () use ($item, $dialog_id): void {
            ?>
            <div id="<?php echo sanitize_html_class($dialog_id); ?>" class="hidden" style="max-width:800px">
                <h3><?php echo esc_html($item->getTitle()); ?></h3>
                <?php echo wp_kses_post(wpautop($item->getDescription())); ?>
            </div>
            <?php
        });

        return sprintf(
            '%s%s',
            mb_substr(
                $item->getDescription(),
                0,
                self::DESCRIPTION_CONCATENATION_LENGTH - self::DESCRIPTION_ELLIPSIS_OFFSET
            ),
            sprintf(
                '[&hellip;] <br><a href="javascript:void(0)" class="open-upgrade-task-dialog"
data-id="#%1$s" title="%2$s">%2$s</a>',
                sanitize_html_class($dialog_id),
                esc_html__('FULL DESCRIPTION', 'wp-upgrade-task-runner')
            )
        );
    }
}
