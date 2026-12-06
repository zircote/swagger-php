<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Utils;

use OpenApi\Tests\Fixtures\Utils\AliasedConstructor;
use OpenApi\Tests\Fixtures\Utils\PromotedChild;
use OpenApi\Tests\Fixtures\Utils\PromotedMembers;
use OpenApi\Tests\Fixtures\Utils\Suit;
use OpenApi\Type\TypeResolver;
use OpenApi\Utils\ClassReflector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClassReflectorTest extends TestCase
{
    /**
     * @return iterable<string, array{\Reflector, class-string|null}>
     */
    public static function reflectors(): iterable
    {
        $class = new \ReflectionClass(PromotedMembers::class);

        yield 'class' => [$class, PromotedMembers::class];
        yield 'method' => [new \ReflectionMethod(PromotedMembers::class, '__construct'), PromotedMembers::class];
        yield 'property' => [new \ReflectionProperty(PromotedMembers::class, 'declared'), PromotedMembers::class];
        yield 'constant' => [new \ReflectionClassConstant(PromotedMembers::class, 'LIMIT'), PromotedMembers::class];
        yield 'method parameter' => [new \ReflectionParameter([PromotedMembers::class, '__construct'], 'plain'), PromotedMembers::class];
        yield 'trait property, in the using class' => [new \ReflectionProperty(AliasedConstructor::class, 'fromTrait'), AliasedConstructor::class];
        yield 'inherited promoted property, in the parent' => [new \ReflectionProperty(PromotedChild::class, 'promoted'), PromotedMembers::class];
        yield 'enum case' => [new \ReflectionEnumBackedCase(Suit::class, 'Hearts'), Suit::class];
        yield 'function parameter' => [new \ReflectionParameter('strlen', 0), null];
        yield 'function' => [new \ReflectionFunction('strlen'), null];
    }

    /**
     * @param class-string|null $expected
     */
    #[DataProvider('reflectors')]
    public function testClassOfIsTheClassOrTheDeclaringClass(\Reflector $reflector, ?string $expected): void
    {
        $this->assertSame($expected, ClassReflector::classOf($reflector)?->getName());
    }

    public function testAPromotedParameterAndItsPropertyFindEachOther(): void
    {
        $parameter = new \ReflectionParameter([PromotedMembers::class, '__construct'], 'promoted');

        $property = ClassReflector::promotedProperty($parameter);
        $this->assertInstanceOf(\ReflectionProperty::class, $property);
        $this->assertSame('promoted', $property->getName());

        $this->assertSame('promoted', ClassReflector::promotedParameter($property)?->getName());
    }

    public function testAnInheritedPromotedPropertyFindsTheParentsParameter(): void
    {
        $property = new \ReflectionProperty(PromotedChild::class, 'promoted');

        $this->assertSame(PromotedMembers::class, ClassReflector::promotedParameter($property)?->getDeclaringClass()?->getName());
    }

    /**
     * The class's own constructor does not declare the property, so its `@param` is not the
     * property's type; the property's own docblock is.
     */
    public function testAPromotedPropertyWhoseConstructorIsAliasedAwayIsTypedFromItsOwnDocblock(): void
    {
        $property = new \ReflectionProperty(AliasedConstructor::class, 'tags');

        $this->assertTrue($property->isPromoted());
        $this->assertNull(ClassReflector::promotedParameter($property));
        $this->assertSame('list<string>', (string) (new TypeResolver())->getDocblockType($property));
    }

    public function testMembersThatAreNotPromotedHaveNoCounterpart(): void
    {
        $this->assertNull(ClassReflector::promotedProperty(new \ReflectionParameter([PromotedMembers::class, '__construct'], 'plain')));
        $this->assertNull(ClassReflector::promotedParameter(new \ReflectionProperty(PromotedMembers::class, 'declared')));
    }
}
