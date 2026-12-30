<?php

namespace OpenApi\Rector\Tests\Fixture\SchemaType;

use OpenApi\Spec as OA;

#[OA\Schema(properties: [
    'id' => new OA\Schema(type: 'integer'),
    'created_at' => new OA\Schema(type: 'string', format: 'date-time'),
    'name' => new OA\Schema(type: 'string', example: 'gin'),
    'tags' => new OA\Schema\Items(type: 'string'),
    'owner' => new OA\Schema(type: 'object', properties: ['id' => new OA\Schema(type: 'integer')]),
])]
class Keyed
{
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\SchemaType;

use OpenApi\Spec as OA;

#[OA\Schema(properties: [
    'id' => \OpenApi\Spec\Type::Integer,
    'created_at' => \OpenApi\Spec\Format::DateTime,
    'name' => new OA\Schema(type: 'string', example: 'gin'),
    'tags' => new OA\Schema\Items(type: 'string'),
    'owner' => new OA\Schema(type: 'object', properties: ['id' => \OpenApi\Spec\Type::Integer]),
])]
class Keyed
{
}

?>
