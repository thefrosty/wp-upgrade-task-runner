<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Upgrade;

use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Option;
use function array_find;
use function esc_attr;
use function esc_html__;
use function esc_url;
use function printf;
use function remove_query_arg;
use function sanitize_title;
use function wp_doing_ajax;
use function wp_nonce_url;
use function wp_safe_redirect;
use function wp_verify_nonce;
use const TheFrosty\WpUpgradeTaskRunner\VERSION;

/**
 * Class DbUpgrade
 * @package TheFrosty\WpUpgradeTaskRunner\Upgrade
 */
class DbUpgrade extends AbstractUpgrade
{

    public const string NONCE_ACTION = self::class;
    public const string NONCE_NAME = '_wputr_nonce';

    /**
     * DB Version
     * @var string $db_version
     */
    private string $db_version = '';

    /**
     * Update the DB.
     * @param UpgradeModel[] $models
     * @param Request $request
     */
    protected function maybeRunUpgrade(array $models, Request $request): void
    {
        $this->models = $models;
        $this->request = $request;
        $this->db_version = Option::getVersion();
        if (
            wp_doing_ajax() ||
            !$request->query->has(self::NONCE_NAME) ||
            !wp_verify_nonce($request->query->getString(self::NONCE_NAME), self::NONCE_ACTION) ||
            empty($this->db_version)
        ) {
            return;
        }

        $this->upgradeVOneToVTwo();
    }

    /**
     * Render the update nag HTML.
     */
    protected function renderUpdateNag(): void
    {
        if (!$this->canRenderUpdateNag() || !empty($this->db_version)) {
            return;
        }
        printf(
            '<div class="update-nag"><a href="%s">%s</a></div>',
            esc_url(wp_nonce_url($this->request->getRequestUri(), self::NONCE_ACTION, self::NONCE_NAME)),
            esc_html__('The Upgrade Task DB needs to be updated, please update now.', 'wp-upgrade-task-runner')
        );
    }

    /**
     * Update the settings from version 1.x to v2.x.
     */
    private function upgradeVOneToVTwo(): void
    {
        $new_options = [];
        foreach (Option::getOptions() as $option_key => $time) {
            $model = array_find(
                $this->models,
                static fn(UpgradeModel $model): bool => sanitize_title($model->getTitle()) === $option_key
            );
            if (!$model instanceof UpgradeModel) {
                continue;
            }
            $new_options[Option::getOptionKey($model)] = [
                Option::SETTING_DATE => $time,
                Option::SETTING_TASK_RUNNER => esc_attr($model->getTaskRunner()::class),
                Option::SETTING_USER => 0,
            ];
        }
        Option::updateOption($new_options);
        Option::setVersion(VERSION);
        wp_safe_redirect(remove_query_arg(self::NONCE_NAME));
        exit;
    }
}
