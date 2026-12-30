<?php

namespace OpenApi\Rector\Tests\Fixture\ItemsToSchema;

use OpenApi\Attributes as OA;
use OpenApi\Spec as OAS;

#[OA\Schema(type: 'array', items: new OA\Items(type: 'string'))]
class DirectlyInASchema
{
}

#[OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'array', items: new OAS\Schema\Items(type: 'string')))]
class AlreadySpec
{
}

#[OAS\Schema(anyOf: [new OAS\Schema\Items(type: 'string')])]
class AlreadySpecInAKeyword
{
}
