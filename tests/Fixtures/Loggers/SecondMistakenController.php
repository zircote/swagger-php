<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Loggers;

use OpenApi\Spec as OA;

#[OA\PathItem(prefix: '/second')]
class SecondMistakenController extends MistakenBaseController
{
}
