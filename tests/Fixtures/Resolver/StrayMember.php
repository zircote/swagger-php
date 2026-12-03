<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

// nothing references it, and nothing extends it
class StrayMember
{
    #[OA\Property]
    public int $count;
}
