<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Generics;

use OpenApi\Spec as OA;

/**
 * Uses a generic class with type arguments only, never the plain class.
 */
#[OA\Schema]
class Courier
{
    /** @var Envelope<Customer> */
    #[OA\Property]
    public Envelope $parcel;
}
