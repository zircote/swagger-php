<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Type;

use OpenApi\Spec as OA;
use OpenApi\Type\TypeResolver;
use PHPUnit\Framework\TestCase;

final class TypeResolverPropertyTest extends TestCase
{
    public function testAPropertyResolvesToTheTypeOfItsMember(): void
    {
        $holder = new class () {
            public ?string $name = null;
        };
        $property = (new OA\Property())->setReflector(new \ReflectionProperty($holder, 'name'));

        $resolved = (new TypeResolver())->resolveProperty($property);

        $this->assertSame('string', $resolved?->type);
        $this->assertTrue($resolved->nullable);
    }

    public function testAPropertyWithoutAMemberResolvesToNull(): void
    {
        $typeResolver = new TypeResolver();

        $this->assertNull($typeResolver->resolveProperty(new OA\Property()));
        $this->assertNull($typeResolver->resolveProperty((new OA\Property())->setReflector(new \ReflectionClass(\stdClass::class))));
    }
}
