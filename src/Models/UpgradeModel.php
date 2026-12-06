<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Models;

use Countable;
use DateTime;
use DateTimeInterface;
use TheFrosty\WpUpgradeTaskRunner\Api\TaskRunnerInterface;
use TheFrosty\WpUpgradeTaskRunner\Exceptions\Exception;
use TheFrosty\WpUtilities\Models\BaseModel;
use function array_diff;
use function array_filter;
use function array_keys;
use function count;
use function get_option;
use function implode;
use function sprintf;

/**
 * Class UpgradeModel
 *
 * @package TheFrosty\WpUpgradeTaskRunner
 */
class UpgradeModel extends BaseModel implements Countable, UpgradeModelInterface
{

    public const string FIELD_DATE = 'date';
    public const string FIELD_TITLE = 'title';
    public const string FIELD_USER_ID = 'user_id';
    public const string FIELD_DESCRIPTION = 'description';
    public const string FIELD_TASK_RUNNER = 'task_runner';
    private const array REQUIRED_FIELDS = [
        self::FIELD_DATE,
        self::FIELD_TITLE,
        self::FIELD_DESCRIPTION,
        self::FIELD_TASK_RUNNER,
    ];

    /**
     * Model fields.
     * @var array<int, array<string, mixed>> $model
     */
    private array $model = [];

    /**
     * DateTime object of the creation date.
     *
     * @var DateTime $date
     */
    private DateTime $date;

    /**
     * The title of the migration/upgrade.
     *
     * @var string $title
     */
    private string $title;

    /**
     * The user ID who initiated the task.
     *
     * @var int $user_id
     */
    private int $user_id = 0;

    /**
     * The description of the migration/upgrade.
     *
     * @var string $description
     */
    private string $description;

    /**
     * The TaskRunnerInterface object.
     *
     * @var TaskRunnerInterface $task_runner
     */
    private TaskRunnerInterface $task_runner;

    /**
     * UpgradeModel constructor.
     *
     * @param array $fields Incoming fields.
     * @throws Exception When the $fields array is missing required fields.
     */
    public function __construct(array $fields)
    {
        if (!$this->hasRequiredFields($fields)) {
            throw new Exception(
                sprintf('Required fields are missing: `%s`', implode(', ', self::REQUIRED_FIELDS))
            );
        }

        $this->model[] = $fields;
        parent::__construct($fields);
    }

    /**
     * Return the count.
     * @return int
     */
    public function count(): int
    {
        return count($this->model);
    }

    /**
     * Set the date/time field.
     *
     * @return string[]
     */
    public function getDateTimeFields(): array
    {
        return [self::FIELD_DATE];
    }

    /**
     * Returns date formatted according to given format.
     * @param string|null $format Defaults to `DateTimeInterface::ATOM`; null uses the site's date format.
     * @return string
     */
    public function getDateFormat(?string $format = DateTimeInterface::ATOM): string
    {
        return $this->date->format($format ?? (string)get_option('date_format'));
    }

    /**
     * Get the DateTime object of the upgrade (creation) date.
     * @return DateTime
     */
    public function getDate(): DateTime
    {
        return $this->date;
    }

    /**
     * Set the upgrade (creation) date.
     * @param DateTime $date
     */
    public function setDate(DateTime $date): void
    {
        $this->date = $date;
    }

    /**
     * Get the title of the migration/upgrade.
     * @return string
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Set the title of the migration/upgrade.
     * @param string $title
     */
    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    /**
     * Get the user ID who initiated the task.
     * @return int
     */
    public function getUserId(): int
    {
        return $this->user_id;
    }

    /**
     * Set the user ID who initiated the task.
     * @param int $user_id
     */
    public function setUserId(int $user_id): void
    {
        $this->user_id = $user_id;
    }

    /**
     * Get the description of the migration/upgrade.
     * @return string
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Set the description of the migration/upgrade.
     * @param string $description
     */
    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    /**
     * Get the task runner.
     * @return TaskRunnerInterface
     */
    public function getTaskRunner(): TaskRunnerInterface
    {
        return $this->task_runner;
    }

    /**
     * Set the task runner.
     * @param TaskRunnerInterface $task_runner
     */
    public function setTaskRunner(TaskRunnerInterface $task_runner): void
    {
        $this->task_runner = $task_runner;
    }

    /**
     * Check if the incoming fields contain every required field (with a non-null value).
     *
     * @param array $fields Incoming fields.
     * @return bool
     */
    protected function hasRequiredFields(array $fields): bool
    {
        $provided = array_keys(array_filter($fields, static fn(mixed $value): bool => $value !== null));

        return array_diff(self::REQUIRED_FIELDS, $provided) === [];
    }
}
