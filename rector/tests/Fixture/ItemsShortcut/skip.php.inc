<?php

namespace OpenApi\Rector\Tests\Fixture\ItemsShortcut;

use OpenApi\Spec as OA;

#[OA\Schema(properties: [
    // nullable belongs to the array; on an Items it would move into the items
    new OA\Property(property: 'a', schema: new OA\Schema(type: 'array', nullable: true, items: new OA\Schema\Items(type: 'integer'))),
    // a description on the items would move up to the array
    new OA\Property(property: 'b', schema: new OA\Schema(type: 'array', items: new OA\Schema\Items(type: 'integer', description: 'An id'))),
    // a plain item schema is not an Items
    new OA\Property(property: 'c', schema: new OA\Schema(type: 'array', items: new OA\Schema(type: 'integer'))),
    // not an array
    new OA\Property(property: 'd', schema: new OA\Schema(type: 'object', items: new OA\Schema\Items(type: 'integer'))),
    // an array of arrays
    new OA\Property(property: 'e', schema: new OA\Schema(type: 'array', items: new OA\Schema\Items(items: new OA\Schema(type: 'integer')))),
    // an array of arrays, the inner one short already
    new OA\Property(property: 'f', schema: new OA\Schema(type: 'array', items: new OA\Schema(type: 'array', items: new OA\Schema\Items(type: 'integer')))),
])]
class Skip
{
    // a written type is the whole type; an Items would take null and the item type from PHP
    #[OA\Property(schema: new OA\Schema(type: 'array', items: new OA\Schema\Items(type: 'string')))]
    public ?array $tags;

    #[OA\Schema(type: 'array', items: new OA\Schema\Items(type: 'string'))]
    public ?array $names;

    public function __construct(
        #[OA\Property(schema: new OA\Schema(type: 'array', items: new OA\Schema\Items(type: 'string')))]
        public ?array $promoted,
    ) {
    }
}

?>
