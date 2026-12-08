<?php

declare(strict_types=1);

/**
 * A WordPress plugin for developers to write custom migration tasks.
 * @wordpress-plugin
 * Plugin Name: Upgrade Task Runner
 * Plugin URI: https://github.com/thefrosty/wp-upgrade-task-runner
 * Description: A WordPress plugin for developers to write custom migration tasks.
 * Version: 3.1.0
 * Author: Austin Passy
 * Author URI: https://github.com/thefrosty
 * Requires at least: 6.9
 * Tested up to: 7.1
 * Requires PHP: 8.4
 */

namespace TheFrosty\WpUpgradeTaskRunner;

const SLUG = 'wp-upgrade-task-runner';
const VERSION = '3.1.0';

use TheFrosty\WpUpgradeTaskRunner\Cli\DispatchTasks;
use TheFrosty\WpUpgradeTaskRunner\Upgrade\DbUpgrade;
use TheFrosty\WpUpgradeTaskRunner\Upgrade\TaskCountCheck;
use TheFrosty\WpUpgradeTaskRunner\Upgrade\WeeklyCleanup;
use TheFrosty\WpUtilities\Plugin\PluginFactory;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginAutoUpdates;
use TheFrosty\WpUtilities\WpAdmin\DisablePluginUpdateCheck;
use function add_action;
use function class_exists;
use function defined;
use const WP_CLI;

$plugin = PluginFactory::create(SLUG, __FILE__);
$plugin->addServiceProvider(new ServiceProvider());
$container = $plugin->getContainer();
// Always installed with Composer (there's no release zip), which manages updates.
$plugin
    ->add(new DisablePluginUpdateCheck())
    ->add(new DisablePluginAutoUpdates())
    ->add($container->get(ServiceProvider::UPGRADE_PROVIDER))
    ->add($container->get(ServiceProvider::TASK_LOADER))
    ->add(new Heartbeat($container))
    ->addOnConditionDeferred(
        DispatchTasks::class,
        static fn(): bool => defined('\WP_CLI') && WP_CLI && class_exists('\WP_CLI'),
        deferred_tag: 'plugins_loaded',
        tag: 'init',
        admin_only: false,
        args: [$container]
    )
    ->addOnHook(DbUpgrade::class, 'admin_menu', admin_only: true)
    ->addOnHook(TaskCountCheck::class, 'admin_menu', admin_only: true)
    ->add(new WeeklyCleanup($container));

add_action('plugins_loaded', $plugin->initialize(...), 5);
