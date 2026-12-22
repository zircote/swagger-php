<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests\Resolver;

use OpenApi\Assembler;
use OpenApi\Augmenter;
use OpenApi\Builder;
use OpenApi\Builder\Mode;
use OpenApi\Contracts\KeyResolverInterface;
use OpenApi\Contracts\TypeResolverAwareInterface;
use OpenApi\Loggers\CollectingLogger;
use OpenApi\Resolver;
use OpenApi\Resolver\Concerns\KeyResolverTrait;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentKey;
use OpenApi\Tests\Concerns\ExpectsLogEntries;
use OpenApi\Tests\Fixtures\Generics\Bare;
use OpenApi\Tests\Fixtures\Generics\Courier;
use OpenApi\Tests\Fixtures\Generics\Customer;
use OpenApi\Tests\Fixtures\Generics\Envelope;
use OpenApi\Tests\Fixtures\Generics\Holder;
use OpenApi\Tests\Fixtures\Generics\Order;
use OpenApi\Type\TypeResolver;
use OpenApi\Utils\Pipeline;
use OpenApi\Utils\TypedList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GenericsTest extends TestCase
{
    use ExpectsLogEntries;

    public function testAUseWithTypeArgumentsReferencesACopyWithTheTemplatesBound(): void
    {
        $logger = new CollectingLogger();
        $schemas = $this->build(true, $logger)['components']['schemas'];

        $this->assertSame(['Holder', 'Envelope', 'EnvelopeOf.Customer', 'EnvelopeOf.Order', 'Customer', 'Order'], array_keys($schemas));

        $holder = $schemas['Holder']['properties'];
        $this->assertSame('#/components/schemas/EnvelopeOf.Customer', $holder['customer']['$ref']);
        $this->assertSame('#/components/schemas/EnvelopeOf.Order', $holder['order']['oneOf'][0]['$ref']);
        $this->assertSame('#/components/schemas/Envelope', $holder['plain']['$ref']);

        $copy = $schemas['EnvelopeOf.Customer']['properties'];
        $this->assertSame('#/components/schemas/Customer', $copy['data']['$ref']);
        $this->assertSame('#/components/schemas/Customer', $copy['history']['items']['$ref']);
        $this->assertSame('#/components/schemas/EnvelopeOf.Customer', $copy['next']['oneOf'][0]['$ref']);
        $this->assertSame('#/components/schemas/Envelope', $schemas['Envelope']['properties']['next']['oneOf'][0]['$ref']);
    }

    /**
     * The plain class is asked for too, and it references itself through `next`, so only the
     * reference from outside the components the resolver added keeps it.
     */
    public function testThePlainClassGoesWhereOnlyCopiesAreUsed(): void
    {
        $schemas = $this->build(true, new CollectingLogger(), Courier::class)['components']['schemas'];

        $this->assertSame(['Courier', 'EnvelopeOf.Customer', 'Customer'], array_keys($schemas));
    }

    public function testAnArgumentThatIsNoClassKeepsThePlainSchema(): void
    {
        $logger = new CollectingLogger();
        $schemas = $this->build(true, $logger)['components']['schemas'];

        $this->assertSame('#/components/schemas/Envelope', $schemas['Holder']['properties']['count']['$ref']);
        $this->assertContains(
            'Type "' . Envelope::class . '<int>" has a type argument that is no class, using the plain schema; only classes are supported as type arguments so far',
            array_column($logger->entries(), 'message'),
        );
    }

    public function testWithoutTheResolverEveryUseIsThePlainClass(): void
    {
        $logger = new CollectingLogger();
        $schemas = $this->build(false, $logger)['components']['schemas'];

        $this->assertSame(['Holder', 'Envelope'], array_keys($schemas));
        $this->assertSame('#/components/schemas/Envelope', $schemas['Holder']['properties']['customer']['$ref']);
        $this->assertSame([], array_filter(array_column($logger->entries(), 'level'), static fn (string $level): bool => $level !== 'debug' && $level !== 'notice'));
    }

    /**
     * @return iterable<string, array{ComponentKey, string|null}>
     */
    public static function refusals(): iterable
    {
        yield 'no templates' => [
            new ComponentKey(Customer::class, typeArguments: [Order::class]),
            'Type "' . Customer::class . '<' . Order::class . '>" names a class without templates, using the plain schema',
        ];
        yield 'too many arguments' => [
            new ComponentKey(Envelope::class, typeArguments: [Customer::class, Order::class]),
            'Type "' . Envelope::class . '<' . Customer::class . ',' . Order::class . '>" does not give one type argument per template of its class, using the plain schema',
        ];
        yield 'no schema of its own' => [
            new ComponentKey(Bare::class, typeArguments: [Customer::class]),
            'Type "' . Bare::class . '<' . Customer::class . '>" names a class without a schema of its own, using the plain schema; add #[OA\Schema] to Bare',
        ];
        yield 'qualifiers' => [
            new ComponentKey(Envelope::class, ['groups' => 'admin'], [Customer::class]),
            null,
        ];
        yield 'plain' => [new ComponentKey(Envelope::class), null];
    }

    #[DataProvider('refusals')]
    public function testARefusedKeyIsLeftToTheNextResolver(ComponentKey $key, ?string $warning): void
    {
        $resolver = new Resolver\Generics();
        $resolver->setLogger($this->trackingLogger());
        if ($warning !== null) {
            $this->expectLogEntry($warning, 'warning');
        }
        $assembler = new Assembler();

        $this->assertFalse($resolver->resolveKey($key, $assembler));
        $this->assertSame([], $assembler->getSpecification()->schemas);
    }

    public function testEachCopyIsAnInstanceOfItsOwn(): void
    {
        $assembler = new Assembler();
        $assembler->collect(new \ReflectionClass(Envelope::class));
        $resolver = new Resolver\Generics();

        $this->assertTrue($resolver->resolveKey(new ComponentKey(Envelope::class, typeArguments: [Customer::class]), $assembler));
        $this->assertTrue($resolver->resolveKey(new ComponentKey(Envelope::class, typeArguments: [Order::class]), $assembler));

        [$plain, $customer, $order] = $assembler->getSpecification()->schemas;
        $this->assertNotSame($plain->properties[0] ?? null, $customer->properties[0] ?? null);
        $this->assertNotSame($customer->properties[0] ?? null, $order->properties[0] ?? null);
        $this->assertNull($customer->component);
        $this->assertSame(Envelope::class . '<' . Customer::class . '>', (string) $customer->getComponentKey());
    }

    /**
     * The resolver that knows what the qualifiers mean builds the copy, typing its properties
     * through type expressions with the key's qualifiers.
     */
    public function testAResolverOfItsOwnBuildsACopyUnderQualifiers(): void
    {
        // a serializer-aware resolver would also keep only the properties in the groups
        $groups = new class () implements KeyResolverInterface, TypeResolverAwareInterface {
            use KeyResolverTrait;

            protected TypeResolver $typeResolver;

            public function setTypeResolver(TypeResolver $typeResolver): static
            {
                $this->typeResolver = $typeResolver;

                return $this;
            }

            public function resolveKey(ComponentKey $key, Assembler $assembler): bool
            {
                if (!isset($key->qualifiers['groups']) || !class_exists($key->class)) {
                    return false;
                }

                $class = new \ReflectionClass($key->class);
                $schema = (new OA\Schema())->setReflector($class);
                foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $member) {
                    $schema->properties[] = (new OA\Property(property: $member->getName()))
                        ->setReflector($member)
                        ->setTypeExpression($this->typeResolver->typeExpressionOf($member), $key->qualifiers);
                }
                $assembler->getSpecification()->add($schema->setComponentKey($key));

                return true;
            }
        };
        // the plain class under the groups is asked for too, and nothing references it
        $this->allowLogEntry('is unreferenced, removed');

        $document = (new Builder())
            ->setMode(Mode::SPEC)
            ->setLogger($this->trackingLogger())
            ->withResolver(fn (Resolver $resolver): Resolver => $resolver->withResolvers(
                fn (TypedList $resolvers): TypedList => $resolvers->add($groups),
            ))
            ->withSpecification(fn (Specification $specification): Specification => $specification
                ->add(new OA\Info(title: 'Generics', version: '1.0.0'))
                ->add(new OA\Operation(path: '/envelope', method: 'get', responses: [
                    new OA\Response(response: 200, description: 'The envelope', content: new OA\MediaType(
                        mediaType: 'application/json',
                        schema: (new OA\Schema())->setTypeExpression('\\' . Envelope::class . '<\\' . Customer::class . '>', ['groups' => ['read']]),
                    )),
                ])))
            ->build()
            ->toArray();

        $copy = '#/components/schemas/EnvelopeOf.Customer-groups.read';
        $customer = '#/components/schemas/Customer-groups.read';
        $this->assertSame($copy, $document['paths']['/envelope']['get']['responses'][200]['content']['application/json']['schema']['$ref']);
        $properties = $document['components']['schemas']['EnvelopeOf.Customer-groups.read']['properties'];
        $this->assertSame($customer, $properties['data']['$ref']);
        $this->assertSame($customer, $properties['history']['items']['$ref']);
        $this->assertSame($copy, $properties['next']['oneOf'][0]['$ref']);
    }

    /**
     * @param class-string $source
     *
     * @return array<string, mixed>
     */
    private function build(bool $generics, CollectingLogger $logger, string $source = Holder::class): array
    {
        $builder = (new Builder())
            ->setMode(Mode::SPEC)
            ->setLogger($logger)
            ->addSource(new \ReflectionClass($source))
            ->withSpecification(fn (Specification $specification): Specification => $specification->add(new OA\Info(title: 'Generics', version: '1.0.0')))
            ->withAugmenters(function (Pipeline $augmenters): Pipeline {
                // nothing references Holder, so cleanup would remove everything
                $augmenters->get(Augmenter\Cleanup::class)?->setEnabled(false);

                return $augmenters;
            });
        if ($generics) {
            $builder->withResolver(fn (Resolver $resolver): Resolver => $resolver->withResolvers(
                fn (TypedList $resolvers): TypedList => $resolvers->add(new Resolver\Generics()),
            ));
        }

        return $builder->build()->toArray();
    }
}
