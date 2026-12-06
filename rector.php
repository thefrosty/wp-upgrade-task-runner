<?php

declare(strict_types=1);

use Rector\CodingStyle\Rector\ClassLike\NewlineBetweenClassLikeStmtsRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\Config\RectorConfig;
use Rector\Exception\Configuration\InvalidConfigurationException;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;

try {
    return RectorConfig::configure()
        ->withPaths([
            __DIR__ . '/src',
            __DIR__ . '/upgrade-task-runner.php',
        ])
        ->withPhpSets(php84: true)
        ->withPreparedSets(
            typeDeclarationDocblocks: true,
            privatization: true,
            earlyReturn: true,
        )
        ->withSkip([
            // Hook callbacks are registered as `[$this, 'method']` so HooksTrait can map/remove them.
            ArrayToFirstClassCallableRector::class,
            FunctionFirstClassCallableRector::class,
            NewlineBetweenClassLikeStmtsRector::class,
        ])
        ->withCodeQualityLevel(10)
        ->withDeadCodeLevel(8)
        ->withImportNames(importDocBlockNames: false)
        ->withTypeCoverageLevel(10);
} catch (InvalidConfigurationException) {
    // Don't do anything.
}
