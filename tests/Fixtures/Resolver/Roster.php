<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

#[OA\Info(title: 'Roster', version: '1.0.0')]
#[OA\Schema]
class Roster
{
    #[OA\Property]
    public string $title;

    // implies a schema of the same short name, which gives way
    #[OA\Property]
    public Clash\Roster $other;
}
