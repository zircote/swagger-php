<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Specification;
use OpenApi\Utils\PipeInterface;

/**
 * Marks every path parameter that does not say otherwise as required.
 *
 * @deprecated since 7.14, removed in 8.0 - use {@see PathItems}, which marks them
 *
 * @implements PipeInterface<Specification>
 */
class PathParameters implements PipeInterface
{
    public function __construct()
    {
        trigger_deprecation('zircote/swagger-php', '7.14', '%s is deprecated and will be removed in 8.0; use %s', self::class, PathItems::class);
    }

    public function __invoke(mixed $payload): mixed
    {
        // a PathItems that does only this part, kept private so a lookup by PathItems does not find it
        (new class () extends PathItems {
            public function only(Specification $specification): void
            {
                $this->requirePathParameters($specification);
            }
        })->only($payload);

        return null;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Resolve;
    }
}
