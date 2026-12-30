<?php

namespace OpenApi\Rector\Tests\Fixture\ItemsToSchema;

use OpenApi\Attributes as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'grid', type: 'array', items: new OA\Items(type: 'array', items: new OA\Items(type: 'integer'))),
    new OA\Property(property: 'either', anyOf: [new OA\Items(type: 'string'), new OA\Schema(type: 'integer')]),
    new OA\Property(property: 'other', not: new OA\Items(type: 'string')),
])]
class Nested
{
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\ItemsToSchema;

use OpenApi\Attributes as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'grid', type: 'array', items: new OA\Items(type: 'array', items: new \OpenApi\Attributes\Schema(type: 'integer'))),
    new OA\Property(property: 'either', anyOf: [new \OpenApi\Attributes\Schema(type: 'string'), new OA\Schema(type: 'integer')]),
    new OA\Property(property: 'other', not: new \OpenApi\Attributes\Schema(type: 'string')),
])]
class Nested
{
}

?>
