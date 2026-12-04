<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Specification;
use OpenApi\Utils\PipeInterface;

/**
 * Keys the named components beside a class's own, so the class name means its own one.
 *
 * @deprecated since 7.14, removed in 8.0 - use {@see Names}, which keys components before it names them
 *
 * @implements PipeInterface<Specification>
 */
class ComponentKeys implements PipeInterface
{
    public function __construct()
    {
        trigger_deprecation('zircote/swagger-php', '7.14', '%s is deprecated and will be removed in 8.0; use %s', self::class, Names::class);
    }

    public function __invoke(mixed $payload): mixed
    {
        // a Names that does only this part, kept private so a lookup by Names does not find it
        (new class () extends Names {
            public function only(Specification $specification): void
            {
                $this->keyComponents($specification);
            }
        })->only($payload);

        return null;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Resolve;
    }
}
