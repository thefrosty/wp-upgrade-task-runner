<?php

declare(strict_types=1);

namespace TheFrosty\Tests\WpUpgradeTaskRunner\Models;

use DateTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use TheFrosty\Tests\WpUpgradeTaskRunner\WpUnitTestCase;
use TheFrosty\WpUpgradeTaskRunner\Exceptions\Exception;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModelFactory;
use TheFrosty\WpUpgradeTaskRunner\Tasks\ExampleMigrationTask;

/**
 * Class UpgradeModelTest
 * @package TheFrosty\Tests\WpUpgradeTaskRunner\Models
 */
#[CoversClass(UpgradeModel::class)]
#[CoversClass(UpgradeModelFactory::class)]
class UpgradeModelTest extends WpUnitTestCase
{

    /**
     * Test a model is populated from valid fields.
     */
    public function testCreateModel(): void
    {
        $runner = new ExampleMigrationTask();
        $model = UpgradeModelFactory::createModel(self::getFields());

        $this->assertInstanceOf(UpgradeModel::class, $model);
        $this->assertInstanceOf(DateTime::class, $model->getDate());
        $this->assertSame(ExampleMigrationTask::DATE, $model->getDate()->format('Y-m-d'));
        $this->assertSame(ExampleMigrationTask::TITLE, $model->getTitle());
        $this->assertSame(ExampleMigrationTask::DESCRIPTION, $model->getDescription());
        $this->assertSame($runner::class, $model->getTaskRunner()::class);
        $this->assertSame(0, $model->getUserId());
        $this->assertCount(1, $model);
    }

    /**
     * Test a missing (or null) required field throws, and the factory returns null.
     * @param string $field
     */
    #[DataProvider('requiredFieldsProvider')]
    public function testMissingRequiredField(string $field): void
    {
        $fields = self::getFields();
        $this->assertNull(UpgradeModelFactory::createModel([...$fields, $field => null]));

        unset($fields[$field]);
        $this->assertNull(UpgradeModelFactory::createModel($fields));

        $this->expectException(Exception::class);
        new UpgradeModel($fields);
    }

    /**
     * Required fields.
     * @return array<string, array{string}>
     */
    public static function requiredFieldsProvider(): array
    {
        return [
            UpgradeModel::FIELD_DATE => [UpgradeModel::FIELD_DATE],
            UpgradeModel::FIELD_TITLE => [UpgradeModel::FIELD_TITLE],
            UpgradeModel::FIELD_DESCRIPTION => [UpgradeModel::FIELD_DESCRIPTION],
            UpgradeModel::FIELD_TASK_RUNNER => [UpgradeModel::FIELD_TASK_RUNNER],
        ];
    }

    /**
     * Valid model fields.
     * @return array<string, mixed>
     */
    private static function getFields(): array
    {
        return [
            UpgradeModel::FIELD_DATE => ExampleMigrationTask::DATE,
            UpgradeModel::FIELD_TITLE => ExampleMigrationTask::TITLE,
            UpgradeModel::FIELD_DESCRIPTION => ExampleMigrationTask::DESCRIPTION,
            UpgradeModel::FIELD_TASK_RUNNER => new ExampleMigrationTask(),
        ];
    }
}
