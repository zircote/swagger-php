<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

/**
 * A property whose docblock names a class the document does not use, and that class references
 * itself and another one that references it back.
 */
#[OA\Schema(component: 'Berth')]
class Berth
{
    /** @var list<Vessel> */
    #[OA\Property(property: 'moored', schema: new OA\Schema(items: new OA\Schema(ref: Manufacturer::class)))]
    public array $moored;
}
