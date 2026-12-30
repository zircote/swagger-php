<?php

namespace OpenApi\Rector\Tests\Fixture\KeyedProperties;

use OpenApi\Attributes as OAT;

#[OAT\Schema(properties: [
    new OAT\Property(property: 'name', type: 'string', nullable: true, example: 'gin'),
    new OAT\Property(property: 'id', type: 'integer'),
    new OAT\Property(property: 'owner', type: Owner::class),
    new OAT\Property(property: 'meta', x: ['internal' => true], type: 'object'),
    new OAT\Property('ml', type: 'number', format: 'float', example: 30),
])]
class Classic
{
}

?>
-----
<?php

namespace OpenApi\Rector\Tests\Fixture\KeyedProperties;

use OpenApi\Attributes as OAT;

#[OAT\Schema(properties: [
    'name' => new \OpenApi\Attributes\Schema(type: 'string', nullable: true, example: 'gin'),
    'id' => new \OpenApi\Attributes\Schema(type: 'integer'),
    'owner' => new \OpenApi\Attributes\Schema(type: Owner::class),
    new OAT\Property(property: 'meta', x: ['internal' => true], type: 'object'),
    'ml' => new \OpenApi\Attributes\Schema(type: 'number', format: 'float', example: 30),
])]
class Classic
{
}

?>
