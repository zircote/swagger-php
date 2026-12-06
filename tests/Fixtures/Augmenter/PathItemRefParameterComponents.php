<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Augmenter;

use OpenApi\Spec as OA;

#[OA\Components(parameters: [
    new OA\Parameter\Header(component: 'Tenant', name: 'X-Tenant'),
    new OA\Parameter\Header(component: 'TenantV2', name: 'X-Tenant'),
    new OA\Parameter\Header(component: 'Locale', name: 'Accept-Language'),
    new OA\Parameter\Header(component: 'Trace', name: 'X-Trace'),
])]
class PathItemRefParameterComponents
{
}
