<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Utils;

/**
 * Takes a promoted property from a trait, and a constructor of its own that does not declare it.
 */
class AliasedConstructor
{
    use PromotingTrait {
        __construct as traitConstructor;
    }

    public function __construct()
    {
        $this->traitConstructor();
    }
}
