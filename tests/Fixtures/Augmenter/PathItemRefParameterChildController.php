<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Augmenter;

use OpenApi\Spec as OA;

#[OA\PathItem(prefix: '/users', parameters: [
    new OA\Parameter(ref: '#/components/parameters/Trace'),
])]
class PathItemRefParameterChildController extends PathItemRefParameterBaseController
{
}
