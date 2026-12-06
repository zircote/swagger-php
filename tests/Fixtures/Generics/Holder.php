<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Generics;

use OpenApi\Spec as OA;

/**
 * Uses of a generic class: two copies, one argument that is no class, and the plain class.
 */
#[OA\Schema]
class Holder
{
    /** @var Envelope<Customer> */
    #[OA\Property]
    public Envelope $customer;

    /** @var ?Envelope<Order> */
    #[OA\Property]
    public ?Envelope $order;

    /** @var Envelope<int> */
    #[OA\Property]
    public Envelope $count;

    #[OA\Property]
    public Envelope $plain;
}
