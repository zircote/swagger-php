<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Attributes as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'rows', description: 'Rows', type: 'array', items: new OA\Items(properties: [
        new OA\Property(property: 'id', type: 'integer'),
        new OA\Property(property: 'tags', type: 'array', items: new OA\Items(type: 'string')),
    ], type: 'object')),
])]
class KeyedPropertiesOfItems
{
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Spec as OAS;

#[OAS\Schema(properties: [
    'rows' => new OAS\Schema\Items(properties: [
        'id' => OAS\Type::Integer,
        'tags' => new OAS\Schema\Items(type: 'string'),
    ], type: 'object', description: 'Rows'),
])]
class KeyedPropertiesOfItems
{
}

?>
