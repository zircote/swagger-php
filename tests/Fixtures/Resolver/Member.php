<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

// no marker on the class: a reference to it stands for one
class Member
{
    #[OA\Property(schema: new OA\Schema(type: 'object'))]
    public ?array $perm;
}
