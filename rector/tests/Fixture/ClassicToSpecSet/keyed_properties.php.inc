<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Attributes as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'name', type: 'string', nullable: true, example: 'gin'),
    new OA\Property(property: 'owner', type: Owner::class),
    new OA\Property(property: 'size', type: 'long'),
    new OA\Property(property: 'pet', schema: '#/components/schemas/Pet'),
    new OA\Property(property: 'keeper', schema: Owner::class),
    new OA\Property(property: 'code', type: ['string', 'integer']),
    new OA\Property(property: 'file', type: 'string', format: 'binary'),
])]
class KeyedBar
{
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Spec as OAS;

#[OAS\Schema(properties: [
    'id' => OAS\Type::Integer,
    'name' => new OAS\Schema(type: 'string', nullable: true, example: 'gin'),
    'owner' => new OAS\Schema(ref: Owner::class),
    'size' => new OAS\Schema(type: 'integer', format: 'int64'),
    new OAS\Property(property: 'pet', schema: new OAS\Schema(ref: '#/components/schemas/Pet')),
    new OAS\Property(property: 'keeper', schema: new OAS\Schema(ref: Owner::class)),
    'code' => new OAS\Schema(type: ['string', 'integer']),
    'file' => new OAS\Schema(type: 'string', format: 'binary'),
])]
class KeyedBar
{
}

?>
