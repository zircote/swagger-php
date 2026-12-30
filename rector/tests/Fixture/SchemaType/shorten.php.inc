<?php

namespace OpenApi\Rector\Tests\Fixture\SchemaType;

use OpenApi\Spec as OAS;

class Shorten
{
    #[OAS\Property(schema: new OAS\Schema(type: 'integer'))]
    public int $id;

    #[OAS\Parameter\Query(name: 'page', schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter\Query(name: 'since', schema: new OAS\Schema(type: 'string', format: 'date-time'))]
    #[OAS\Response(response: 200, headers: [new OAS\Header(header: 'X-Total', schema: new OAS\Schema(type: 'integer'))], content: new OAS\MediaType(mediaType: 'text/plain', schema: new OAS\Schema(type: 'string')))]
    public function list(): void
    {
    }
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\SchemaType;

use OpenApi\Spec as OAS;

class Shorten
{
    #[OAS\Property(schema: \OpenApi\Spec\Type::Integer)]
    public int $id;

    #[OAS\Parameter\Query(name: 'page', schema: \OpenApi\Spec\Type::Integer)]
    #[OAS\Parameter\Query(name: 'since', schema: \OpenApi\Spec\Format::DateTime)]
    #[OAS\Response(response: 200, headers: [new OAS\Header(header: 'X-Total', schema: \OpenApi\Spec\Type::Integer)], content: new OAS\MediaType(mediaType: 'text/plain', schema: \OpenApi\Spec\Type::String))]
    public function list(): void
    {
    }
}

?>
