<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

/**
 * Properties whose classes only their docblocks name.
 */
#[OA\Schema(component: 'Rack')]
class Rack
{
    /** @var list<Manufacturer> */
    #[OA\Property(property: 'makers')]
    public array $makers;

    /** @var array{listing: Catalogue, count: int} */
    #[OA\Property(property: 'summary')]
    public array $summary;

    /** @var Pallet|Crate|null */
    #[OA\Property(property: 'load')]
    public ?object $load;
}
