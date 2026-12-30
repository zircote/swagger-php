<?php

namespace OpenApi\Rector\Tests\Fixture\KeyedProperties;

use OpenApi\Spec as OA;

// two properties share a name: keys cannot repeat
#[OA\Schema(properties: [
    new OA\Property(property: 'id', schema: new OA\Schema(type: 'integer')),
    new OA\Property(property: 'id', schema: new OA\Schema(type: 'string')),
])]
class SharedName
{
}

// the shared name counts where one of the two would stay a property anyway
#[OA\Schema(properties: [
    new OA\Property(property: 'id', schema: new OA\Schema(type: 'integer')),
    new OA\Property(property: 'id', required: true, schema: new OA\Schema(type: 'string')),
])]
class SharedNameKept
{
}

// a property with more than its schema, and a subclass
#[OA\Schema(properties: [
    new OA\Property(property: 'id', required: true, schema: new OA\Schema(type: 'integer')),
    new OA\Property\Encoded(property: 'file', schema: new OA\Schema(type: 'string')),
])]
class More
{
}

// a list keyed in part already is the author's own
#[OA\Schema(properties: [
    'id' => OA\Type::Integer,
    new OA\Property(property: 'name', schema: new OA\Schema(type: 'string')),
])]
class Mixed
{
}

?>
