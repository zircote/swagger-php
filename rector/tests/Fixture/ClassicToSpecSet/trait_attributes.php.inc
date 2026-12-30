<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Attributes as OA;

#[OA\Schema(required: ['id'], properties: [new OA\Property(property: 'id', type: 'integer', readOnly: true)])]
trait TraitWithProperties
{
}

#[OA\Schema(type: 'array', items: new OA\Items(type: 'integer'))]
trait TraitWithItems
{
}

#[OA\Schema(null, 'Positional')]
trait TraitWithPositionalArguments
{
}

#[OA\OpenApi(openapi: '3.1.0', info: new OA\Info(title: 'API', version: '1.0'))]
trait TraitWithRoot
{
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\ClassicToSpecSet;

use OpenApi\Spec as OAS;

#[OAS\Schema(required: ['id'], properties: ['id' => new OAS\Schema(type: 'integer', readOnly: true)])]
trait TraitWithProperties
{
}

#[OAS\Schema\Items(type: 'integer')]
trait TraitWithItems
{
}

#[OAS\Schema(ref: null, schema: 'Positional')]
trait TraitWithPositionalArguments
{
}

#[OAS\OpenApi(version: '3.1.0'), OAS\Info(title: 'API', version: '1.0')]
trait TraitWithRoot
{
}

?>
