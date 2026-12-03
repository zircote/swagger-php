<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

#[OA\Schema(component: 'Team')]
class Team
{
    #[OA\Property]
    public Member $lead;

    #[OA\Property(schema: new OA\Schema\Ref(Member::class))]
    public mixed $deputy;
}
