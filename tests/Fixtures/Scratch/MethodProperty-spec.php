<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Scratch;

use OpenApi\Spec as OA;

#[OA\Schema(component: 'MethodProperty')]
class MethodPropertySpec
{
    /**
     * The identifier.
     */
    #[OA\Property(property: 'id')]
    public function getId(): int
    {
        return 0;
    }

    // a method supplies no name, so `property` is required here
    #[OA\Property(property: 'name')]
    public function getName(): ?string
    {
        return null;
    }
}

// a schema on a method is typed from the return type; a declared property keeps what it says and
// takes its type from the shape
#[OA\Components]
class MethodPropertyShapeSpec
{
    /**
     * @return array{id: int, label?: non-empty-string, owner: MethodPropertySpec, parts: list<MethodPropertyPartSpec>, tags: list<string>}
     */
    #[OA\Schema(component: 'MethodPropertyShape', properties: ['label' => new OA\Schema(description: 'Shown in lists')])]
    public function toArray(): array
    {
        return [];
    }
}

// the only component of its class, so the class means it
#[OA\Components]
class MethodPropertyPartSpec
{
    /**
     * @return array{sku: string}
     */
    #[OA\Schema(component: 'MethodPropertyPart')]
    public function toArray(): array
    {
        return [];
    }
}

#[OA\Info(
    title: 'Method Property Scratch',
    version: '1.0'
)]
#[OA\Operation\Get(
    path: '/api/endpoint',
    description: 'An endpoint',
    operationId: 'getMethodProperty',
)]
#[OA\Response(response: 200, description: 'OK')]
class MethodPropertyEndpointSpec
{
}
