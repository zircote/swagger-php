<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Specification;
use OpenApi\Utils\PipeInterface;

/**
 * Expands the placeholders in an explicit operationId.
 *
 * @deprecated since 7.14, removed in 8.0 - use {@see OperationIds}, which expands them; set its `generate` to `false` to keep the
 *             templates without generated ids
 *
 * @implements PipeInterface<Specification>
 */
class OperationIdTemplates implements PipeInterface
{
    public function __construct()
    {
        trigger_deprecation('zircote/swagger-php', '7.14', '%s is deprecated and will be removed in 8.0; use %s', self::class, OperationIds::class);
    }

    public function __invoke(mixed $payload): mixed
    {
        // a OperationIds that does only this part, kept private so a lookup by OperationIds does not find it
        (new class () extends OperationIds {
            public function only(Specification $specification): void
            {
                $this->expandTemplates($specification);
            }
        })->only($payload);

        return null;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Augment;
    }
}
