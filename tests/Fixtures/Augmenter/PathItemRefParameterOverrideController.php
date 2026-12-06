<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Augmenter;

use OpenApi\Spec as OA;

#[OA\PathItem(prefix: '/orders', parameters: [
    new OA\Parameter(ref: '#/components/parameters/TenantV2'),
])]
class PathItemRefParameterOverrideController extends PathItemRefParameterBaseController
{
}
