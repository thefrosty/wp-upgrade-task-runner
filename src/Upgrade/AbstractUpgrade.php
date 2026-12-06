<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Upgrade;

use LogicException;
use Symfony\Component\HttpFoundation\Request;
use TheFrosty\WpUpgradeTaskRunner\Upgrade;
use TheFrosty\WpUtilities\Plugin\HooksTrait;
use TheFrosty\WpUtilities\Plugin\WpHooksInterface;
use function apply_filters;
use function current_user_can;

/**
 * Class AbstractUpgrade
 * @package TheFrosty\WpUpgradeTaskRunner\Upgrade
 *
 * phpcs:disable SlevomatCodingStandard.Classes.SuperfluousAbstractClassNaming.SuperfluousPrefix
 */
abstract class AbstractUpgrade implements WpHooksInterface
{

    use HooksTrait;

    public const ?string NONCE_ACTION = null;
    public const ?string NONCE_NAME = null;

    /**
     * Array of UpgradeModel objects.
     * @var \TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel[] $models
     */
    protected array $models = [];

    /**
     * Request object.
     * @var Request|null $request
     */
    protected ?Request $request = null;

    /**
     * AbstractUpgrade constructor.
     * @throws LogicException When the nonce constants aren't defined.
     */
    public function __construct()
    {
        if (static::NONCE_ACTION === null || static::NONCE_NAME === null) {
            throw new LogicException('Undefined constants.');
        }
    }

    /**
     * Add class hooks.
     */
    public function addHooks(): void
    {
        $this->addAction(Upgrade::TAG_SETTINGS_PAGE_LOADED, [$this, 'maybeRunUpgrade'], 10, 2);
        $this->addAction(Upgrade::UPGRADES_LIST_TABLE_ACTION, [$this, 'renderUpdateNag']);
    }

    /**
     * Update the DB.
     * @param \TheFrosty\WpUpgradeTaskRunner\Models\UpgradeModel[] $models
     * @param Request $request
     */
    abstract protected function maybeRunUpgrade(array $models, Request $request): void;

    /**
     * Render the update nag HTML.
     */
    abstract protected function renderUpdateNag(): void;

    /**
     * Should the update nag render? The current user must be able to run tasks, on the task runner page.
     * @return bool
     */
    protected function canRenderUpdateNag(): bool
    {
        return current_user_can(apply_filters(Upgrade::TAG_UPGRADE_TASKS_CAP, 'promote_users')) &&
            $this->request?->query->getString('page') === Upgrade::MENU_SLUG;
    }
}
