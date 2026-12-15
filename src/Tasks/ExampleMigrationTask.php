<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Tasks;

use TheFrosty\WpUpgradeTaskRunner\Api\AbstractTaskRunner;
use TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel;
use function error_log;
use function intdiv;
use function sleep;
use function sprintf;

/**
 * Class ExampleMigrationTask
 *
 * @package TheFrosty\WpUpgradeTaskRunner\Tasks
 *
 * phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_error_log
 */
class ExampleMigrationTask extends AbstractTaskRunner
{

    public const string DATE = '2018-05-23';
    public const string DESCRIPTION = 'This is an example upgrade/migration task. It does not do anything 
    except sleep for five seconds before it "completes" its task.';
    public const string TITLE = 'Example Migration Task';
    private const int STEPS = 5;
    private const int STEP_SECONDS = 1;
    private const int PERCENT = 100;

    /**
     * Dispatch the migration task.
     *
     * @param UpgradeModel $model
     */
    public function dispatch(UpgradeModel $model): void
    {
        error_log(sprintf('[Migration] %s is running...', self::class));
        $this->longRunningTask($model);
        $this->clearScheduledEvent(static::class, $model);
        $this->complete($model);
        error_log(sprintf('[Migration] %s completed successfully.', self::class));
    }

    /**
     * Example task that needs to "run", reporting each step (shown live on the admin page).
     *
     * @param UpgradeModel $model
     */
    private function longRunningTask(UpgradeModel $model): void
    {
        for ($step = 1; $step <= self::STEPS; $step++) {
            $this->reportProgress(
                $model,
                sprintf('Step %d of %d', $step, self::STEPS),
                intdiv(($step - 1) * self::PERCENT, self::STEPS)
            );
            sleep(self::STEP_SECONDS);
        }
    }
}
