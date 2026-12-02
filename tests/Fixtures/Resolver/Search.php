<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Resolver;

use OpenApi\Spec as OA;

// a parameter is nothing a schema holds, so it stays out of the implied one
class Search
{
    #[OA\Property]
    public string $term;

    public function find(#[OA\Parameter(name: 'q', in: 'query')] string $q): void
    {
    }
}
