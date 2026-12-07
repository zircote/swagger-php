<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Type;

use OpenApi\Specification\ComponentKey;
use OpenApi\Tests\Concerns\ExpectsLogEntries;
use OpenApi\Tests\Fixtures\Generics\Broken;
use OpenApi\Tests\Fixtures\Generics\Customer;
use OpenApi\Tests\Fixtures\Generics\Envelope;
use OpenApi\Tests\Fixtures\Generics\Holder;
use OpenApi\Tests\Fixtures\Generics\Narrowed;
use OpenApi\Tests\Fixtures\Generics\Order;
use OpenApi\Tests\Fixtures\Generics\Parcel;
use OpenApi\Type\TypeResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\TypeInfo\Type;

final class TypeResolverBindingTest extends TestCase
{
    use ExpectsLogEntries;

    public function testACopyBindsTheTemplatesOfItsClass(): void
    {
        $resolver = new TypeResolver();
        $owner = $this->copy(Customer::class);

        $this->assertSame(Customer::class, $resolver->resolve(new \ReflectionProperty(Envelope::class, 'data'), $owner)?->type);
        $this->assertSame(Customer::class, $resolver->resolve(new \ReflectionProperty(Envelope::class, 'history'), $owner)?->items?->type);
    }

    public function testEachOwnerHasAnAnswerOfItsOwn(): void
    {
        $resolver = new TypeResolver();
        $data = new \ReflectionProperty(Envelope::class, 'data');

        $this->assertSame(Customer::class, $resolver->resolve($data, $this->copy(Customer::class))?->type);
        $this->assertSame(Order::class, $resolver->resolve($data, $this->copy(Order::class))?->type);
        $this->assertNotSame(Customer::class, $resolver->resolve($data)?->type);
        $this->assertNotSame(Customer::class, $resolver->resolve($data, new ComponentKey(Envelope::class))?->type);
    }

    public function testAMemberOfAnotherClassIsNotBound(): void
    {
        $resolver = new TypeResolver();
        $customer = new \ReflectionProperty(Holder::class, 'customer');

        $this->assertEquals($resolver->resolve($customer), $resolver->resolve($customer, $this->copy(Order::class)));
    }

    public function testAMemberATraitAddsIsNotBound(): void
    {
        $resolver = new TypeResolver();
        $owner = new ComponentKey(Parcel::class, typeArguments: [Type::object(Customer::class)]);
        $tracked = new \ReflectionProperty(Parcel::class, 'tracked');

        $this->assertSame(Customer::class, $resolver->resolve(new \ReflectionProperty(Parcel::class, 'content'), $owner)?->type);
        $this->assertEquals($resolver->resolve($tracked), $resolver->resolve($tracked, $owner));
    }

    public function testAUseOfAGenericClassKeepsItsTypeArguments(): void
    {
        $resolver = new TypeResolver();

        $customer = $resolver->resolve(new \ReflectionProperty(Holder::class, 'customer'));
        $this->assertSame(Envelope::class, $customer?->type);
        $this->assertEquals([Type::object(Customer::class)], $customer->typeArguments);

        $this->assertNull($resolver->resolve(new \ReflectionProperty(Holder::class, 'plain'))?->typeArguments);
    }

    public function testATypeArgumentThatNarrowsABuiltinIsTheBuiltin(): void
    {
        $resolver = new TypeResolver();

        $count = $resolver->resolve(new \ReflectionProperty(Narrowed::class, 'count'));
        $this->assertEquals([Type::int()], $count?->typeArguments);

        $names = $resolver->resolve(new \ReflectionProperty(Narrowed::class, 'names'));
        $this->assertEquals([Type::list(Type::string())], $names?->typeArguments);
    }

    public function testAGenericClassUsingItselfWithItsTemplateIsPlain(): void
    {
        $resolver = new TypeResolver();
        $next = new \ReflectionProperty(Envelope::class, 'next');

        $plain = $resolver->resolve($next)?->oneOf[0] ?? $resolver->resolve($next);
        $this->assertNull($plain?->typeArguments);

        $bound = $resolver->resolve($next, $this->copy(Customer::class));
        $this->assertEquals([Type::object(Customer::class)], $bound?->typeArguments);
    }

    public function testADocblockIsReportedOnceForAllOwners(): void
    {
        $resolver = new TypeResolver();
        $resolver->setLogger($this->trackingLogger());
        $this->expectLogEntry('Property ' . Broken::class . '::$data has an unsupported docblock type "NoSuchClass", ignored', 'warning');

        $data = new \ReflectionProperty(Broken::class, 'data');
        $resolver->resolve($data);
        $resolver->resolve($data, new ComponentKey(Broken::class, typeArguments: [Type::object(Customer::class)]));
        $resolver->resolve($data, new ComponentKey(Broken::class, typeArguments: [Type::object(Order::class)]));
    }

    public function testAFunctionsDocblockTypeIsRead(): void
    {
        /** @param list<string> $names */
        $closure = static fn (array $names): array => $names;

        $resolved = (new TypeResolver())->resolve(new \ReflectionParameter($closure, 'names'));

        $this->assertSame('array', $resolved?->type);
        $this->assertSame('string', $resolved->items?->type);
    }

    public function testTheTemplatesOfAClassAreInOrder(): void
    {
        $resolver = new TypeResolver();

        $this->assertSame(['T'], $resolver->templatesOf(Envelope::class));
        $this->assertSame([], $resolver->templatesOf(Customer::class));
        $this->assertSame([], $resolver->templatesOf('NoSuchClass'));
    }

    /**
     * @param class-string $class
     */
    private function copy(string $class): ComponentKey
    {
        return new ComponentKey(Envelope::class, typeArguments: [Type::object($class)]);
    }
}
