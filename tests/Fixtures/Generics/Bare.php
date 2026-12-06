<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Generics;

/**
 * A generic class without a schema of its own.
 *
 * @template T
 */
class Bare
{
    /** @var T */
    public $data;
}
