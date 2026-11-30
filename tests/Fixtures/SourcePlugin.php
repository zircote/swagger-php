<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures;

use OpenApi\Builder\Hooks;
use OpenApi\Contracts\PluginInterface;

/**
 * Adds `UnreferencedSchema` as a source, as a framework plugin adds the classes its router names.
 */
class SourcePlugin implements PluginInterface
{
    public function configure(Hooks $hooks, array $config): void
    {
        $hooks->addSource(new \ReflectionClass(UnreferencedSchema::class));
    }
}
