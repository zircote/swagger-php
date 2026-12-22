<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Type;

use OpenApi\OpenApiException;
use OpenApi\Specification\ComponentKey;
use OpenApi\Tests\Fixtures\Augmenter\DocblockTypes;
use OpenApi\Tests\Fixtures\Augmenter\ReturnTypes;
use OpenApi\Tests\Fixtures\Generics\Customer;
use OpenApi\Tests\Fixtures\Generics\Envelope;
use OpenApi\Tests\Fixtures\Generics\Parcel;
use OpenApi\Type\TypeResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\TypeInfo\TypeContext\TypeContextFactory;

final class TypeResolverTypeExpressionTest extends TestCase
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
        $first = $resolver->resolveTypeExpression('Label', $inTrait);
        $second = $resolver->resolveTypeExpression('Label', $inClass);
        $again = $resolver->resolveTypeExpression('Label', $inTrait);

        $this->assertSame(DocblockTypes\Traits\Label::class, $first?->type);
        $this->assertSame(DocblockTypes\Label::class, $second?->type);
        $this->assertSame(DocblockTypes\Traits\Label::class, $again?->type);
    }

    public function testAFullyQualifiedNameKeepsItsLeadingBackslash(): void
    {
        $resolver = new TypeResolver();
        $context = new \ReflectionClass(DocblockTypes\Member::class);

        $this->assertSame(DocblockTypes\Traits\Label::class, $resolver->resolveTypeExpression('\\' . DocblockTypes\Traits\Label::class, $context)?->type);
    }

    public function testAnOwnerBindsTheTemplatesOfTheClassTheTypeIsReadIn(): void
    {
        $resolver = new TypeResolver();
        $envelope = new \ReflectionClass(Envelope::class);

        $bound = $resolver->resolveTypeExpression('T', $envelope, new ComponentKey(Envelope::class, typeArguments: [Customer::class]));
        // another class's copy binds nothing here
        $unbound = $resolver->resolveTypeExpression('T', $envelope, new ComponentKey(Parcel::class, typeArguments: [Customer::class]));

        $this->assertSame(Customer::class, $bound?->type);
        $this->assertNotSame(Customer::class, $unbound?->type);
    }

    public function testATypeTheResolverFailsOnIsAnExceptionEachTimeItIsAsked(): void
    {
        $resolver = new TypeResolver();

        foreach ([1, 2] as $attempt) {
            try {
                $resolver->resolveTypeExpression('array<');
                $this->fail("attempt {$attempt} resolved");
            } catch (OpenApiException $exception) {
                $this->assertSame('"array<" is no type the resolver supports', $exception->getMessage());
                $this->assertInstanceOf(\Throwable::class, $exception->getPrevious());
            }
        }
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function returnTypesProvider(): iterable
    {
        $customer = '\\' . Customer::class;
        $envelope = '\\' . Envelope::class;
        $namespace = '\\OpenApi\\Tests\\Fixtures\\Augmenter\\';

        yield 'docblock' => ['customers', "list<{$customer}>"];
        yield 'declared' => ['customer', "{$customer}|null"];
        yield 'narrowed' => ['label', 'non-empty-string'];
        yield 'nullable where declared' => ['envelope', "{$envelope}<{$customer}>|null"];
        // type-info writes the keys of a shape sorted
        yield 'shape' => ['shape', "array{'status': {$namespace}BackedStringEnum, 'target': {$namespace}RefTarget}"];
        yield 'class string' => ['customerClass', "class-string<{$customer}>"];
        yield 'none' => ['untyped', null];
    }

    #[DataProvider('returnTypesProvider')]
    public function testAMembersTypeAsATypeExpressionReadsBackAsTheMembersType(string $method, ?string $expected): void
    {
        $resolver = new TypeResolver();
        $reflector = new \ReflectionMethod(ReturnTypes::class, $method);

        $expression = $resolver->typeExpressionOf($reflector);

        $this->assertSame($expected, $expression);
        if ($expression !== null) {
            // read in the member's own class, where a name without its leading backslash would resolve against the namespace
            $this->assertEquals($resolver->resolve($reflector), $resolver->resolveTypeExpression($expression, $reflector));
        }
    }
}
