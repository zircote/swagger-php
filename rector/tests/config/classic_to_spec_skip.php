<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

use OpenApi\Rector\SchemaTypeRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withSets([__DIR__ . '/../../set/classic-to-spec.php'])
    ->withSkip([SchemaTypeRector::class]);
