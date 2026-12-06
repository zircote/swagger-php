<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

/**
 * A property whose docblock names a class the document does not use: its items are written out
 * with a ref of their own.
 */
#[OA\Schema(component: 'Quay')]
class Quay
{
    /** @var list<Pallet> */
    #[OA\Property(property: 'goods', schema: new OA\Schema(items: new OA\Schema(ref: Manufacturer::class)))]
    public array $goods;
}
