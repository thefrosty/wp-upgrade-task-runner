<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner\Upgrade;

use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\Tests\WpUpgradeTaskRunner\WpUnitTestCase;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModelFactory;
use TheFrosty\WpUpgradeTaskRunner\Option;
use TheFrosty\WpUpgradeTaskRunner\Tasks\ExampleMigrationTask;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use TheFrosty\WpUpgradeTaskRunner\Upgrade\DbUpgrade;
use function delete_option;
use function ob_get_clean;
use function ob_start;
use function sanitize_title;
use function update_option;
use function wp_set_current_user;
use const TheFrosty\WpUpgradeTaskRunner\VERSION;

/**
 * Class DbUpgradeTest
 * @package TheFrosty\Tests\WpUpgradeTaskRunner\Upgrade
 */
#[CoversClass(DbUpgrade::class)]
#[CoversClass(Option::class)]
class DbUpgradeTest extends WpUnitTestCase
{

    private const string NOTICE = 'The Upgrade Task DB needs to be updated';
    private const string V1_DATE = '2019-03-06 12:00:00';
    private const string REMOVED_TASK_KEY = 'a-removed-task';
    private const string OPTION_VERSION = Upgrade::OPTION_NAME . '_version';

    private DbUpgrade $db_upgrade;

    private UpgradeModel $model;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->db_upgrade = new DbUpgrade();
        $model = UpgradeModelFactory::createModel([
            UpgradeModel::FIELD_DATE => ExampleMigrationTask::DATE,
            UpgradeModel::FIELD_TITLE => ExampleMigrationTask::TITLE,
            UpgradeModel::FIELD_DESCRIPTION => ExampleMigrationTask::DESCRIPTION,
            UpgradeModel::FIELD_TASK_RUNNER => new ExampleMigrationTask(),
        ]);
        self::assertInstanceOf(UpgradeModel::class, $model);
        $this->model = $model;
        wp_set_current_user($this->createUser('administrator'));
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        delete_option(Upgrade::OPTION_NAME);
        delete_option(self::OPTION_VERSION);
        delete_option(Option::OPTION_LEGACY);
        parent::tearDown();
    }

    /**
     * A fresh install has nothing to upgrade: no notice, and the DB version is recorded.
     */
    public function testFreshInstall(): void
    {
        $this->assertSame('', Option::getVersion());

        $this->assertStringNotContainsString(self::NOTICE, $this->loadSettingsPage());
        $this->assertSame(VERSION, Option::getVersion());
    }

    /**
     * An install already on the v2 format (e.g. 2.x, where the notice was never clicked) gets no notice either.
     */
    public function testV2Data(): void
    {
        Option::updateOption([Option::getOptionKey($this->model) => $this->getV2Entry(self::V1_DATE)]);

        $this->assertFalse(Option::hasV1Entries());
        $this->assertStringNotContainsString(self::NOTICE, $this->loadSettingsPage());
        $this->assertSame(VERSION, Option::getVersion());
    }

    /**
     * v1 data shows the notice, and the cleanups leave it alone until it's converted.
     */
    public function testV1DataShowsNotice(): void
    {
        Option::updateOption([sanitize_title(ExampleMigrationTask::TITLE) => self::V1_DATE]);

        $this->assertTrue(Option::hasV1Entries());
        $this->assertStringContainsString(self::NOTICE, $this->loadSettingsPage());
        $this->assertSame('', Option::getVersion());
        $this->assertSame([], Option::archiveUnregistered([$this->model]));
    }

    /**
     * Converting: v1 entries of registered tasks become v2, v2 entries are kept, unknown v1 entries are archived.
     */
    public function testUpgrade(): void
    {
        $v2_key = 'some-other-task';
        Option::updateOption([
            sanitize_title(ExampleMigrationTask::TITLE) => self::V1_DATE,
            self::REMOVED_TASK_KEY => self::V1_DATE,
            $v2_key => $this->getV2Entry('now'),
        ]);
        update_option(Option::OPTION_LEGACY, ['older' => 'kept'], false);
        $this->loadSettingsPage();

        $this->getReflection($this->db_upgrade)->getMethod('upgradeVOneToVTwo')->invoke($this->db_upgrade);

        $this->assertSame(
            [
                Option::getOptionKey($this->model) => $this->getV2Entry(self::V1_DATE),
                $v2_key => $this->getV2Entry('now'),
            ],
            Option::getOptions()
        );
        $this->assertSame(['older' => 'kept', self::REMOVED_TASK_KEY => self::V1_DATE], Option::getLegacyOptions());
        $this->assertFalse(Option::hasV1Entries());
        $this->assertSame(VERSION, Option::getVersion());
    }

    /**
     * Fire the settings page hooks (as `Upgrade::maybeExecute()` & the settings view do) and return the output.
     * @return string
     */
    private function loadSettingsPage(): string
    {
        $request = new Request(['page' => Upgrade::MENU_SLUG]);
        $reflection = $this->getReflection($this->db_upgrade);
        $reflection->getMethod('maybeRunUpgrade')->invoke($this->db_upgrade, [$this->model], $request);
        ob_start();
        $reflection->getMethod('renderUpdateNag')->invoke($this->db_upgrade);

        return (string)ob_get_clean();
    }

    /**
     * A v2 entry for the example task.
     * @param string $date
     * @return array{date: string, task_runner: string, user: int}
     */
    private function getV2Entry(string $date): array
    {
        return [
            Option::SETTING_DATE => $date,
            Option::SETTING_TASK_RUNNER => ExampleMigrationTask::class,
            Option::SETTING_USER => 0,
        ];
    }
}
