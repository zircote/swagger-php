<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Generics;

use OpenApi\Spec as OA;

/**
 * @template T
 */
#[OA\Schema]
class Parcel
{
    use Tracked;

    /** @var T */
    #[OA\Property]
    public $content;
}
