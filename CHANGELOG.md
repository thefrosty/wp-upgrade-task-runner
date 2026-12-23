# Change Log
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [3.1.2] - 2026-12-23
### Fixed
- CLI: `wp upgrade-task-runner run` rejects an empty `--task` value or `--no-task` instead of running
  every pending task. Surrounding whitespace is trimmed from the class name
  [#126](https://github.com/thefrosty/wp-upgrade-task-runner/pull/126).

### Changed
- `symfony/http-foundation` is no longer required directly, `thefrosty/wp-utilities` brings it
  [#125](https://github.com/thefrosty/wp-upgrade-task-runner/pull/125).
- Dev: the coverage check comes from `thefrosty/wp-utilities-dev`
  [#127](https://github.com/thefrosty/wp-upgrade-task-runner/pull/127).

## [3.1.1] - 2026-12-16
### Fixed
- CLI: `wp upgrade-task-runner run` no longer declares its own `--user` option, which WP-CLI warned conflicts with
  its global `--user`. The task is saved as run by the user passed with the global `--user` (resolved with
  WP-CLI's user fetcher, so it now also accepts a login or email), or by `0` without it, as before
  [#118](https://github.com/thefrosty/wp-upgrade-task-runner/pull/118).

### Changed
- Dev: PHPCS uses the shared `TheFrostyCodingStandard` (`thefrosty/coding-standard`), replacing the repo's own
  ruleset and its individual sniff dependencies, and the code is fixed to pass it
  [#115](https://github.com/thefrosty/wp-upgrade-task-runner/pull/115),
  [#116](https://github.com/thefrosty/wp-upgrade-task-runner/pull/116). The only runtime change: `wp
  upgrade-task-runner list` catches any `Throwable` (not just `Exception`) when parsing a saved completed date.

## [3.1.0] - 2026-12-08
### Changed
- Requires `thefrosty/wp-utilities` `^4.4` [#113](https://github.com/thefrosty/wp-upgrade-task-runner/pull/113).
- WordPress.org auto-updates are now turned off too (`DisablePluginAutoUpdates`), alongside the update check: the
  plugin is always installed with Composer, which manages its updates
  [#113](https://github.com/thefrosty/wp-upgrade-task-runner/pull/113).
- Dev: `wp-cli/wp-cli-bundle` `^3.0` [#112](https://github.com/thefrosty/wp-upgrade-task-runner/pull/112).

## [3.0.2] - 2026-12-06
### Fixed
- TypeError on the settings page with exactly one registered task: `do_action()` unwraps a first argument that's
  an array of one object, so `TAG_SETTINGS_PAGE_LOADED` listeners got the model instead of the array; it's now
  fired with `do_action_ref_array()` [#107](https://github.com/thefrosty/wp-upgrade-task-runner/issues/107).
- "Serialization of '...@anonymous' is not allowed" when running a task registered as an anonymous class: the cron
  event's arg was the whole `UpgradeModel`, task object included, and cron args are serialized. Tasks are now
  scheduled on one hook, `TaskSchedule::HOOK` (`wp_upgrade_task_runner/run_task`), with scalar args (the task's
  option key & user ID), and looked up by key when the event runs. The `$class` argument of `scheduleEvent()` &
  `clearScheduledEvent()` is no longer used. Events scheduled by 3.0.x before updating still run
  [#110](https://github.com/thefrosty/wp-upgrade-task-runner/issues/110).

### Changed
- `ExampleMigrationTask`'s `DATE`, `DESCRIPTION` & `TITLE` constants are typed `string`; task classes can type
  theirs the same way. `AbstractTaskRunner`'s stay untyped, since typing them would be a fatal error for every
  existing task that declares them untyped.

## [3.0.1] - 2026-12-06
### Fixed
- The "Upgrade Task DB needs to be updated" notice showed on every install (fresh ones included) and clicking it
  did nothing: it showed whenever no DB version was saved, but the upgrade only ran when one *was* saved. It now
  only shows while the option holds v1 entries; otherwise the DB version is recorded quietly. The upgrade keeps
  v2 entries, and archives v1 entries for unregistered tasks (instead of dropping them).
- The weekly & task-count cleanups no longer archive v1 entries before `DbUpgrade` converts them.

## [3.0.0] - 2026-12-06
### Breaking
- PHP minimum version is now `8.4` (WordPress `6.9`+).
- Requires `thefrosty/wp-utilities` `^4.3.1`; Pimple is replaced with a PSR-11 container (`php-di/php-di`).
  - `ServiceProvider` now extends `TheFrosty\WpUtilities\Plugin\DefaultServiceProvider` and is registered with
    `$plugin->addServiceProvider()`.
  - `Upgrade`, `UpgradesListTable` and `Cli\DispatchTasks` take a `Psr\Container\ContainerInterface`
    (was `Pimple\Container`); use `$container->get()` instead of `$container[]`.
  - `ServiceProvider::HTTP_FOUNDATION_REQUEST` is deprecated, use `DefaultServiceProvider::REQUEST`.
- `AbstractUpgrade::maybeRunUpgrade()` now type-hints `array $models`; its nonce constants are typed `?string`.
- `TaskLoader::currentScreenCheck()` (and its `current_screen` hook) was removed; it never did anything.
- `symfony/http-foundation` `^8.1.11`.
- CLI: running tasks is now `wp upgrade-task-runner run` (was `wp upgrade-task-runner`), with the same `--task`
  & `--user` options, so the command can also have a `list` subcommand.

### Added
- CLI: `wp upgrade-task-runner list` lists the registered tasks with their status (`--status`, `--fields`,
  `--format`) [#85](https://github.com/thefrosty/wp-upgrade-task-runner/issues/85).
- Live task status on the admin page via the Heartbeat API: a scheduled task's row updates as it goes from
  scheduled to running to completed, without a reload. Tasks can report their steps with
  `AbstractTaskRunner::reportProgress($model, $message, $percent)`
  [#8](https://github.com/thefrosty/wp-upgrade-task-runner/issues/8).
- `assets/upgrades.js` is plain JavaScript (no jQuery); it uses `fetch()` and the Heartbeat's `wp.hooks` actions.
- Long task descriptions open in a native `<dialog>`; `assets/dialog.js` and the jQuery UI Dialog dependency are
  removed. Descriptions are now escaped (`wp_kses_post()`; the shortened preview is plain text).
- Weekly cleanup: once a week, on an admin page load by a user who can run tasks, completed tasks that are no
  longer registered are archived to the legacy option (`Option::OPTION_LEGACY`), keeping the pending count right.
  Disable it with the `wp_upgrade_task_runner/weekly_cleanup` filter; `wp_upgrade_task_runner/tasks_archived`
  fires with the archived keys [#2](https://github.com/thefrosty/wp-upgrade-task-runner/issues/2).
- `Option::archiveUnregistered()` & `Option::getLegacyOptions()` (shared by the weekly cleanup & `TaskCountCheck`).

### Changed
- Code updated to PHP 8.4: typed class constants, constructor property promotion, `readonly` properties,
  `match`, `array_find()`, first-class callables, `new` without parentheses, `DateTimeImmutable`.
- `TaskLoader::registerFields()` is now public, replacing the reflection calls in AJAX & CLI.
- Required `UpgradeModel` fields must be non-null; invalid tasks are skipped instead of registering `null` fields.
- Dev dependencies: PHPUnit `^11.1` (tests extend PHPUnit's `TestCase`, not `WP_UnitTestCase`, which doesn't
  support PHPUnit 10+), `yoast/phpunit-polyfills` `^4.0`, `wpcs` `^3.1`, and Rector `^2.8` (`composer refactor`).
  CI runs PHPCS on PHP 8.4 & 8.5 and PHPUnit on 8.4.

### Fixed
- The admin page never showed a task as scheduled after a reload (the scheduled check didn't match the event's
  args).
- AJAX "Run" requests never verified their nonce (the check was inverted and read the wrong request key).
- `wp_register_style()` was passed `VERSION` as its dependencies array.
- Completed tasks were still hooked to their cron event (`array_key_exists()` on a list of class names).
- The "Run" button for a task could pick the wrong task when no title matched (`array_search()` returning `false`).
- `TaskCountCheck` could wipe all saved tasks when no tasks are registered.
- `DbUpgrade` errored on saved options that don't match a registered task.
- Escape the "executed" column title attribute.

## [2.6.0] - 2022-02-28
- Fix: Add `--user` flag as option for CLI request, defaulting to `0` to avoid error on completed model.
- Update: Dependencies updated to latest version.
  - WordPress to 5.9.1.
  - PHPUnit to ^9.
  - Update composer to support Composer version 2.2.x.

## [2.5.1] - 2021-11-02
- Fix: Add `--user` flag as option for CLI request, defaulting to `0` to avoid error on completed model.

## [2.5.0] - 2021-11-01
- Update: PHP minimum version is now `7.4`.
- Change: The CLI command to run all tasks is now: `$ wp upgrade-task-runner`.
  - Add new flag to run specific task: $ wp upgrade-task-runner --task=Fully\\Qualified\\Name`
- Fix: Conditional loading of the CLI Dispatcher class is now differed until `init`, which avoids some
  PHP errors. 

## [2.4.3] - 2021-01-04
- Fix: Make sure `UpdateModel` implements `Countable`.
- Fix: Make sure `TaskCountCheck` checks for existing model arrays in array search.
- Add missing version to root plugin file.

## [2.4.0] - 2020-12-16
- Fix: Cannot inherit previously-inherited or override constant DATE from interface

## [2.3.0] - 2020-09-25
- Update thefrosty/wp-utilities requirement from ^1.7 to ^2.0 [#32](https://github.com/thefrosty/wp-upgrade-task-runner/pull/32)
- Update dealerdirect/phpcodesniffer-composer-installer requirement from ^0.4.3 to ^0.7.0 [#21](https://github.com/thefrosty/wp-upgrade-task-runner/pull/21)

## [2.2.1] - 2020-08-13
- Add check in JS for run link confirmation callback. 

## [2.2.0] - 2020-08-10
- [NEW] Bumped "Requires at least" to WordPress 5.4.
- [NEW] Bumped "tested up to" to WordPress 5.5.
- JS should now show event scheduled after clicking "run".
- If deprecated or old tasks are removed from registration but exist in the DB, a new cleanup task can be run.
- Add role cap checks (filterable) to view the settings page (tasks) and run tasks.
   * `Upgrade::TAG_VIEW_SETTINGS_PAGE_CAP` defaults to `list_users` 
   * `Upgrade::TAG_UPGRADE_TASKS_CAP` defaults to `promote_users` 
- Add public method for `UpgradesListTable` in `TaskRunner\Upgrade`.
   * Change response on AJAX action to include scheduled cron event object data (passed to JS). 
   * Allow negative task count to show warning and allow internal re-count task (notice count).
- Move shared "upgrade" code into abstraction.
   * Introduce new task count upgrade class for when old tasks are removed from the codebase but exist in the DB.

## [2.1.2] - 2020-04-21
- Update Symfony HTTP Foundation

## [2.1.1] - 2020-01-31
### Fixes
- Fix inconsistencies with WordPress' do_action modifying the args passed in as an array of objects into 
the object when the array count is only 1.

## [2.1.0] - 2020-01-09
### Updates
- Added wp-cli command to run all registered tasks not already run.
    * Use `$ wp wp-upgrade-task-runner`

## [2.0.0] - 2019-12-03
## Breaking changes
- **Bump PHP requirement >= 7.3**.
- **Bump WordPress requirement >= 5.1**.
### Updates
- Update the PHP and WordPress versions in Travis.
- Remove the PHPMD library.
- Update the gitattributes to ignore /vendor and itself.
- Update minimum PHP version, upgrade symfony/http-foundation to version 4.2.12 or later or version 5.
- Bump PHP Unit and WP PHP Unit.
- Remove PHPMD in composer scripts and bin/.
- Adding new Option class for settings integrations.
- Cleanup of the Service Provider since a factory isn't needed in a DI model.
### Changes
- All tasks need to be their `clearScheduledEvent` method to be updated, 
see [ExampleMigrationTask.php](src/Tasks/ExampleMigrationTask.php), as a second param is now required to pass in
the `UpgradeModel`, which is injected into the `dispatch` method.

## [1.3.0] - 2019-11-25
- Make sure WordPress' option for `timezone_string` returns a string, update to use helper method which will call
WordPress's new `wp_timezone_string` if available (WordPress >= 5.3) otherwise uses it's code. Fixes #9.

## [1.2.1] - 2019-03-07
- Allow Symfony Http Foundation 4.

## [1.2.0] - 2019-03-07
- Ready for public release.
### Fixed
- Loading of classes now initiated on plugins_loaded priority 5 instead of conditional checks for admin and AJAX.
- Removed string check on tasks array key checks.

## [1.1.3] - 2019-03-07
### Fixed
- getOption not loading. Moved from `UpgradesListTable` to `Upgrade` and renamed to getOptions.

## [1.1.2] - 2019-03-07
### Fixed
- Moved `getNonceKeyValue` method from `UpgradesListTable` to `Upgrade` since UpgradesListTable is no longer loaded outside
the dashboard (settings) page, which causes a null return value on AJAX requests stopping the execution and throwing
a 500 server error.
- Added version value to all registered assets.

## [1.1.1] - 2019-03-06
### Fixed
- Add missing CSS file, and update location of registered scripts and styles pointing to incorrect directory.

## [1.1.0] - 2019-03-06
### Fixed
- Rewrite to fix errors during initial rewrite for inclusion of WP_List_Table class called too early in container provider.

## [1.0.0] - 2019-02-27
- Version 1.0.0 released tag. (reverted to to errors)

## [0.1.0] - 2019-02-13
- Initial release (fork from project).
