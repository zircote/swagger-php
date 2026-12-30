<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSetSkip;

use OpenApi\Attributes as OA;

#[OA\Schema(properties: [
    new OA\Property(property: 'id', type: 'integer'),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
])]
class LongTypes
{
    #[OA\Get(path: '/items', parameters: [
        new OA\QueryParameter(name: 'page', schema: new OA\Schema(type: 'integer')),
    ])]
    public function list(): void
    {
    }
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSetSkip;

use OpenApi\Spec as OAS;

#[OAS\Schema(properties: [
    'id' => new OAS\Schema(type: 'integer'),
    'created_at' => new OAS\Schema(type: 'string', format: 'date-time'),
])]
class LongTypes
{
    #[OAS\Operation\Get(path: '/items', parameters: [
        new OAS\Parameter\Query(name: 'page', schema: new OAS\Schema(type: 'integer')),
    ])]
    public function list(): void
    {
    }
}

?>
