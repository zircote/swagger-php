<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

#[OA\Schema(component: 'Vessel')]
class Vessel
{
    #[OA\Property]
    public Skipper $skipper;

    /** @var list<Vessel> */
    #[OA\Property]
    public array $convoy;
}
