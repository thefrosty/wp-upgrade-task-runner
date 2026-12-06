<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner;

use PHPUnit\Framework\Attributes\CoversClass;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Tasks\ExampleMigrationTask;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use TheFrosty\WpUpgradeTaskRunner\UpgradesListTable;
use function class_exists;
use function set_current_screen;
use function str_repeat;
use const ABSPATH;

/**
 * Class UpgradesListTableTest
 * @package TheFrosty\Tests\WpUpgradeTaskRunner
 */
#[CoversClass(UpgradesListTable::class)]
class UpgradesListTableTest extends WpUnitTestCase
{

    private const string SCREEN = 'dashboard_page_' . Upgrade::MENU_SLUG;

    private UpgradesListTable $list_table;

    /**
     * Set up.
     */
    public function setUp(): void
    {
        parent::setUp();
        if (!class_exists('WP_List_Table')) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
        }
        $GLOBALS['hook_suffix'] = self::SCREEN;
        set_current_screen(self::SCREEN);
        $this->list_table = new UpgradesListTable($this->container);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        unset($GLOBALS['hook_suffix']);
        parent::tearDown();
    }

    /**
     * A short description is shown in full (as post HTML), with no dialog.
     */
    public function testShortDescription(): void
    {
        $html = $this->buildDescription('A <strong>short</strong> description.<script>alert(1)</script>');

        $this->assertStringContainsString('A <strong>short</strong> description.', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<dialog', $html);
    }

    /**
     * A long description is shortened (as plain text) with a button that opens a native dialog.
     */
    public function testLongDescription(): void
    {
        $html = $this->buildDescription('<em>Long</em> ' . str_repeat('description ', 30) . '<script>x</script>');

        $this->assertStringContainsString('class="button-link open-upgrade-task-dialog"', $html);
        $this->assertMatchesRegularExpression(
            '/data-dialog="(upgrade-task-dialog-[^"]+)".*<dialog id="\1" class="upgrade-task-dialog"/s',
            $html
        );
        $this->assertStringContainsString('<form method="dialog">', $html);
        $this->assertStringContainsString('<p><em>Long</em>', $html);
        $this->assertStringStartsWith('Long description', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    /**
     * Call the (private) description builder for a task with the given description.
     * @param string $description
     * @return string
     */
    private function buildDescription(string $description): string
    {
        $model = new UpgradeModel([
            UpgradeModel::FIELD_DATE => ExampleMigrationTask::DATE,
            UpgradeModel::FIELD_TITLE => ExampleMigrationTask::TITLE,
            UpgradeModel::FIELD_DESCRIPTION => $description,
            UpgradeModel::FIELD_TASK_RUNNER => new ExampleMigrationTask(),
        ]);

        return $this->getReflection($this->list_table)
            ->getMethod('buildDescription')
            ->invoke($this->list_table, $model);
    }
}
