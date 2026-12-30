<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Attributes as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'two', type: 'array', items: new OA\Items(type: 'array', items: new OA\Items(type: 'integer'))),
    new OA\Property(property: 'three', type: 'array', items: new OA\Items(type: 'array', items: new OA\Items(type: 'array', items: new OA\Items(type: 'integer')))),
    new OA\Property(property: 'either', type: 'array', items: new OA\Items(anyOf: [new OA\Items(type: 'string'), new OA\Items(type: 'integer')])),
])]
class NestedItems
{
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Spec as OAS;

#[OAS\Schema(properties: [
    'two' => new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'array', items: new OAS\Schema(type: 'integer'))),
    'three' => new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'array', items: new OAS\Schema\Items(type: 'integer'))),
    'either' => new OAS\Schema\Items(anyOf: [new OAS\Schema(type: 'string'), new OAS\Schema(type: 'integer')]),
])]
class NestedItems
{
}

?>
