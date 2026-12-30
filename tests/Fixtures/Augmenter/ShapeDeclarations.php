<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Augmenter;

use OpenApi\Spec as OA;

#[OA\Schema(component: 'ShapeDeclarations')]
class ShapeDeclarations
{
    /**
     * @var array{k: int, j?: string}
     */
    #[OA\Property(schema: new OA\Schema(required: ['j']))]
    public array $explicitRequired;

    /**
     * @var array{k: int, j?: string}
     */
    #[OA\Property(schema: new OA\Schema(properties: [new OA\Property(property: 'j', schema: new OA\Schema(maxLength: 3))]))]
    public array $declaredProperties;
}
