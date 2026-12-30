<?php

namespace OpenApi\Rector\Tests\Fixture\KeyedProperties;

use OpenApi\Spec as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'name', schema: new OA\Schema(type: 'string', example: 'gin')),
    new OA\Property(property: 'id', schema: new OA\Schema(type: 'integer')),
    new OA\Property(property: 'created_at', schema: new OA\Schema(type: 'string', format: 'date-time')),
    new OA\Property(property: 'tags', schema: new OA\Schema\Items(type: 'string')),
    new OA\Property(property: 'legacy', required: false, schema: new OA\Schema(type: 'integer')),
    new OA\Property(property: Bar::NAME, schema: new OA\Schema(type: 'string')),
    new OA\Property(property: 'count', schema: new OA\Schema(type: 'integer', format: 'date-time')),
])]
class Bar
{
    public const NAME = 'label';
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\KeyedProperties;

use OpenApi\Spec as OA;

#[OA\Schema(properties: [
    'name' => new OA\Schema(type: 'string', example: 'gin'),
    'id' => new OA\Schema(type: 'integer'),
    'created_at' => new OA\Schema(type: 'string', format: 'date-time'),
    'tags' => new OA\Schema\Items(type: 'string'),
    new OA\Property(property: 'legacy', required: false, schema: new OA\Schema(type: 'integer')),
    new OA\Property(property: Bar::NAME, schema: new OA\Schema(type: 'string')),
    'count' => new OA\Schema(type: 'integer', format: 'date-time'),
])]
class Bar
{
    public const NAME = 'label';
}

?>
