<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Generics;

/**
 * A generic class with a docblock type the resolver cannot read.
 *
 * @template T
 */
class Broken
{
    /** @var NoSuchClass */
    public $data;
}
