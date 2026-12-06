<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Loggers;

use OpenApi\Spec as OA;

/**
 * One operation with two mistakes, inherited by two controllers.
 */
abstract class MistakenBaseController
{
    #[OA\Operation\Get(path: '')]
    #[OA\Response(response: 200, description: 'The item', summary: 'Written without a $ref')]
    #[OA\Response(response: 404, ref: NoSuchResponse::class)]
    public function getItem(): void
    {
    }
}
