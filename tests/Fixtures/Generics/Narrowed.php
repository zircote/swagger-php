<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Generics;

/**
 * Uses of a generic class with type arguments that narrow a builtin.
 */
class Narrowed
{
    /** @var Envelope<positive-int> */
    public Envelope $count;

    /** @var Envelope<list<non-empty-string>> */
    public Envelope $names;
}
