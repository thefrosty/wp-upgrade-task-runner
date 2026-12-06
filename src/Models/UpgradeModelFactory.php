<?php

declare(strict_types=1);

namespace TheFrosty\WpUpgradeTaskRunner\Models;

use TheFrosty\WpUpgradeTaskRunner\Exceptions\Exception;

/**
 * Class UpgradeModelFactory
 * @package TheFrosty\WpUpgradeTaskRunner\Models
 */
final class UpgradeModelFactory
{

    /**
     * Create an UpgradeModel.
     *
     * @param array $fields Incoming fields.
     * @return UpgradeModel|null UpgradeModel on success, null when missing required fields.
     */
    public static function createModel(array $fields): ?UpgradeModel
    {
        try {
            return new UpgradeModel($fields);
        } catch (Exception) {
            return null;
        }
    }
}
