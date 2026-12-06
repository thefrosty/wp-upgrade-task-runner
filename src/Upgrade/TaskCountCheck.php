<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Upgrade;

use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUpgradeTaskRunner\Option;
use function array_map;
use function count;
use function esc_html__;
use function esc_url;
use function get_option;
use function in_array;
use function printf;
use function remove_query_arg;
use function sprintf;
use function update_option;
use function wp_doing_ajax;
use function wp_nonce_url;
use function wp_safe_redirect;
use function wp_verify_nonce;

/**
 * Class TaskCountCheck
 * @package TheFrosty\WpUpgradeTaskRunner\Upgrade
 */
class TaskCountCheck extends AbstractUpgrade
{

    public const string NONCE_ACTION = self::class;
    public const string NONCE_NAME = '_wputr_cc_nonce';
    public const string OPTION_NAME = '_wp_upgrade_task_runner_legacy';

    /**
     * Completed tasks (the saved options).
     * @var array<string, array|string> $completed_tasks
     */
    private array $completed_tasks = [];

    /**
     * Update the DB.
     * @param \TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel[] $models
     * @param Request $request
     */
    protected function maybeRunUpgrade(array $models, Request $request): void
    {
        $this->models = $models;
        $this->request = $request;
        $this->completed_tasks = Option::getOptions();
        if (
            wp_doing_ajax() ||
            !$request->query->has(self::NONCE_NAME) ||
            !wp_verify_nonce($request->query->getString(self::NONCE_NAME), self::NONCE_ACTION)
        ) {
            return;
        }

        if ($this->isCompletedTaskCountNegative()) {
            $this->upgradeMismatchedTaskCount();
        }
    }

    /**
     * Render the update nag HTML.
     */
    protected function renderUpdateNag(): void
    {
        if (!$this->canRenderUpdateNag() || !$this->isCompletedTaskCountNegative()) {
            return;
        }
        printf(
            '<div class="update-nag"><a href="%s">%s</a><br><small>%s</small></div>',
            esc_url(wp_nonce_url($this->request->getRequestUri(), self::NONCE_ACTION, self::NONCE_NAME)),
            esc_html__(
                // phpcs:ignore Generic.Files.LineLength.TooLong
                'The registered task count is different than the count in the database, please click here to remove old tasks.',
                'wp-upgrade-task-runner'
            ),
            sprintf(
                esc_html__('Old tasks will be saved to the option "%s".', 'wp-upgrade-task-runner'),
                self::OPTION_NAME
            )
        );
    }

    /**
     * The comes a time when old tasks just need to be removed. So while I say hello, the tasks say goodbye.
     * These tasks will be saved to the self::OPTION_NAME setting for safe keeping.
     */
    private function upgradeMismatchedTaskCount(): void
    {
        if (empty($this->models)) {
            return;
        }

        $new_options = [];
        $legacy_tasks = $this->getLegacyOptions();
        $model_keys = array_map(Option::getOptionKey(...), $this->models);
        foreach (Option::getOptions() as $option_key => $task) {
            if (in_array($option_key, $model_keys, true)) {
                $new_options[$option_key] = $task;
                continue;
            }
            $legacy_tasks[$option_key] = $task;
        }
        Option::updateOption($new_options);
        update_option(self::OPTION_NAME, $legacy_tasks, false);
        wp_safe_redirect(remove_query_arg(self::NONCE_NAME));
        exit;
    }

    /**
     * Get the legacy options. (Private until used outside this class).
     * @return array
     */
    private function getLegacyOptions(): array
    {
        return (array)get_option(self::OPTION_NAME, []);
    }

    /**
     * Is the model count minus the completed count a negative number?
     * @return bool
     */
    private function isCompletedTaskCountNegative(): bool
    {
        return count($this->models) - count($this->completed_tasks) < 0;
    }
}
