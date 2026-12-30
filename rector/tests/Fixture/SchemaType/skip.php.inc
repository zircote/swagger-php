<?php

namespace OpenApi\Rector\Tests\Fixture\SchemaType;

use OpenApi\Spec as OAS;

class PageParameter extends OAS\Parameter\Query
{
}

class Skip
{
    #[OAS\Schema(type: 'integer')]
    public int $sibling;

    #[OAS\Parameter\Query(name: 'example', schema: new OAS\Schema(type: 'integer', example: 1))]
    #[OAS\Parameter\Query(name: 'custom', schema: new OAS\Schema(type: 'string', format: 'custom'))]
    #[OAS\Parameter\Query(name: 'mismatch', schema: new OAS\Schema(type: 'number', format: 'int64'))]
    #[OAS\Parameter\Query(name: 'format', schema: new OAS\Schema(format: 'int64'))]
    #[OAS\Parameter\Query(name: 'types', schema: new OAS\Schema(type: ['string', 'null']))]
    #[OAS\Parameter\Query(name: 'array', schema: new OAS\Schema\Items(type: 'integer'))]
    #[PageParameter(name: 'page', schema: new OAS\Schema(type: 'integer'))]
    public function list(): void
    {
    }
}
