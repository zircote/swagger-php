<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Type;

use OpenApi\Contracts\SourceInspectorInterface;
use OpenApi\Loggers\Label;
use OpenApi\Loggers\RenderingLogger;
use OpenApi\OpenApiException;
use OpenApi\Spec as OA;
use OpenApi\Specification\ComponentKey;
use OpenApi\Utils\ClassReflector;
use OpenApi\Utils\DocBlockParser;
use OpenApi\Utils\SourceInspector;
use PHPStan\PhpDocParser\Ast\PhpDoc\ParamTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\ReturnTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\VarTagValueNode;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerInterface;
use Radebatz\TypeInfoExtras\Type\ExplicitType;
use Radebatz\TypeInfoExtras\Type\IntRangeType;
use Radebatz\TypeInfoExtras\TypeMapper as TypeInfoMapper;
use Radebatz\TypeInfoExtras\TypeResolver\StringTypeResolver;
use Symfony\Component\TypeInfo\Exception\UnsupportedException;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\ArrayShapeType;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\CompositeTypeInterface;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\IntersectionType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\Type\TemplateType;
use Symfony\Component\TypeInfo\Type\UnionType;
use Symfony\Component\TypeInfo\TypeContext\TypeContextFactory;
use Symfony\Component\TypeInfo\TypeIdentifier;
use Symfony\Component\TypeInfo\TypeResolver\ReflectionTypeResolver;
use Symfony\Component\TypeInfo\TypeResolver\StringTypeResolver as SymfonyStringTypeResolver;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolverInterface;

/**
 * Resolves a PHP reflector to a SchemaType value object.
 *
 * Shared core between the spec-attributes augmenter and the classic annotation resolver.
 * Uses Symfony TypeInfo + phpstan/phpdoc-parser for reflective type resolution.
 */
class TypeResolver implements LoggerAwareInterface
{
    use LoggerAwareTrait;
    use TypeStringsTrait;

    protected TypeMapper $typeMapper;

    /** @var \WeakMap<\Reflector, array<string, ?SchemaType>> what each reflector resolved to, by the key of the owner binding its templates, `''` for none */
    protected \WeakMap $resolved;

    /** @var \WeakMap<\Reflector, array<string, array<string, SchemaType|\Throwable|null>>> what each docblock type resolved to, by the reflector it was read in, the owner's slot and the type */
    protected \WeakMap $resolvedDocblockTypes;

    /** @var array<string, array<string, SchemaType|\Throwable|null>> what each docblock type read in no class resolved to, by the owner's slot and the type */
    protected array $resolvedUnscopedDocblockTypes = [];

    /** @var \WeakMap<OA\Property, true> the properties whose docblock type was reported, so it is reported once */
    protected \WeakMap $reportedProperties;

    /** @var \WeakMap<\Reflector, true> the reflectors whose docblock type was reported, so it is reported once */
    protected \WeakMap $reported;

    /** @var array<string, list<string>> the templates each class declares, in order */
    protected array $templates = [];

    /** Reuses parsed use statements when supported by symfony/type-info. */
    protected TypeContextFactory $docblockContexts;

    /** The contexts of a member's declared PHP type. */
    protected TypeContextFactory $declaredTypeContexts;

    protected TypeResolverInterface $docblockResolver;

    protected TypeResolverInterface $declaredTypeResolver;

    protected DocBlockParser $docBlockParser;

    /** Tells a member a class declares itself from one it inherits or takes from a trait. */
    protected SourceInspectorInterface $sourceInspector;

    public function __construct()
    {
        $this->docBlockParser = new DocBlockParser();
        $this->sourceInspector = new SourceInspector();
        $this->typeMapper = new TypeMapper();
        $this->docblockResolver = new StringTypeResolver();
        $this->declaredTypeResolver = new ReflectionTypeResolver();
        $this->resolved = new \WeakMap();
        $this->reported = new \WeakMap();
        $this->resolvedDocblockTypes = new \WeakMap();
        $this->reportedProperties = new \WeakMap();
        $this->docblockContexts = new TypeContextFactory(new SymfonyStringTypeResolver());
        $this->declaredTypeContexts = new TypeContextFactory();
    }

    /**
     * Log to the given logger, rendering the context into each message first.
     *
     * A logger that renders already is used as it is.
     */
    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger instanceof RenderingLogger ? $logger : new RenderingLogger($logger);
    }

    /**
     * Resolve the PHP type of a reflector into a SchemaType.
     *
     * A reflector is resolved once. Asking again gives a copy of the first answer, which the
     * caller can change freely.
     *
     * The owner is the key of the component the member is described in. A generic class's copy,
     * such as `Envelope<Customer>`, binds the templates of its class to its type arguments, so its
     * members resolve with `T` as `Customer`, and are kept apart from the class's own. See
     * `bindings()` for which members are bound.
     *
     * @param \ReflectionProperty|\ReflectionParameter|\ReflectionMethod|\ReflectionClassConstant $reflector
     */
    public function resolve(\Reflector $reflector, ?ComponentKey $owner = null): ?SchemaType
    {
        $bindings = $this->bindings($reflector, $owner);
        $slot = $bindings === [] ? '' : (string) $owner;

        $answers = $this->resolved[$reflector] ?? [];
        if (!array_key_exists($slot, $answers)) {
            $answers[$slot] = $this->doResolve($reflector, $bindings);
            $this->resolved[$reflector] = $answers;
        }

        $resolved = $answers[$slot];

        return $resolved instanceof SchemaType ? clone $resolved : null;
    }

    /**
     * Resolve the PHP type of a property attribute into a SchemaType.
     *
     * The type is the docblock type the property was given in code, where it has one, and else the
     * type of the member behind it: a property, a promoted parameter or a getter. A property with
     * neither resolves to `null`. The owner binds templates as it does for `resolve()`.
     *
     * A docblock type the resolver fails on is reported once for each property, which names it, and
     * resolves to `null`.
     */
    public function resolveProperty(OA\Property $property, ?ComponentKey $owner = null): ?SchemaType
    {
        $reflector = $property->getReflector();
        $docblockType = $property->getDocblockType();
        if ($docblockType === null) {
            return $reflector instanceof \ReflectionProperty || $reflector instanceof \ReflectionParameter || $reflector instanceof \ReflectionMethod
                ? $this->resolve($reflector, $owner)
                : null;
        }

        try {
            return $this->resolveDocblockType($docblockType, $reflector, $owner);
        } catch (OpenApiException) {
            if (!isset($this->reportedProperties[$property])) {
                $this->reportedProperties[$property] = true;
                $this->logger?->warning('{subject} has an unsupported type "{type}", ignored', [
                    'subject' => $property,
                    'type' => $docblockType,
                    'at' => $property,
                ]);
            }

            return null;
        }
    }

    /**
     * Resolve a PHP type, written as a docblock writes it, into a SchemaType.
     *
     * Names in the type resolve in the class of `$context`, against its `use` statements, as they
     * would in a docblock there. Without a context they resolve in no class, so each needs to be
     * fully qualified. The owner binds the templates of a class `$context` stands for, see
     * `bindings()`.
     *
     * A type is resolved once for each context and owner. Each answer is a copy, which the caller
     * can change freely.
     *
     * @throws OpenApiException for a type the resolver fails on
     */
    public function resolveDocblockType(string $type, ?\Reflector $context = null, ?ComponentKey $owner = null): ?SchemaType
    {
        $bindings = $context instanceof \Reflector ? $this->bindings($context, $owner) : [];
        $slot = $bindings === [] ? '' : (string) $owner;

        $answers = $context instanceof \Reflector ? $this->resolvedDocblockTypes[$context] ?? [] : $this->resolvedUnscopedDocblockTypes;
        if (!array_key_exists($type, $answers[$slot] ?? [])) {
            try {
                $typeContext = $context instanceof \Reflector ? $this->docblockContexts->createFromReflection($context) : null;
                $answers[$slot][$type] = $this->toSchemaType($this->bindingResolver($bindings)->resolve($type, $typeContext), null);
            } catch (\Throwable $throwable) {
                // not only the exceptions the resolver declares: the caller decides what a failure costs
                $answers[$slot][$type] = $throwable;
            }

            if ($context instanceof \Reflector) {
                $this->resolvedDocblockTypes[$context] = $answers;
            } else {
                $this->resolvedUnscopedDocblockTypes = $answers;
            }
        }

        $resolved = $answers[$slot][$type];
        if ($resolved instanceof \Throwable) {
            throw new OpenApiException("\"{$type}\" is no type the resolver supports", 0, $resolved);
        }

        return $resolved instanceof SchemaType ? clone $resolved : null;
    }

    /**
     * @param ComponentKey|null $owner the key of the component the member is described in, see `resolve()`
     */
    public function getDocblockType(\Reflector $reflector, ?ComponentKey $owner = null): ?Type
    {
        return $this->readDocblockType($reflector, $this->bindings($reflector, $owner));
    }

    /**
     * The templates a class declares, in order. None for a class that cannot be loaded.
     *
     * @return list<string>
     */
    public function templatesOf(string $class): array
    {
        if (!class_exists($class) && !interface_exists($class)) {
            return [];
        }

        return $this->templates[$class] ??= array_keys($this->docblockContexts->createFromClassName($class)->templates);
    }

    /**
     * Name a member for a log message: `Pet::$name`, `Pet::name()`, `$id of Pet::get()`.
     *
     * @deprecated since 7.15, removed in 8.0 - use {@see Label::of()}, or pass the reflector in a message's context
     */
    public function describe(\Reflector $reflector): string
    {
        trigger_deprecation('zircote/swagger-php', '7.15', '%s() is deprecated and will be removed in 8.0; use %s::of()', __METHOD__, Label::class);

        $function = static fn (\ReflectionFunctionAbstract $function): string => $function instanceof \ReflectionMethod
            ? $function->class . '::' . $function->name . '()'
            : $function->name . '()';

        return match (true) {
            $reflector instanceof \ReflectionProperty => $reflector->class . '::$' . $reflector->name,
            $reflector instanceof \ReflectionParameter => '$' . $reflector->name . ' of ' . $function($reflector->getDeclaringFunction()),
            $reflector instanceof \ReflectionFunctionAbstract => $function($reflector),
            default => $reflector::class,
        };
    }

    /**
     * The types an owner binds the templates of a member's class to.
     *
     * Only an owner with type arguments binds, one per template of its class, and only for a
     * property or a promoted constructor parameter written in its class's body. An inherited member
     * and one a trait adds keep their templates: a parent or a trait may declare templates of its
     * own, which `@extends` or `@use` would bind. A class binds its own templates, for a docblock
     * type read in it.
     *
     * @return array<string, Type>
     */
    protected function bindings(\Reflector $reflector, ?ComponentKey $owner): array
    {
        if (!$owner instanceof ComponentKey || $owner->typeArguments === []) {
            return [];
        }

        $templates = $this->templatesOf($owner->class);
        if (count($templates) !== count($owner->typeArguments) || !class_exists($owner->class)) {
            return [];
        }

        $property = match (true) {
            $reflector instanceof \ReflectionProperty => $reflector,
            $reflector instanceof \ReflectionParameter => ClassReflector::promotedProperty($reflector),
            default => null,
        };
        $bound = $reflector instanceof \ReflectionClass
            ? $reflector->name === $owner->class
            : $property instanceof \ReflectionProperty && $this->sourceInspector->declares(new \ReflectionClass($owner->class), $property);

        return $bound ? array_combine($templates, array_map(self::typeOf(...), $owner->typeArguments)) : [];
    }

    /**
     * The docblock resolver, with the templates in `$bindings` bound.
     *
     * Binding needs type-info-extras' resolver, so one a subclass swaps in leaves the templates unbound.
     *
     * @param array<string, Type> $bindings
     */
    protected function bindingResolver(array $bindings): TypeResolverInterface
    {
        return $bindings !== [] && $this->docblockResolver instanceof StringTypeResolver
            ? $this->docblockResolver->withTemplateTypes($bindings)
            : $this->docblockResolver;
    }

    /**
     * The docblock type of a member, with the templates in `$bindings` bound.
     *
     * A docblock the resolver fails on is reported once per member, however many owners read it.
     *
     * @param array<string, Type> $bindings
     */
    protected function readDocblockType(\Reflector $reflector, array $bindings): ?Type
    {
        if (!$reflector instanceof \ReflectionProperty && !$reflector instanceof \ReflectionParameter && !$reflector instanceof \ReflectionFunctionAbstract) {
            return null;
        }

        // a promoted property is typed by its constructor's `@param`
        $declaring = $reflector instanceof \ReflectionProperty ? ClassReflector::promotedParameter($reflector) ?? $reflector : $reflector;

        [$tagName, $docComment] = match (true) {
            $declaring instanceof \ReflectionProperty => ['@var', $declaring->getDocComment()],
            $declaring instanceof \ReflectionParameter => ['@param', $declaring->getDeclaringFunction()->getDocComment()],
            default => ['@return', $declaring->getDocComment()],
        };

        if (!$docComment) {
            return null;
        }

        $resolver = $this->bindingResolver($bindings);

        $typeContext = null;
        foreach ($this->docBlockParser->parsePhpDoc($docComment)?->getTagsByName($tagName) ?? [] as $tag) {
            $tagValue = $tag->value;

            if (
                $tagValue instanceof VarTagValueNode
                || ($tagValue instanceof ParamTagValueNode && '$' . $reflector->getName() === $tagValue->parameterName)
                || $tagValue instanceof ReturnTagValueNode
            ) {
                $typeContext ??= $this->docblockContexts->createFromReflection($reflector);

                try {
                    return $resolver->resolve((string) $tagValue, $typeContext);
                } catch (\Throwable) {
                    // not only the exceptions the resolver declares: a docblock it fails on must not end the build
                    if (!isset($this->reported[$reflector])) {
                        $this->reported[$reflector] = true;
                        $this->logger?->warning('{subject} has an unsupported docblock type "{type}", ignored', [
                            'subject' => $reflector,
                            'type' => (string) $tagValue->type,
                            'at' => $reflector,
                        ]);
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param \ReflectionProperty|\ReflectionParameter|\ReflectionMethod|\ReflectionClassConstant $reflector
     * @param array<string, Type>                                                                 $bindings  the templates bound, see `bindings()`
     */
    protected function doResolve(\Reflector $reflector, array $bindings = []): ?SchemaType
    {
        return $this->toSchemaType($this->readDocblockType($reflector, $bindings), $this->getReflectionType($reflector));
    }

    /**
     * The schema type for a member's docblock type and its declared type.
     *
     * The docblock type is the one mapped where there is one, and the member is nullable where
     * either type is.
     */
    protected function toSchemaType(?Type $docblockType, ?Type $declaredType): ?SchemaType
    {
        if (!$docblockType && !$declaredType) {
            return null;
        }

        $nullable = ($docblockType?->isNullable() || $declaredType?->isNullable()) ? true : null;

        $docblockType = $docblockType instanceof NullableType ? $docblockType->getWrappedType() : $docblockType;
        $declaredType = $declaredType instanceof NullableType ? $declaredType->getWrappedType() : $declaredType;

        $effectiveType = $docblockType ?? $declaredType;
        if (!$effectiveType instanceof Type) {
            return $nullable !== null ? new SchemaType(nullable: $nullable) : null;
        }

        $result = $this->mapType($effectiveType);
        $result->nullable = $nullable;

        $this->applyNativeTypeMapping($result);

        return $result;
    }

    protected function mapType(Type $type): SchemaType
    {
        if ($type instanceof CompositeTypeInterface) {
            return $this->mapCompositeType($type);
        }

        if ($type instanceof BuiltinType) {
            return $this->mapBuiltinType($type);
        }

        if ($type instanceof ObjectType) {
            // In the global namespace a short-name docblock comes back as `\Foo`, while
            // `\Foo` itself comes back as `Foo`. `ComponentIndex` keys on `getClassName()`,
            // which carries no leading slash.
            $className = ltrim($type->getClassName(), '\\');

            if ($className === \stdClass::class) {
                return new SchemaType(type: 'object');
            }

            // the date classes themselves are mapped by name, a subclass of them by what it is
            if (is_a($className, \DateTimeInterface::class, true)) {
                return new SchemaType(type: 'string', format: 'date-time');
            }

            return new SchemaType(type: $className);
        }

        if ($type instanceof IntRangeType) {
            // an open end comes as `PHP_INT_MIN`/`PHP_INT_MAX`, which is no bound of the API
            return new SchemaType(
                type: $type->getTypeIdentifier()->value,
                minimum: \PHP_INT_MIN === $type->getFrom() ? null : $type->getFrom(),
                maximum: \PHP_INT_MAX === $type->getTo() ? null : $type->getTo(),
            );
        }

        if ($type instanceof ExplicitType) {
            return $this->mapExplicitType($type);
        }

        if ($type instanceof ArrayShapeType && [] !== $type->getShape()) {
            return $this->mapArrayShape($type);
        }

        if ($type instanceof CollectionType) {
            // a class that is a collection, such as one implementing `ArrayAccess`, with no type
            // parameters: the class where it is a component, a collection of anything otherwise
            $wrapped = $type->getWrappedType();
            if ($wrapped instanceof ObjectType) {
                $schemaType = $this->mapType($wrapped);
                if ($schemaType->isRef()) {
                    $schemaType->unmatched = $this->mapCollectionType($type);

                    return $schemaType;
                }
            }

            return $this->mapCollectionType($type);
        }

        // `Foo<T>` on a class: the class, with its type arguments for a copy of it to be found by.
        // Arguments that still name a template, as in a generic class's own `Foo<T>`, are no
        // copy's, so the class is left plain. Last, so `array<...>` and `int<...>` reach the arms above.
        if ($type instanceof GenericType) {
            $schemaType = $this->mapType($type->getWrappedType());
            $typeArguments = $type->getVariableTypes();
            if ($schemaType->isRef() && !$this->hasTemplate($typeArguments)) {
                $schemaType->typeArguments = array_map(fn (Type $typeArgument): string => self::typeString($this->plainType($typeArgument)), $typeArguments);
            }

            return $schemaType;
        }

        return new SchemaType();
    }

    /**
     * The type made of symfony/type-info's own types only, at any depth.
     *
     * Type arguments end up in a component key, which is public, so a type only the docblock
     * resolver knows, such as `positive-int`, goes in as the builtin it narrows: `int`.
     */
    protected function plainType(Type $type): Type
    {
        return TypeInfoMapper::map($type, static fn (Type $part): Type => $part instanceof ExplicitType ? $part->getBuiltinType() : $part);
    }

    /**
     * Whether a template is left in any of the types, at any depth.
     *
     * @param list<Type> $types
     */
    protected function hasTemplate(array $types): bool
    {
        $found = false;
        foreach ($types as $type) {
            TypeInfoMapper::map($type, static function (Type $part) use (&$found): Type {
                $found = $found || $part instanceof TemplateType;

                return $part;
            });
        }

        return $found;
    }

    /**
     * A string pseudo-type that rules out the empty string gets `minLength: 1`.
     *
     * The others, such as `numeric-string` or `lowercase-string`, map to their builtin type.
     *
     * @param ExplicitType<TypeIdentifier> $type
     */
    protected function mapExplicitType(ExplicitType $type): SchemaType
    {
        $schemaType = new SchemaType(type: $type->getTypeIdentifier()->value);

        $name = $type->getExplicitType();
        if ($type->isIdentifiedBy(TypeIdentifier::STRING) && (str_starts_with($name, 'non-empty-') || in_array($name, ['non-falsy-string', 'truthy-string'], true))) {
            $schemaType->minLength = 1;
        }

        return $schemaType;
    }

    /**
     * @param CompositeTypeInterface<Type> $type
     */
    protected function mapCompositeType(CompositeTypeInterface $type): SchemaType
    {
        $types = $type->getTypes();

        if ($this->isNonZeroInt($types)) {
            return new SchemaType(type: 'int', not: ['const' => 0]);
        }

        if ($type instanceof UnionType) {
            $builtinTypes = array_filter($types, static fn (Type $part): bool => $part instanceof BuiltinType);
            $otherTypes = array_filter($types, static fn (Type $part): bool => !$part instanceof BuiltinType);

            if ($otherTypes === []) {
                $mappableTypes = array_values(array_filter(
                    array_map(static fn (Type $part): string => (string) $part, $types),
                    $this->typeMapper->hasOpenApiType(...),
                ));

                return new SchemaType(type: [] === $mappableTypes ? null : $mappableTypes);
            }

            $members = [];
            if ($builtinTypes !== []) {
                $builtinSchema = new SchemaType(
                    type: array_values(array_map(static fn (Type $part): string => (string) $part, $builtinTypes)),
                );
                $this->applyNativeTypeMapping($builtinSchema);
                $members[] = $builtinSchema;
            }

            foreach ($otherTypes as $otherType) {
                $members[] = $this->mapType($otherType);
            }

            // integer ranges may overlap or touch, and a value in two of them would fail `oneOf`
            $intRanges = array_filter($otherTypes, static fn (Type $part): bool => $part instanceof IntRangeType);
            if (count($intRanges) > 1) {
                array_walk($members, $this->applyNativeTypeMapping(...));

                return new SchemaType(anyOf: $members);
            }

            return new SchemaType(oneOf: $members);
        }

        if ($type instanceof IntersectionType) {
            $allOf = [];
            foreach ($types as $intersectionType) {
                $allOf[] = $this->mapType($intersectionType);
            }

            return new SchemaType(allOf: $allOf);
        }

        return new SchemaType();
    }

    /**
     * Whether a union's parts are exactly `int<min, -1>` and `int<1, max>`, in either order.
     *
     * @param list<Type> $types
     */
    protected function isNonZeroInt(array $types): bool
    {
        if (2 !== count($types) || !$types[0] instanceof IntRangeType || !$types[1] instanceof IntRangeType) {
            return false;
        }

        $bounds = array_map(static fn (IntRangeType $range): array => [$range->getFrom(), $range->getTo()], $types);
        sort($bounds);

        return [[\PHP_INT_MIN, -1], [1, \PHP_INT_MAX]] === $bounds;
    }

    /**
     * @param BuiltinType<TypeIdentifier> $type
     */
    protected function mapBuiltinType(BuiltinType $type): SchemaType
    {
        $typeName = (string) $type;
        if ($this->typeMapper->hasOpenApiType($typeName)) {
            return new SchemaType(type: $typeName);
        }

        return new SchemaType();
    }

    /**
     * @param CollectionType<BuiltinType<TypeIdentifier::ARRAY>|BuiltinType<TypeIdentifier::ITERABLE>|ObjectType<class-string>|GenericType<BuiltinType<TypeIdentifier::ARRAY>|BuiltinType<TypeIdentifier::ITERABLE>|ObjectType<class-string>>> $type
     */
    protected function mapCollectionType(CollectionType $type): SchemaType
    {
        if ($type->isList() || $type->getCollectionKeyType() instanceof UnionType) {
            return new SchemaType(type: 'array', items: $this->mapNestedType($type->getCollectionValueType()));
        }

        return new SchemaType(type: 'object', additionalProperties: $this->mapNestedType($type->getCollectionValueType()));
    }

    protected function mapArrayShape(ArrayShapeType $type): SchemaType
    {
        $shape = $type->getShape();

        if (array_is_list($shape)) {
            return new SchemaType(type: 'array', items: $this->mapNestedType($type->getCollectionValueType()));
        }

        $properties = [];
        $required = [];
        foreach ($shape as $name => $member) {
            $propertyName = (string) $name;
            $properties[$propertyName] = $this->mapNestedType($member['type']);

            if (!($member['optional'] ?? false)) {
                $required[] = $propertyName;
            }
        }

        $result = new SchemaType(type: 'object', properties: $properties);
        if ([] !== $required) {
            $result->required = $required;
        }

        if ($type->getExtraValueType() instanceof Type) {
            $result->additionalProperties = true;
        }

        return $result;
    }

    /**
     * A type nested in another, an item, a map value or a shape's property, mapped to its OpenAPI type.
     */
    protected function mapNestedType(Type $type): SchemaType
    {
        $schemaType = $this->mapType($type);
        $this->applyNativeTypeMapping($schemaType);

        return $schemaType;
    }

    /**
     * Apply native PHP type to OpenAPI type/format mapping in-place.
     */
    protected function applyNativeTypeMapping(SchemaType $schema): void
    {
        if (is_array($schema->type)) {
            /** @var list<string> $mapped neither array_map() nor toSpecTypes() change a list's shape */
            $mapped = $this->typeMapper->toSpecTypes(
                array_map(static fn ($part): string => strtolower((string) $part), $schema->type),
            );
            $schema->type = $mapped;

            return;
        }

        $mapped = is_string($schema->type) ? $this->typeMapper->map($schema->type) : null;
        if ($mapped === null) {
            // not a native type, and most likely a class name for the ref resolution
            return;
        }

        if ('mixed' === $mapped['type']) {
            $schema->type = null;

            return;
        }

        $schema->type = $mapped['type'];
        if ($mapped['format'] !== null && $schema->format === null) {
            $schema->format = $mapped['format'];
        }
    }

    /**
     * @param \ReflectionProperty|\ReflectionParameter|\ReflectionMethod|\ReflectionClass<object>|\ReflectionClassConstant $reflector
     */
    protected function getReflectionType(\Reflector $reflector): ?Type
    {
        $subject = match (true) {
            $reflector instanceof \ReflectionClass => $reflector->getName(),
            $reflector instanceof \ReflectionMethod => $reflector->getReturnType(),
            default => method_exists($reflector, 'getType') ? $reflector->getType() : null,
        };

        try {
            return $this->declaredTypeResolver->resolve($subject, $this->declaredTypeContexts->createFromReflection($reflector));
        } catch (UnsupportedException) {
            return null;
        }
    }
}
