<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver\Clash;

use OpenApi\Spec as OA;

class Roster
{
    #[OA\Property]
    public string $code;
}
