<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Type;

use OpenApi\Tests\Fixtures\Augmenter\DocblockTypes;
use OpenApi\Type\TypeResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\TypeInfo\TypeContext\TypeContextFactory;

final class TypeResolverDocblockTypeTest extends TestCase
{
    public function testANameResolvesInTheScopeOfTheReflector(): void
    {
        if (!(new \ReflectionClass(TypeContextFactory::class))->hasMethod('getDeclaringTrait')) {
            $this->markTestSkipped('This version of symfony/type-info reads a trait member in the scope of the class using the trait.');
        }

        $resolver = new TypeResolver();
        $inTrait = new \ReflectionProperty(DocblockTypes\Member::class, 'label');
        $inClass = new \ReflectionClass(DocblockTypes\Member::class);

        // either order: a class and a trait it uses read one name differently
        $first = $resolver->resolveDocblockType('Label', $inTrait);
        $second = $resolver->resolveDocblockType('Label', $inClass);
        $again = $resolver->resolveDocblockType('Label', $inTrait);

        $this->assertSame(DocblockTypes\Traits\Label::class, $first?->type);
        $this->assertSame(DocblockTypes\Label::class, $second?->type);
        $this->assertSame(DocblockTypes\Traits\Label::class, $again?->type);
    }

    public function testAFullyQualifiedNameKeepsItsLeadingBackslash(): void
    {
        $resolver = new TypeResolver();
        $context = new \ReflectionClass(DocblockTypes\Member::class);

        $this->assertSame(DocblockTypes\Traits\Label::class, $resolver->resolveDocblockType('\\' . DocblockTypes\Traits\Label::class, $context)?->type);
    }
}
