<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Upgrade;

use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use function array_find;
use function array_replace;
use function esc_attr;
use function esc_html__;
use function esc_url;
use function is_array;
use function printf;
use function remove_query_arg;
use function sanitize_title;
use function update_option;
use function wp_doing_ajax;
use function wp_nonce_url;
use function wp_safe_redirect;
use function wp_verify_nonce;
use const TheFrosty\WpUpgradeTaskRunner\VERSION;

/**
 * Class DbUpgrade
 * Converts the v1 option format (`sanitize_title($title) => 'date string'`) to v2
 * (`{task class slug} => [date, task_runner, user]`). Without it, tasks completed under v1 aren't found by their v2
 * key, so they'd show as pending and could run again.
 *
 * The notice only shows while the option still holds v1 entries. Any other install (a fresh one, or one already on
 * the v2 format) just has its DB version recorded.
 * @package TheFrosty\WpUpgradeTaskRunner\Upgrade
 */
class DbUpgrade extends AbstractUpgrade
{

    public const string NONCE_ACTION = self::class;
    public const string NONCE_NAME = '_wputr_nonce';

    /**
     * Does the option still hold v1 entries?
     * @var bool $needs_upgrade
     */
    private bool $needs_upgrade = false;

    /**
     * Upgrade the DB when the notice's link was followed; record the DB version when there's nothing to upgrade.
     * @param UpgradeModel[] $models
     * @param Request $request
     */
    protected function maybeRunUpgrade(array $models, Request $request): void
    {
        $this->models = $models;
        $this->request = $request;
        $this->needs_upgrade = Option::hasV1Entries();

        if (!$this->needs_upgrade) {
            if (Option::getVersion() === '') {
                Option::setVersion(VERSION);
            }

            return;
        }

        if (
            wp_doing_ajax() ||
            !$request->query->has(self::NONCE_NAME) ||
            !wp_verify_nonce($request->query->getString(self::NONCE_NAME), self::NONCE_ACTION)
        ) {
            return;
        }

        $this->upgradeVOneToVTwo();
        wp_safe_redirect(remove_query_arg(self::NONCE_NAME));
        exit;
    }

    /**
     * Render the update nag HTML.
     */
    protected function renderUpdateNag(): void
    {
        if (!$this->needs_upgrade || !$this->canRenderUpdateNag()) {
            return;
        }
        printf(
            '<div class="update-nag"><a href="%s">%s</a></div>',
            esc_url(wp_nonce_url($this->request->getRequestUri(), self::NONCE_ACTION, self::NONCE_NAME)),
            esc_html__('The Upgrade Task DB needs to be updated, please update now.', 'wp-upgrade-task-runner')
        );
    }

    /**
     * Convert the v1 entries to v2 and record the DB version.
     * v2 entries are kept as they are. A v1 entry for a task that's no longer registered can't be converted (its
     * class is unknown), so it's archived to `Option::OPTION_LEGACY` rather than dropped.
     */
    private function upgradeVOneToVTwo(): void
    {
        $options = [];
        $archived = [];
        foreach (Option::getOptions() as $option_key => $value) {
            if (is_array($value)) {
                $options[$option_key] = $value;
                continue;
            }

            $model = array_find(
                $this->models,
                static fn(UpgradeModel $model): bool => sanitize_title($model->getTitle()) === $option_key
            );
            if (!$model instanceof UpgradeModel) {
                $archived[$option_key] = $value;
                continue;
            }

            $options[Option::getOptionKey($model)] = [
                Option::SETTING_DATE => (string)$value,
                Option::SETTING_TASK_RUNNER => esc_attr($model->getTaskRunner()::class),
                Option::SETTING_USER => 0,
            ];
        }

        Option::updateOption($options);
        if ($archived !== []) {
            update_option(Option::OPTION_LEGACY, array_replace(Option::getLegacyOptions(), $archived), false);
        }
        Option::setVersion(VERSION);
        $this->needs_upgrade = false;
    }
}
