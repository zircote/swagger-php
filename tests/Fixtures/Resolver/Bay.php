<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

/**
 * Properties whose schemas write out part of the type and leave the classes to their docblocks.
 */
#[OA\Schema(component: 'Bay')]
class Bay
{
    /** @var list<Manufacturer> */
    #[OA\Property(property: 'makers', schema: new OA\Schema(items: new OA\Schema(description: 'A maker')))]
    public array $makers;

    /** @var array{listing: Catalogue, count: int} */
    #[OA\Property(property: 'summary', schema: new OA\Schema(properties: [new OA\Property(property: 'count', schema: new OA\Schema(description: 'How many'))]))]
    public array $summary;
}
