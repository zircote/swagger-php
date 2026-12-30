<?php

namespace OpenApi\Rector\Tests\Fixture\ItemsShortcut;

use OpenApi\Spec as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'ids', schema: new OA\Schema(type: 'array', items: new OA\Schema\Items(type: 'integer'))),
    new OA\Property(property: 'tags', schema: new OA\Schema(type: 'array', description: 'Tag names', minItems: 1, items: new OA\Schema\Items(type: 'string', example: 'gin'))),
    new OA\Property(property: 'pets', schema: new OA\Schema(items: new OA\Schema\Items(ref: Pet::class))),
])]
class Bar
{
}

#[OA\Schema(type: 'array', items: new OA\Schema\Items(type: 'string'))]
class Names
{
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\ItemsShortcut;

use OpenApi\Spec as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'ids', schema: new OA\Schema\Items(type: 'integer')),
    new OA\Property(property: 'tags', schema: new OA\Schema\Items(type: 'string', example: 'gin', description: 'Tag names', minItems: 1)),
    new OA\Property(property: 'pets', schema: new OA\Schema\Items(ref: Pet::class)),
])]
class Bar
{
}

#[OA\Schema\Items(type: 'string')]
class Names
{
}

?>
