<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Tests;

use OpenApi\Assembler;
use OpenApi\Augmenter;
use OpenApi\Builder;
use OpenApi\Builder\Mode;
use OpenApi\Contracts\ResolverInterface;
use OpenApi\Loggers\CollectingLogger;
use OpenApi\Resolver;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentKey;
use OpenApi\Tests\Fixtures\ClassDescriptions;
use OpenApi\Utils\Pipeline;
use OpenApi\Utils\TypedList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ResolverTest extends TestCase
{
    /** @var list<string> */
    private array $deprecations = [];

    protected function setUp(): void
    {
        $this->deprecations = [];
        set_error_handler(function (int $errno, string $message): bool {
            if ($errno === E_USER_DEPRECATED) {
                $this->deprecations[] = $message;
            }

            return true;
        });
    }

    protected function tearDown(): void
    {
        restore_error_handler();
    }

    public function testResolvesRefAndTransitivePropertyTypeByDefault(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\ProductController::class);

        // Resolver\Reflection is registered by default
        (new Resolver())->resolve($assembler);

        // Product comes from the ref, Manufacturer from Product's property type
        $this->assertSame(['Product', 'Manufacturer'], $this->schemaNames($assembler));
    }

    public function testNoResolversIsNoop(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\ProductController::class);

        $this->resolver()->resolve($assembler);

        $this->assertSame([], $this->schemaNames($assembler));
    }

    public function testUnannotatedClassIsNotResolved(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Product::class);

        $this->resolver(new Resolver\Reflection())->resolve($assembler);

        // Weight has no spec attributes and is left unresolved
        $this->assertSame(['Product', 'Manufacturer'], $this->schemaNames($assembler));
    }

    public function testAReferencedClassWithAttributedMembersIsASchema(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Team::class, Fixtures\Resolver\Member::class);
        $logger = new CollectingLogger();

        $resolver = new Resolver();
        $resolver->setLogger($logger);
        $resolver->resolve($assembler);
        $resolver->reportUnattached($assembler);

        $schemas = $assembler->getSpecification()->schemas;
        $this->assertSame(
            [Fixtures\Resolver\Team::class, Fixtures\Resolver\Member::class],
            array_map(static fn (OA\Schema $schema): ?string => $schema->getClassReflector()?->getName(), $schemas),
        );
        // named by the augmenters later; the reflector says which member it is
        $reflector = $schemas[1]->properties[0]->getReflector();
        $this->assertInstanceOf(\ReflectionProperty::class, $reflector);
        $this->assertSame('perm', $reflector->getName());
        $this->assertSame([], $logger->entries());
    }

    public function testAMemberAttributeNothingReferencesIsReported(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\StrayMember::class, Fixtures\Resolver\BaseRecord::class, Fixtures\Resolver\Record::class);
        $logger = new CollectingLogger();

        $resolver = new Resolver();
        $resolver->setLogger($logger);
        $resolver->resolve($assembler);
        $resolver->reportUnattached($assembler);

        // BaseRecord is no stray: Record extends it
        $this->assertCount(1, $logger->entries());
        $this->assertSame('warning', $logger->entries()[0]['level']);
        $this->assertStringStartsWith('OA\Property has nothing to nest into, ignored; add #[OA\Schema] to StrayMember or reference it in ' . Fixtures\Resolver\StrayMember::class . '::$count', $logger->entries()[0]['message']);
    }

    public function testAReferencedClassIsNoStrayWithoutResolvers(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Team::class, Fixtures\Resolver\Member::class);
        $logger = new CollectingLogger();

        $resolver = $this->resolver();
        $resolver->setLogger($logger);
        $resolver->resolve($assembler);
        $resolver->reportUnattached($assembler);

        $this->assertSame([], $logger->entries());
    }

    public function testAnImpliedSchemaHoldsOnlyWhatASchemaHolds(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Finder::class);

        (new Resolver())->resolve($assembler);

        $schemas = $assembler->getSpecification()->schemas;
        $this->assertCount(2, $schemas);
        $this->assertSame(Fixtures\Resolver\Search::class, $schemas[1]->getClassReflector()?->getName());
        $this->assertCount(1, $schemas[1]->properties ?? []);
    }

    public function testATraitImpliesNoSchema(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Stamped::class);

        $this->assertSame([], $assembler->getUnattached());
    }

    public function testAnImpliedSchemaGivesWayToADeclaredOne(): void
    {
        $logger = new CollectingLogger();
        $document = (new Builder())
            ->setMode(Mode::SPEC)
            ->setLogger($logger)
            ->addSource(new \ReflectionClass(Fixtures\Resolver\Roster::class))
            ->withAugmenters(fn (Pipeline $augmenters): Pipeline => $augmenters->remove(Augmenter\Cleanup::class))
            ->build()
            ->toArray();

        $this->assertSame(['title', 'other'], array_keys($document['components']['schemas']['Roster']['properties']));
        $messages = array_column($logger->entries(), 'message');
        $this->assertCount(1, array_filter($messages, static fn (string $message): bool => str_starts_with($message, 'OA\Schema(component: "Roster") is declared more than once, the declared one kept')));
    }

    public function testHybridReportsNoStray(): void
    {
        $logger = new CollectingLogger();
        (new Builder())
            ->setMode(Mode::HYBRID)
            ->setLogger($logger)
            ->addSource(new \ReflectionClass(Fixtures\Resolver\StrayMember::class))
            ->build();

        $this->assertSame([], array_filter(array_column($logger->entries(), 'message'), static fn (string $message): bool => str_contains($message, 'nothing to nest into')));
    }

    public function testOnlyDocumentedPropertiesWithoutATypeAreChased(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Catalogue::class);
        $spy = new Fixtures\Resolver\CountingResolver();

        $this->resolver(new Resolver\Reflection(), $spy)->resolve($assembler);

        $this->assertSame(['Catalogue'], $this->schemaNames($assembler));
        $this->assertSame([], $spy->attempts);
    }

    public function testAPropertyImpliedByASchemaIsChased(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Shelf::class);

        $this->resolver(new Resolver\Reflection())->resolve($assembler);

        $this->assertSame(['Shelf', 'Manufacturer'], $this->schemaNames($assembler));
    }

    public function testAPromotedParameterIsChased(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Crate::class);
        $spy = new Fixtures\Resolver\CountingResolver();

        $this->resolver(new Resolver\Reflection(), $spy)->resolve($assembler);

        $this->assertSame(['Crate', 'Manufacturer'], $this->schemaNames($assembler));
        // the enum list keeps `Types` from referencing Weight, but the resolver does not know that
        $this->assertSame([Fixtures\Resolver\Weight::class => 1], $spy->attempts);
    }

    public function testASubclassNotCallingTheConstructorStillResolves(): void
    {
        $resolver = new class () extends Resolver {
            public function __construct()
            {
                /** @var TypedList<ResolverInterface> $resolvers */
                $resolvers = new TypedList([new Resolver\Reflection()]);
                $this->resolvers = $resolvers;
            }
        };
        $resolver->setLogger(new CollectingLogger());
        $assembler = $this->assembler(Fixtures\Resolver\Rack::class);

        $resolver->resolve($assembler);

        $this->assertSame(['Rack', 'Manufacturer', 'Catalogue', 'Crate', 'Pallet'], $this->schemaNames($assembler));
    }

    public function testEachComponentTheRunAddsIsMarked(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Rack::class);

        $this->resolver(new Resolver\Reflection())->resolve($assembler);

        $marked = [];
        foreach ($assembler->getSpecification()->schemas as $schema) {
            $marked[$schema->component] = $schema->getMeta(Resolver::class);
        }
        $this->assertSame(['Rack' => null, 'Manufacturer' => true, 'Catalogue' => true, 'Crate' => true, 'Pallet' => true], $marked);
    }

    /**
     * The items are written out with a ref of their own, so the class the docblock names is
     * chased, then removed again, without a word, since nothing references it. That holds for
     * classes that reference each other or themselves, as `Berth`'s do.
     *
     * @param class-string $source
     */
    #[DataProvider('cleanupSettings')]
    public function testAClassTheDocumentDoesNotUseIsRemovedAgain(string $source, string $component, bool $enabled): void
    {
        $logger = new CollectingLogger();
        $document = (new Builder())
            ->setMode(Mode::SPEC)
            ->setLogger($logger)
            ->addSource(new \ReflectionClass($source))
            ->withSpecification(fn (Specification $specification): Specification => $specification->add(new OA\Info(title: 'Resolver', version: '1.0.0')))
            ->withAugmenters(function (Pipeline $augmenters) use ($enabled): Pipeline {
                $augmenters->get(Augmenter\Cleanup::class)?->setEnabled($enabled);

                return $augmenters;
            })
            ->build()
            ->toArray();

        // the source is no one's, and only cleanup removes it; what the docblock names goes either way
        $this->assertSame($enabled ? [] : [$component, 'Manufacturer'], array_keys($document['components']['schemas'] ?? []));
        $this->assertSame(
            $enabled ? ['1 unreferenced component removed; set cleanup.enabled to false to keep it'] : [],
            array_values(array_filter(array_column($logger->entries(), 'message'), static fn (string $message): bool => str_contains($message, 'unreferenced component'))),
        );
    }

    /**
     * @return iterable<string, array{class-string, string, bool}>
     */
    public static function cleanupSettings(): iterable
    {
        yield 'cleanup enabled' => [Fixtures\Resolver\Quay::class, 'Quay', true];
        yield 'cleanup disabled' => [Fixtures\Resolver\Quay::class, 'Quay', false];
        yield 'a cycle, cleanup enabled' => [Fixtures\Resolver\Berth::class, 'Berth', true];
        yield 'a cycle, cleanup disabled' => [Fixtures\Resolver\Berth::class, 'Berth', false];
    }

    public function testPropertyTypesAreChasedInDeclarationOrder(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Pallet::class);

        $this->resolver(new Resolver\Reflection())->resolve($assembler);

        $this->assertSame(['Pallet', 'Manufacturer', 'Catalogue'], $this->schemaNames($assembler));
    }

    public function testAClassOnlyADocblockNamesIsChased(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Rack::class);

        $this->resolver(new Resolver\Reflection())->resolve($assembler);

        // items, an array shape's property, and the members of a union, in the order type-info gives them
        $this->assertSame(['Rack', 'Manufacturer', 'Catalogue', 'Crate', 'Pallet'], $this->schemaNames($assembler));
    }

    public function testAClassADocblockNamesIsChasedForASchemaThatWritesOutItsItemsOrProperties(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Bay::class);

        $this->resolver(new Resolver\Reflection())->resolve($assembler);

        $this->assertSame(['Bay', 'Manufacturer', 'Catalogue'], $this->schemaNames($assembler));
    }

    public function testADocumentedTraitPropertyIsChased(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Bin::class);

        $this->resolver(new Resolver\Reflection())->resolve($assembler);

        $this->assertSame(['Bin', 'Manufacturer'], $this->schemaNames($assembler));
    }

    public function testATraitIsNotChasedForASchemaInheritanceLeavesAlone(): void
    {
        $assembler = $this->assembler();
        $assembler->getSpecification()->add((new OA\Schema())
            ->setReflector(new \ReflectionClass(Fixtures\Resolver\Bin::class))
            ->setMeta(Augmenter\Inheritance\Schemas::class, false));
        $spy = new Fixtures\Resolver\CountingResolver();

        $this->resolver(new Resolver\Reflection(), $spy)->resolve($assembler);

        $this->assertSame([], $spy->attempts);
    }

    /**
     * A discriminator map on the parent of a flattened class made the parent and its children
     * reference each other.
     */
    public function testAFlattenedHierarchyKeepsItsShape(): void
    {
        $document = (new Builder())
            ->setMode(Mode::SPEC)
            ->withResolver(fn (Resolver $resolver): Resolver => $resolver->withResolvers(
                fn (TypedList $resolvers): TypedList => $resolvers->add(new Fixtures\Resolver\FlatResolver()),
            ))
            ->addSource(new \ReflectionClass(Fixtures\Resolver\Checkout::class))
            ->withSpecification(fn (Specification $specification): Specification => $specification->add(new OA\Info(title: 'Resolver', version: '1.0.0')))
            ->withAugmenters(fn (Pipeline $augmenters): Pipeline => $augmenters->remove(Augmenter\Cleanup::class))
            ->build()
            ->toArray();

        $schemas = $document['components']['schemas'];
        $this->assertArrayNotHasKey('allOf', $schemas['CardPayment']);
        $this->assertArrayNotHasKey('allOf', $schemas['BankPayment']);
        $this->assertSame(['type', 'number'], array_keys($schemas['CardPayment']['properties']));
        $this->assertSame('#/components/schemas/CardPayment', $schemas['Payment']['discriminator']['mapping']['card']);
    }

    public function testASchemaBuiltElsewhereAsksForNothing(): void
    {
        $assembler = $this->assembler();
        // as a resolver describing the class from another source adds it: the class behind it,
        // properties without reflectors
        $assembler->getSpecification()->add((new OA\Schema(properties: [
            new OA\Property(property: 'manufacturer', schema: new OA\Schema(type: 'object')),
        ]))->setReflector(new \ReflectionClass(Fixtures\Resolver\Product::class)));
        $spy = new Fixtures\Resolver\CountingResolver();

        $this->resolver(new Resolver\Reflection(), $spy)->resolve($assembler);

        $this->assertSame([], $spy->attempts);
        $this->assertCount(1, $assembler->getSpecification()->schemas);
    }

    public function testFailedFqcnIsAttemptedOnlyOncePerRun(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\ProductController::class);
        $spy = new Fixtures\Resolver\CountingResolver();

        // Reflection keeps the loop going for several iterations (Product, then Manufacturer)
        $this->resolver(new Resolver\Reflection(), $spy)->resolve($assembler);

        // ... while Weight, which nothing can resolve, is only offered once
        $this->assertSame([Fixtures\Resolver\Weight::class => 1], $spy->attempts);
    }

    /**
     * A class reached by resolving a reference costs the run that class, not the whole run,
     * when an attribute on it fails to instantiate — as it does when the scan reaches it.
     */
    public function testUnloadableClassIsSkippedAndTheRestResolved(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Warehouse::class);
        $logger = new CollectingLogger();

        $resolver = new Resolver();
        $resolver->setLogger($logger);
        $resolver->resolve($assembler);

        $this->assertSame(['Warehouse', 'Manufacturer'], $this->schemaNames($assembler));
        $this->assertCount(1, $logger->entries());
        $this->assertStringStartsWith('Class "' . Fixtures\Resolver\UnloadableStock::class . '" cannot be loaded, skipped: Failed to instantiate attribute', $logger->entries()[0]['message']);
    }

    public function testAKeyAwareResolverDescribesAClassForAQualifiedRef(): void
    {
        $assembler = $this->assembler(ClassDescriptions\Article::class);
        $groups = new Fixtures\Resolver\GroupsResolver();

        $this->resolver(new Resolver\Reflection(), $groups)->resolve($assembler);

        // the plain author has no attributes and no groups, so nothing describes it
        $this->assertSame(
            [ClassDescriptions\Article::class, ClassDescriptions\Author::class . '{"groups":["light"]}'],
            array_map(fn (OA\Schema $schema): string => (string) $schema->getComponentKey(), $assembler->getSpecification()->schemas),
        );
        $this->assertSame([
            ClassDescriptions\Author::class . '{"groups":["light"]}' => 1,
            ClassDescriptions\Author::class => 1,
        ], $groups->attempts);
    }

    public function testAClassNameResolverIsOnlyAskedAboutPlainKeys(): void
    {
        $assembler = $this->assembler(ClassDescriptions\Article::class);
        $spy = new Fixtures\Resolver\CountingResolver();

        $this->resolver($spy)->resolve($assembler);

        $this->assertSame([ClassDescriptions\Author::class => 1], $spy->attempts);
    }

    public function testAClassNameResolverIsReportedAsDeprecated(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\ProductController::class);

        $this->resolver(new Resolver\Reflection(), new Fixtures\Resolver\CountingResolver())->resolve($assembler);

        $this->assertSame([
            'Since zircote/swagger-php 7.2: ' . Fixtures\Resolver\CountingResolver::class . ' implements `ResolverInterface` alone, which is deprecated and will be removed in 8.0; implement `KeyResolverInterface`',
        ], $this->deprecations);
    }

    public function testReflectionLeavesAQualifiedKeyToTheNextResolver(): void
    {
        $assembler = $this->assembler();

        $claimed = (new Resolver\Reflection())->resolveKey(new ComponentKey(Fixtures\Resolver\Product::class, ['groups' => ['light']]), $assembler);

        $this->assertFalse($claimed);
        $this->assertSame([], $this->schemaNames($assembler));
    }

    public function testAQualifiedRefReferencesTheDescriptionItsResolverMade(): void
    {
        $document = (new Builder())
            ->setMode(Mode::SPEC)
            ->withResolver(fn (Resolver $resolver): Resolver => $resolver->withResolvers(
                fn (TypedList $resolvers): TypedList => $resolvers->add(new Fixtures\Resolver\GroupsResolver()),
            ))
            // nothing references the schemas from a path; keep them to assert on
            ->withAugmenters(fn (Pipeline $augmenters): Pipeline => $augmenters->remove(Augmenter\Cleanup::class))
            ->addSource(new \ReflectionClass(ClassDescriptions\Article::class))
            ->withSpecification(fn (Specification $specification): Specification => $specification->add(new OA\Info(title: 'Resolver', version: '1.0.0')))
            ->build()
            ->toArray();

        $this->assertSame('#/components/schemas/AuthorLight', $document['components']['schemas']['Article']['properties']['editor']['$ref']);
    }

    public function testALoggerAwareResolverGetsTheResolversLogger(): void
    {
        $assembler = $this->assembler(Fixtures\Resolver\Product::class);
        $logger = new CollectingLogger();

        $resolver = $this->resolver(new Fixtures\Resolver\LoggingResolver());
        $resolver->setLogger($logger);
        $resolver->resolve($assembler);

        $this->assertSame([
            'Declined ' . Fixtures\Resolver\Manufacturer::class,
            'Declined ' . Fixtures\Resolver\Weight::class,
        ], array_column($logger->entries(), 'message'));
    }

    public function testALoggerAwareResolverLogsToTheBuildersLogger(): void
    {
        $logger = new CollectingLogger();

        (new Builder())
            ->setMode(Mode::SPEC)
            ->setLogger($logger)
            ->withResolver(fn (Resolver $resolver): Resolver => $resolver->withResolvers(
                fn (TypedList $resolvers): TypedList => $resolvers->add(new Fixtures\Resolver\LoggingResolver()),
            ))
            ->addSource(new \ReflectionClass(Fixtures\Resolver\ProductController::class))
            ->build();

        $this->assertContains('Declined ' . Fixtures\Resolver\Weight::class, array_column($logger->entries(), 'message'));
    }

    /**
     * @return iterable<mixed>
     */
    public static function fullBuildProvider(): iterable
    {
        yield 'single-controller' => [
            (new Builder())
                ->setMode(Mode::SPEC)
                ->addSource(new \ReflectionClass(Fixtures\Resolver\ProductController::class)),
        ];
        yield 'no-resolver' => [
            (new Builder())
                ->setMode(Mode::SPEC)
                ->withResolver(fn (Resolver $resolver): Resolver => $resolver->setResolvers(new TypedList()))
                ->addSource([
                    new \ReflectionClass(Fixtures\Resolver\Product::class),
                    new \ReflectionClass(Fixtures\Resolver\Manufacturer::class),
                    new \ReflectionClass(Fixtures\Resolver\ProductController::class),
                    new \ReflectionClass(Fixtures\Resolver\Weight::class),
                ]),
        ];
    }

    #[DataProvider('fullBuildProvider')]
    public function testFullBuild(Builder $builder): void
    {
        $result = $builder
            ->build();

        $spec = $result->toArray();

        $this->assertSame(
            ['Product', 'Manufacturer'],
            array_keys($spec['components']['schemas'])
        );
        $this->assertSame(
            '#/components/schemas/Product',
            $spec['paths']['/products']['get']['responses'][200]['content']['application/json']['schema']['$ref']
        );
    }

    protected function resolver(ResolverInterface ...$resolvers): Resolver
    {
        return new Resolver(new TypedList(array_values($resolvers)));
    }

    /**
     * @param class-string ...$classes
     */
    protected function assembler(string ...$classes): Assembler
    {
        $assembler = new Assembler();
        foreach ($classes as $class) {
            $assembler->collect(new \ReflectionClass($class));
        }

        return $assembler;
    }

    /**
     * @return list<string>
     */
    protected function schemaNames(Assembler $assembler): array
    {
        return array_map(
            static fn (OA\Schema $schema): ?string => $schema->component,
            $assembler->getSpecification()->schemas
        );
    }
}
