<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

// no marker on the class, but a schema extends it
class BaseRecord
{
    #[OA\Property]
    public int $id;
}
