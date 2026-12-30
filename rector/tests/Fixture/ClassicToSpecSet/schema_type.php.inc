<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Attributes as OA;

class SchemaType
{
    #[OA\Property(type: 'integer')]
    public int $id;

    #[OA\Get(path: '/items', parameters: [
        new OA\QueryParameter(name: 'page', schema: new OA\Schema(type: 'integer')),
        new OA\QueryParameter(name: 'alias', schema: new OA\Schema(type: 'long')),
        new OA\QueryParameter(name: 'limit', schema: new OA\Schema(type: 'integer', maximum: 100)),
    ])]
    public function list(): void
    {
    }
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Spec as OAS;

class SchemaType
{
    #[OAS\Property(schema: OAS\Type::Integer)]
    public int $id;

    #[OAS\Operation\Get(path: '/items', parameters: [
        new OAS\Parameter\Query(name: 'page', schema: OAS\Type::Integer),
        new OAS\Parameter\Query(name: 'alias', schema: OAS\Format::Int64),
        new OAS\Parameter\Query(name: 'limit', schema: new OAS\Schema(type: 'integer', maximum: 100)),
    ])]
    public function list(): void
    {
    }
}

?>
