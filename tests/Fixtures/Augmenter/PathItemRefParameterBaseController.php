<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Augmenter;

use OpenApi\Spec as OA;

#[OA\PathItem(prefix: '/api', parameters: [
    new OA\Parameter(ref: '#/components/parameters/Tenant'),
    new OA\Parameter(ref: '#/components/parameters/Locale'),
])]
class PathItemRefParameterBaseController
{
}
