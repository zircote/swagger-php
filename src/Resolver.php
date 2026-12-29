<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Contracts\KeyResolverInterface;
use OpenApi\Contracts\RefInterface;
use OpenApi\Contracts\ResolverInterface;
use OpenApi\Contracts\TypeResolverAwareInterface;
use OpenApi\Resolver\Reflection;
use OpenApi\Spec as OA;
use OpenApi\Specification\ComponentIndex;
use OpenApi\Specification\ComponentKey;
use OpenApi\Type\SchemaType;
use OpenApi\Type\TypeResolver;
use OpenApi\Type\TypeResolverAwareTrait;
use OpenApi\Utils\AttributeFactory;
use OpenApi\Utils\TypedList;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;

/**
 * Finds and resolves keys referenced by the specification that have no corresponding component.
 *
 * These sources are inspected:
 * 1. Ref values that are raw FQCNs (not yet rewritten to `#/components/...` paths), with the
 *    qualifiers of a `Schema\Ref`
 * 2. The types of a schema's documented properties, and of the ones its traits add, read the way
 *    `Augmenter\Types` reads them, docblock first
 * 3. The type expression a schema built in code was given, wherever the schema sits
 *
 * Each class a type names, at any depth, is a key: `list<Customer>` gives `Customer`. It carries
 * the qualifiers given with a type expression, except an enum's key, which stays plain.
 *
 * A type can ask for more than the document uses: which of the classes
 * `Augmenter\Types` references depends on what each schema writes out, such as a type of its own.
 * Rather than repeat that rule here, each component a run adds is marked under `Resolver::class`
 * in its meta, and `Augmenter\Cleanup` removes a marked component that nothing references,
 * without reporting it: nobody asked for it.
 *
 * A `KeyResolverInterface` is asked about every key. A resolver implementing `ResolverInterface`
 * alone is asked about plain keys only: it knows the class alone, and would describe the plain
 * class for a key that means another description of it.
 */
class Resolver implements LoggerAwareInterface, TypeResolverAwareInterface
{
    use TypeResolverAwareTrait;

    protected const MAX_ITERATIONS = 50;

    protected ?TypeResolver $typeResolver = null;

    /**
     * The keys each property's type asks for, by its member, then by the key of the component it was
     * read in and the type expression it was given in code, kept for the run, since every pass asks again.
     *
     * @var \WeakMap<\Reflector, array<string, list<ComponentKey>>>|null
     */
    protected ?\WeakMap $keysByReflector = null;

    /**
     * The classes a reference named during the last run, resolved or not.
     *
     * @var array<string, true>
     */
    protected array $referenced = [];

    /**
     * @var TypedList<ResolverInterface>
     */
    protected TypedList $resolvers;

    /**
     * @param TypedList<ResolverInterface>|null $resolvers defaults to the built-in resolvers
     */
    public function __construct(?TypedList $resolvers = null)
    {
        $this->resolvers = $resolvers ?? new TypedList($this->getDefaultResolvers());
    }

    /**
     * @param TypedList<ResolverInterface> $resolvers
     */
    public function setResolvers(TypedList $resolvers): static
    {
        $this->resolvers = $resolvers;

        return $this;
    }

    /**
     * Configure the resolvers via callable.
     *
     * @param callable(TypedList<ResolverInterface>): (TypedList<ResolverInterface>|void) $hook
     */
    public function withResolvers(callable $hook): static
    {
        $hook($this->resolvers);

        return $this;
    }

    /**
     * Resolve all found unresolved keys in the specification assembled so far.
     *
     * The first resolver to claim success will resolve the key. A resolver implementing
     * `LoggerAwareInterface` is given this resolver's logger first. One implementing
     * `ResolverInterface` alone is reported as deprecated, once per run.
     *
     * Each component the run adds is marked under `Resolver::class` in its meta.
     */
    public function resolve(Assembler $assembler): void
    {
        $this->referenced = [];
        $this->keysByReflector = new \WeakMap();

        if ($this->resolvers->count() === 0) {
            $this->findUnresolved($assembler->getSpecification(), $assembler->getAttributeFactory());

            return;
        }

        foreach ($this->resolvers as $resolver) {
            if (!$resolver instanceof KeyResolverInterface) {
                trigger_deprecation('zircote/swagger-php', '7.2', '%s implements `ResolverInterface` alone, which is deprecated and will be removed in 8.0; implement `KeyResolverInterface`', $resolver::class);
            }

            if ($resolver instanceof LoggerAwareInterface && $this->logger instanceof LoggerInterface) {
                $resolver->setLogger($this->logger);
            }
        }

        $specification = $assembler->getSpecification();
        $before = $this->components($specification);

        // keys no resolver was able to handle; not worth another attempt in this run
        $attempted = [];

        $iterations = 0;
        do {
            if (++$iterations > static::MAX_ITERATIONS) {
                throw new OpenApiException(sprintf('Resolver loop did not converge after %d iterations; check for resolvers that return true without resolving', static::MAX_ITERATIONS));
            }

            $unresolved = $this->findUnresolved($specification, $assembler->getAttributeFactory());
            $resolved = false;
            foreach ($unresolved as $id => $key) {
                if (isset($attempted[$id])) {
                    continue;
                }

                foreach ($this->resolvers as $resolver) {
                    if (!$resolver instanceof KeyResolverInterface && !$key->isPlain()) {
                        continue;
                    }

                    try {
                        $claimed = $resolver instanceof KeyResolverInterface
                            ? $resolver->resolveKey($key, $assembler)
                            : $resolver->resolve($key->class, $assembler);
                    } catch (\Throwable $throwable) {
                        // as the scan does for a class it cannot load: report it, and resolve the rest
                        $this->logger?->error("Class \"{$id}\" cannot be loaded, skipped: {$throwable->getMessage()}");
                        $attempted[$id] = true;

                        continue 2;
                    }

                    if ($claimed) {
                        $resolved = true;
                        continue 2;
                    }
                }

                $attempted[$id] = true;
            }
        } while ($resolved);

        foreach ($this->components($specification) as $component => $true) {
            if (!isset($before[$component])) {
                $component->setMeta(self::class, true);
            }
        }
    }

    /**
     * Reports the member attributes a schema on their class would hold, where nothing made the class one.
     *
     * Run after `resolve()`, on the same assembler. A class a reference named is no stray, even
     * unresolved: the reference is reported instead. Neither is one a component's class extends or
     * implements, since `Augmenter\Inheritance` reads its members again.
     */
    public function reportUnattached(Assembler $assembler): void
    {
        $unattached = $assembler->getUnattached();
        if ($unattached === [] || !$this->logger instanceof LoggerInterface) {
            return;
        }

        $inherited = [];
        foreach (Specification\ComponentName::BUCKETS as $bucket) {
            foreach ($assembler->getSpecification()->{$bucket} as $component) {
                $class = $component->getComponentKey()?->class;
                if ($class !== null && (class_exists($class) || interface_exists($class))) {
                    $inherited += array_flip([$class, ...class_parents($class) ?: [], ...class_implements($class) ?: []]);
                }
            }
        }

        foreach ($unattached as $class => $attributes) {
            if (isset($this->referenced[$class]) || isset($inherited[$class])) {
                continue;
            }

            $short = (new \ReflectionClass($class))->getShortName();
            foreach ($attributes as $attribute) {
                $this->logger->warning('{subject} has nothing to nest into, ignored', [
                    'subject' => $attribute,
                    'hint' => "add #[OA\\Schema] to {$short} or reference it",
                    'at' => $attribute,
                ]);
            }
        }
    }

    /**
     * The type resolver set with `setTypeResolver()`, or a default made on first use.
     */
    protected function getTypeResolver(): TypeResolver
    {
        if (!$this->typeResolver instanceof TypeResolver) {
            $this->setTypeResolver(new TypeResolver());
        }

        return $this->typeResolver ?? throw new \LogicException('No type resolver');
    }

    /**
     * The components the specification holds.
     *
     * @return \WeakMap<AttributeInterface, true>
     */
    protected function components(Specification $specification): \WeakMap
    {
        /** @var \WeakMap<AttributeInterface, true> $components */
        $components = new \WeakMap();
        foreach (Specification\ComponentName::BUCKETS as $bucket) {
            foreach ($specification->{$bucket} as $component) {
                $components[$component] = true;
            }
        }

        return $components;
    }

    /**
     * @return list<ResolverInterface>
     */
    protected function getDefaultResolvers(): array
    {
        return [new Reflection()];
    }

    /**
     * @return array<string, ComponentKey> keys that are referenced but have no component in the
     *                                     specification, by their string
     */
    protected function findUnresolved(Specification $specification, AttributeFactory $attributeFactory): array
    {
        $index = $specification->buildComponentIndex();
        $unresolved = [];

        $this->collectFromRefs($specification, $index, $unresolved);
        $this->collectFromReflectors($specification, $index, $unresolved, $attributeFactory);
        $this->collectFromTypeExpressions($specification, $index, $unresolved);

        foreach ($unresolved as $key) {
            $this->referenced[$key->class] = true;
        }

        return $unresolved;
    }

    /**
     * @param array<string, ComponentKey> $unresolved
     */
    protected function collectFromRefs(Specification $specification, ComponentIndex $index, array &$unresolved): void
    {
        $specification->getWalker()->eachRef(function (RefInterface $attribute) use ($index, &$unresolved): void {
            $key = $attribute->getRefKey();
            if (!$key instanceof ComponentKey || !class_exists($key->class)) {
                return;
            }

            if (!$index->hasKey($key)) {
                $unresolved[(string) $key] = $key;
            }
        });
    }

    /**
     * The classes of the PHP types a ref may be inferred from, collected in advance.
     *
     * The resolver runs before the augmenters, so a ref inferred from a PHP type does not exist yet.
     * Every class a documented property's type names is collected, whether `Augmenter\Types` will
     * reference it or not; see the class docblock for what happens to one it does not.
     *
     * A property is read in the component it is described in, so the properties of a generic
     * class's copy read `T` as the copy's type argument.
     *
     * @param array<string, ComponentKey> $unresolved
     */
    protected function collectFromReflectors(Specification $specification, ComponentIndex $index, array &$unresolved, AttributeFactory $attributeFactory): void
    {
        foreach ($specification->schemas as $schema) {
            $owner = $schema->getComponentKey();
            foreach ($this->getTypedProperties($schema, $attributeFactory) as $property) {
                foreach ($this->keysOfProperty($property, $owner) as $key) {
                    if (!$index->hasKey($key)) {
                        $unresolved[(string) $key] = $key;
                    }
                }
            }
        }
    }

    /**
     * The classes the type expressions of schemas built in code name, wherever the schema sits.
     *
     * A schema that is a reference is not typed by `Augmenter\Types`, so its type expression asks
     * for nothing.
     *
     * @param array<string, ComponentKey> $unresolved
     */
    protected function collectFromTypeExpressions(Specification $specification, ComponentIndex $index, array &$unresolved): void
    {
        $specification->getWalker()->eachSchema(function (OA\Schema $schema) use ($index, &$unresolved): void {
            if ($schema->getTypeExpression() === null || $schema->ref !== null) {
                return;
            }

            foreach ($this->keysOf($this->getTypeResolver()->resolveTypeExpressionOf($schema), $schema->getTypeQualifiers()) as $key) {
                if (!$index->hasKey($key)) {
                    $unresolved[(string) $key] = $key;
                }
            }
        });
    }

    /**
     * The keys a property's type asks for, resolved once for each member, owner and type expression.
     *
     * @return list<ComponentKey>
     */
    protected function keysOfProperty(OA\Property $property, ?ComponentKey $owner): array
    {
        $reflector = $property->getReflector();
        $qualifiers = $property->getTypeQualifiers();
        if (!$reflector instanceof \Reflector) {
            return $this->keysOf($this->getTypeResolver()->resolveProperty($property, $owner), $qualifiers);
        }

        $typeExpression = $property->getTypeExpression();
        $slot = $typeExpression === null ? (string) $owner : $owner . "\0" . $typeExpression . "\0" . serialize($qualifiers);
        $this->keysByReflector ??= new \WeakMap();
        $keys = $this->keysByReflector[$reflector] ?? [];
        $keys[$slot] ??= $this->keysOf($this->getTypeResolver()->resolveProperty($property, $owner), $qualifiers);
        $this->keysByReflector[$reflector] = $keys;

        return $keys[$slot];
    }

    /**
     * The keys a type asks for: each class, interface and enum it names, itself or in a type nested in it.
     *
     * A use of a generic class with type arguments, such as `Envelope<Customer>`, asks for the
     * key of its copy as well as the plain one: a copy is made only where a resolver can make it.
     *
     * Qualifiers go on the key of each class but an enum, whose component has a plain key.
     *
     * @param  array<string, scalar|list<scalar>> $qualifiers
     * @return list<ComponentKey>
     */
    protected function keysOf(?SchemaType $type, array $qualifiers = []): array
    {
        if (!$type instanceof SchemaType) {
            return [];
        }

        $keys = [];
        if ($type->isRef()) {
            $class = ltrim($type->type, '\\');
            if (class_exists($class) || interface_exists($class) || enum_exists($class)) {
                $classQualifiers = enum_exists($class) ? [] : $qualifiers;
                $keys[] = new ComponentKey($class, $classQualifiers);
                if ($type->typeArguments) {
                    $keys[] = new ComponentKey($class, $classQualifiers, $type->typeArguments);
                }
            }
        }
        foreach ($type->nested() as $nested) {
            $keys = [...$keys, ...$this->keysOf($nested, $qualifiers)];
        }

        return $keys;
    }

    /**
     * The schema's properties that may take their type from PHP.
     *
     * A property counts where it was given a type expression in code, or sits on a PHP property or
     * promoted parameter, and only where `isUntyped()` says `Augmenter\Types` may type it. A public
     * property without one is not documented, and a schema built elsewhere, by a resolver from
     * another description of the class, has no reflectors on its properties.
     *
     * The properties of the class's traits count too: `Augmenter\Inheritance\Schemas` merges them
     * into the schema only after the resolver has run.
     *
     * @return list<OA\Property>
     */
    protected function getTypedProperties(OA\Schema $schema, AttributeFactory $attributeFactory): array
    {
        // in the order the class declares them, which is the order their components are added in; one it does not declare comes last
        $declared = array_flip(array_map(
            static fn (\ReflectionProperty $property): string => $property->getName(),
            $schema->getClassReflector()?->getProperties() ?? [],
        ));

        $properties = [];
        $positions = [];
        foreach ([...$schema->properties ?? [], ...$this->getTraitProperties($schema, $attributeFactory)] as $property) {
            $reflector = $property->getReflector();
            $member = $reflector instanceof \ReflectionProperty || $reflector instanceof \ReflectionParameter;
            if (($property->getTypeExpression() === null && !$member)
                || ($property->schema instanceof OA\Schema && !$this->isUntyped($property->schema))
            ) {
                continue;
            }

            $properties[] = $property;
            $positions[] = $member ? $declared[$reflector->getName()] ?? PHP_INT_MAX : PHP_INT_MAX;
        }

        // a stable sort, so properties at the same position keep their order
        asort($positions);

        return array_map(static fn (int $index): OA\Property => $properties[$index], array_keys($positions));
    }

    /**
     * The documented properties `Augmenter\Inheritance\Schemas` merges into the schema from the
     * class's own traits, and none for a schema it leaves alone.
     *
     * @return list<OA\Property>
     */
    protected function getTraitProperties(OA\Schema $schema, AttributeFactory $attributeFactory): array
    {
        $reflector = $schema->getClassReflector();
        if (!$reflector instanceof \ReflectionClass || $schema->getMeta(Augmenter\Inheritance\Schemas::class) === false) {
            return [];
        }

        $properties = [];
        foreach ($attributeFactory->getDirectTraits($reflector) as $trait) {
            foreach ($attributeFactory->membersOf($trait) as $member) {
                if ($member instanceof OA\Property) {
                    $properties[] = $member;
                }
            }
        }

        return $properties;
    }

    /**
     * Whether `Augmenter\Types` may type the schema, or part of it, from the PHP declaration.
     *
     * It types nothing for a schema with a `ref`, or with a type, `oneOf`, `allOf` or `anyOf` its
     * author wrote out; a `Schema\Items` is an array by its class, not by its author. What it does
     * with the rest, such as `items` with a `ref` of their own or an `enum`, is not repeated here:
     * a class it ends up not referencing is removed again, see the class docblock.
     */
    protected function isUntyped(OA\Schema $schema): bool
    {
        return $schema->ref === null
            && ($schema->type === null || $schema instanceof OA\Schema\Items)
            && $schema->oneOf === null
            && $schema->allOf === null
            && $schema->anyOf === null;
    }
}
