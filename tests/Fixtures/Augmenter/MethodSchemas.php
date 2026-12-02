<?php declare(strict_types=1);

/*
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Augmenter;

use OpenApi\Spec as OA;

#[OA\Components]
class MethodSchemas
{
    // a framework's signature names classes that are no components
    #[OA\Schema(component: 'FrameworkUnion')]
    public function toArray(mixed $request): array|\JsonSerializable|\Countable
    {
        return [];
    }

    // a plain array says nothing about its keys
    #[OA\Schema(component: 'PlainArray')]
    public function plain(): array
    {
        return [];
    }

    /**
     * @return array{id: int, name?: string, owner: int}
     */
    #[OA\Schema(component: 'DeclaredProperties', properties: [
        new OA\Property(property: 'id', required: false),
        new OA\Property(property: 'name', required: true),
        new OA\Property(property: 'owner', schema: new OA\Schema(ref: '#/components/schemas/RefTarget')),
    ])]
    public function declared(): array
    {
        return [];
    }
}
