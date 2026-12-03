<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Fixtures\Scratch;

use OpenApi\Attributes as OAT;

#[OAT\Schema]
class MethodProperty
{
    /**
     * The identifier.
     */
    #[OAT\Property(property: 'id')]
    public function getId(): int
    {
        return 0;
    }

    // a method supplies no name, so `property` is required here
    #[OAT\Property(property: 'name')]
    public function getName(): ?string
    {
        return null;
    }
}

// a schema on a method is typed from the return type; a declared property keeps what it says and
// takes its type from the shape
class MethodPropertyShape
{
    /**
     * @return array{id: int, label?: non-empty-string, owner: MethodProperty, parts: list<MethodPropertyPart>, tags: list<string>}
     */
    #[OAT\Schema(schema: 'MethodPropertyShape', properties: [new OAT\Property(property: 'label', description: 'Shown in lists')])]
    public function toArray(): array
    {
        return [];
    }
}

// the only component of its class, so the class means it
class MethodPropertyPart
{
    /**
     * @return array{sku: string}
     */
    #[OAT\Schema(schema: 'MethodPropertyPart')]
    public function toArray(): array
    {
        return [];
    }
}

#[OAT\Info(
    title: 'Method Property Scratch',
    version: '1.0'
)]
#[OAT\Get(
    path: '/api/endpoint',
    description: 'An endpoint',
    operationId: 'getMethodProperty',
    responses: [new OAT\Response(response: 200, description: 'OK')]
)]
class MethodPropertyEndpoint
{
}
