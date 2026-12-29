<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Contracts\TypeResolverAwareInterface;
use OpenApi\HybridBridge;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentIndex;
use OpenApi\Specification\ComponentKey;
use OpenApi\Specification\ComponentName;
use OpenApi\Type\SchemaType;
use OpenApi\Type\TypeMapper;
use OpenApi\Type\TypeResolver;
use OpenApi\Type\TypeResolverAwareTrait;
use OpenApi\Undefined;
use OpenApi\Utils\JsonPointer;
use OpenApi\Utils\PipeInterface;
use Psr\Log\LoggerAwareInterface;

/**
 * Infers schema type, format, nullable, items, etc. from PHP type declarations and docblocks.
 *
 * Fills these schemas from type information:
 * - each property, parameter and request body that `Specification\Walker::eachTypedAttribute()`
 *   lists, from its reflector's type;
 * - each schema given a type expression in code, from the expression;
 * - each component schema declared on a method, from the method's return type.
 *
 * A type expression's qualifiers go on each reference to a class it names, except an enum's.
 *
 * Before that, a schema with `properties` or `items` and no `type` is typed `object` or `array`,
 * whether it has a reflector or not.
 *
 * @implements PipeInterface<Specification>
 */
class Types implements PipeInterface, LoggerAwareInterface, TypeResolverAwareInterface
{
    use TypeResolverAwareTrait;

    /** the components a class type is looked up in, by its plain key, in the bucket its use means */
    protected ?ComponentIndex $index = null;

    /** the member whose type is being applied, for the warning when a class in it has no schema */
    protected ?\Reflector $subject = null;

    /** @var array<string, scalar|list<scalar>> the qualifiers of the type being applied, which its references to classes carry */
    protected array $qualifiers = [];

    /** @var \SplObjectStorage<OA\Schema, null> schemas whose `type` this augmenter inferred, not the author */
    protected \SplObjectStorage $inferredTypes;

    /** @var \SplObjectStorage<OA\Property, ComponentKey> the key of the generic class's copy each of its properties is described in */
    protected \SplObjectStorage $owners;

    public function __construct(
        protected TypeResolver $typeResolver = new TypeResolver(),
    ) {
    }

    public function __invoke(mixed $payload): mixed
    {
        $this->index = $payload->buildComponentIndex();
        $this->inferredTypes = new \SplObjectStorage();
        $this->owners = new \SplObjectStorage();

        // a generic class's copy reads its properties with the templates bound to its type arguments
        foreach ($payload->schemas as $schema) {
            $key = $schema->getComponentKey();
            if ($key instanceof ComponentKey && $key->typeArguments !== []) {
                foreach ($schema->properties ?? [] as $property) {
                    $this->owners->offsetSet($property, $key);
                }
            }
        }

        $walker = $payload->getWalker();
        $walker->eachSchema(function (OA\Schema $schema): void {
            $this->inferSchemaType($schema);
            $this->augmentTypedSchema($schema);
        });
        foreach ($payload->schemas as $schema) {
            $this->augmentMethodSchema($schema);
        }
        $walker->eachTypedAttribute(function (OA\Property|OA\Parameter|OA\RequestBody $attribute): void {
            match (true) {
                $attribute instanceof OA\Property => $this->augmentProperty($attribute),
                $attribute instanceof OA\Parameter => $this->augmentParameter($attribute),
                $attribute instanceof OA\RequestBody => $this->augmentRequestBody($attribute),
            };
        });

        return null;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Resolve;
    }

    protected function inferSchemaType(OA\Schema $schema): void
    {
        if ($schema->type !== null) {
            return;
        }

        if ($schema->items instanceof OA\Schema) {
            $schema->type = 'array';
            $this->inferredTypes->offsetSet($schema);
        } elseif ($schema->properties || $schema->patternProperties) {
            $schema->type = 'object';
            $this->inferredTypes->offsetSet($schema);
        }
    }

    /**
     * Types a schema from the type expression it was given in code, unless it is a reference.
     *
     * A schema the type cannot fill in, such as one with a `type` of its own, keeps what it has, and
     * the expression is reported as ignored.
     */
    protected function augmentTypedSchema(OA\Schema $schema): void
    {
        if ($schema->getTypeExpression() === null || $schema->ref !== null) {
            return;
        }

        $resolved = $this->typeResolver->resolveTypeExpressionOf($schema);
        if (!$resolved instanceof SchemaType) {
            return;
        }

        if (!$this->takesType($schema, $resolved)) {
            $this->logger?->warning('{subject} has a type of its own, its type expression "{type}" is ignored', [
                'subject' => $schema,
                'type' => $schema->getTypeExpression(),
                'at' => $schema,
            ]);

            return;
        }

        $this->subject = $schema->getReflector();
        $this->qualifiers = $schema->getTypeQualifiers();
        $this->mergeIntoSchema($schema, $resolved);
        $this->qualifiers = [];
    }

    /**
     * Types a schema declared on a method from the method's return type, unless it was given a type
     * expression.
     */
    protected function augmentMethodSchema(OA\Schema $schema): void
    {
        $reflector = $schema->getReflector();
        if (!$reflector instanceof \ReflectionMethod || $schema->ref !== null || $schema->getTypeExpression() !== null) {
            return;
        }

        $resolved = $this->typeResolver->resolve($reflector);
        if (!$resolved instanceof SchemaType || !$this->describesMethodSchema($resolved)) {
            return;
        }

        $this->subject = $reflector;
        $this->mergeIntoSchema($schema, $resolved);
    }

    /**
     * Whether a return type says what a component declared on the method holds.
     *
     * A plain `array` says nothing about its keys. A class, alone or in a union, says something
     * only where it is a component, and a method's declared return type often names an interface
     * or a framework class that is none, so such a type leaves the schema as declared, unreported.
     */
    protected function describesMethodSchema(SchemaType $schemaType): bool
    {
        foreach ([$schemaType, ...$schemaType->oneOf ?? []] as $member) {
            if ($member->isRef() && $this->countComponents($member->type) !== 1) {
                return false;
            }
        }

        // a plain `array` resolves to items of no type at all
        return $schemaType->type !== 'array'
            || ($schemaType->items instanceof SchemaType && $schemaType->items != new SchemaType())
            || $schemaType->properties !== null
            || $schemaType->additionalProperties !== null;
    }

    protected function augmentRequestBody(OA\RequestBody $requestBody): void
    {
        $reflector = $requestBody->getReflector();
        if ($reflector instanceof \ReflectionParameter) {
            $resolved = $this->typeResolver->resolve($reflector);

            if ($resolved instanceof SchemaType) {
                if ($resolved->type !== null && $resolved->isRef()) {
                    $this->refRequestBody($requestBody, $resolved->type, $reflector);
                }

                if ($resolved->nullable !== null && $requestBody->required === null) {
                    $requestBody->required = !$resolved->nullable;
                }
            }
        }
    }

    protected function augmentProperty(OA\Property $property): void
    {
        $reflector = $property->getReflector();
        if ($reflector instanceof \ReflectionProperty || $reflector instanceof \ReflectionParameter || $reflector instanceof \ReflectionClassConstant) {
            $property->property ??= $reflector->getName();
        }

        // a type expression given in code stands in for the member's, a constant's value included
        if ($reflector instanceof \ReflectionClassConstant && $property->getTypeExpression() === null) {
            $this->augmentConstantProperty($property, $reflector);

            return;
        }

        $this->augmentTypedProperty($property);
    }

    protected function augmentConstantProperty(OA\Property $property, \ReflectionClassConstant $reflector): void
    {
        $value = $reflector->getValue();

        $schema = $property->schema ?? new OA\Schema();
        // Can't use ??= here — const defaults to Undefined::UNDEFINED, not null
        if (Undefined::isDefault($schema->const)) {
            $schema->const = $value;
        }
        // an array constant stays untyped, as it always has
        $schema->type ??= is_array($value) ? null : TypeMapper::valueType($value);
        $property->schema = $schema;
    }

    /**
     * Types a property from the type expression it was given in code, or else from the PHP type of
     * the member behind it, unless its schema is a reference.
     */
    protected function augmentTypedProperty(OA\Property $property): void
    {
        if ($property->schema instanceof OA\Schema && $property->schema->ref !== null) {
            return;
        }

        $owner = $this->owners->offsetExists($property) ? $this->owners->offsetGet($property) : null;
        $resolved = $this->typeResolver->resolveProperty($property, $owner);
        if (!$resolved instanceof SchemaType) {
            return;
        }

        $this->subject = $property->getReflector();
        $this->qualifiers = $property->getTypeQualifiers();
        $property->schema = $this->typedSchema($property->schema, $resolved);
        $this->qualifiers = [];
    }

    protected function augmentParameter(OA\Parameter $parameter): void
    {
        $reflector = $parameter->getReflector();
        if (!$reflector instanceof \ReflectionParameter) {
            return;
        }

        $parameter->name ??= $reflector->getName();

        if ($parameter->schema instanceof OA\Schema && $parameter->schema->ref !== null) {
            return;
        }

        $resolved = $this->typeResolver->resolve($reflector);
        if (!$resolved instanceof SchemaType) {
            return;
        }

        $isNullable = $resolved->nullable === true;

        // PHP nullable type on a parameter means "can be omitted" (required: false),
        // not "accepts null when present" — suppress nullable on the schema
        if ($parameter->required === true || $isNullable) {
            $resolved->nullable = null;
        }

        $this->subject = $reflector;

        // a querystring parameter is described by its content, so it takes no schema
        if ($parameter->in !== OA\ParameterIn::Querystring->value) {
            $parameter->schema = $this->typedSchema($parameter->schema, $resolved);
        }

        // a default means a value exists when the parameter is left out, and one converted from classic
        // keeps classic's rule. A path parameter has `required` already, from `PathItems`
        $hasDefault = $reflector->isDefaultValueAvailable()
            && $parameter->getMeta(HybridBridge::class) !== true;

        $parameter->required ??= !$isNullable && !$hasDefault;
    }

    /**
     * Points a request body at the request body component its parameter's class names.
     *
     * One left with neither a ref nor content is reported, since it describes nothing.
     */
    protected function refRequestBody(OA\RequestBody $requestBody, string $class, \ReflectionParameter $reflector): void
    {
        $count = $this->countComponents($class, 'requestBodies');
        if ($count === 1) {
            $requestBody->ref = $class;

            return;
        }

        if ($requestBody->ref !== null || $requestBody->content !== null) {
            return;
        }

        $message = $count > 1
            ? 'Request body "{class}" matches several request bodies, left empty'
            : 'Request body "{class}" matches no request body, left empty';
        $this->logger?->error($message, [
            'class' => $class,
            'hint' => match (true) {
                $count > 1 => 'reference one by name',
                $this->countComponents($class) === 1 => "its schema belongs in the request body's content",
                default => null,
            },
            'at' => $reflector,
        ]);
    }

    /**
     * How many components a class names by its plain key in a bucket.
     *
     * The class references one only when it is the only one.
     */
    protected function countComponents(string $class, string $bucket = 'schemas'): int
    {
        $key = $bucket === 'schemas' ? $this->schemaKey($class) : new ComponentKey(ltrim($class, '\\'));

        return count($this->index?->findAllByKey($key, $bucket) ?? []);
    }

    /**
     * The key a class in the type being applied looks its schema up by: with the type's qualifiers,
     * unless it is an enum, whose component has a plain key.
     *
     * @param list<string> $typeArguments
     */
    protected function schemaKey(string $class, array $typeArguments = []): ComponentKey
    {
        $class = ltrim($class, '\\');

        return new ComponentKey($class, enum_exists($class) ? [] : $this->qualifiers, $typeArguments);
    }

    /**
     * What to tell about a class in the type being applied that matches no schema or several.
     */
    protected function unmatchedHint(string $class, int $count): ?string
    {
        if ($count > 0) {
            return 'reference one by name';
        }

        return $this->schemaKey($class)->qualifiers === [] ? null : 'none has these qualifiers';
    }

    /**
     * The ref to a class in the type being applied, a `Schema\Ref` where its key has qualifiers.
     */
    protected function refTo(string $class): string|OA\Schema\Ref
    {
        $key = $this->schemaKey($class);

        return $key->isPlain() ? $class : new OA\Schema\Ref(ref: $key->class, qualifiers: $key->qualifiers);
    }

    /**
     * The ref to the copy of a generic class for the type's arguments, or null without one.
     *
     * A copy is a component of its own, named by then, so the ref points at it by name. Without
     * one, such as with no resolver making copies, the use is the plain class's.
     */
    protected function copyRef(SchemaType $schemaType): ?string
    {
        if (!$schemaType->typeArguments || !is_string($schemaType->type)) {
            return null;
        }

        $copies = $this->index?->findAllByKey($this->schemaKey($schemaType->type, $schemaType->typeArguments), 'schemas') ?? [];
        $name = count($copies) === 1 ? ComponentName::of($copies[0]) : null;

        return $name === null ? null : JsonPointer::ref('components', 'schemas', $name);
    }

    /**
     * Whether a class ref matching `$count` components falls back to its `unmatched` type: a
     * collection class with no component is the collection it is.
     *
     * @phpstan-assert-if-true !null $schemaType->unmatched
     */
    protected function fallsBack(SchemaType $schemaType, int $count): bool
    {
        return $count === 0 && $schemaType->unmatched instanceof SchemaType;
    }

    /**
     * The schema typed with the resolved type: a new one where there is none, else the one given.
     */
    protected function typedSchema(?OA\Schema $schema, SchemaType $schemaType): OA\Schema
    {
        if (!$schema instanceof OA\Schema) {
            return $this->schemaTypeToSchema($schemaType);
        }

        $this->mergeIntoSchema($schema, $schemaType);

        return $schema;
    }

    protected function schemaTypeToSchema(SchemaType $schemaType): OA\Schema
    {
        $schema = new OA\Schema();
        $this->applySchemaType($schema, $schemaType);

        return $schema;
    }

    /**
     * Whether a type fills the schema in: one with no type of its own, an array by its `items` the
     * type has items for, or an object by its `properties` the type has properties for.
     */
    protected function takesType(OA\Schema $schema, SchemaType $schemaType): bool
    {
        if ($schema->type === null && $schema->oneOf === null && $schema->allOf === null && $schema->anyOf === null) {
            return true;
        }

        return !$this->hasExplicitType($schema)
            && (($schema->items instanceof OA\Schema && $schemaType->items instanceof SchemaType)
                || ($schema->properties !== null && $schemaType->properties !== null));
    }

    protected function mergeIntoSchema(OA\Schema $schema, SchemaType $schemaType): void
    {
        if ($schema->type === null && $schema->oneOf === null && $schema->allOf === null && $schema->anyOf === null) {
            $this->applySchemaType($schema, $schemaType);
        } elseif (!$this->hasExplicitType($schema) && $schema->items instanceof OA\Schema && $schemaType->items instanceof SchemaType) {
            // an array by its `items` or by shortcut, so the items are what is left to fill
            $this->mergeIntoNested($schema->items, $schemaType->items);
        } elseif (!$this->hasExplicitType($schema) && $schema->properties !== null && $schemaType->properties !== null) {
            // an object by its declared properties, so the shape fills them in and adds the rest
            $this->mergeProperties($schema, $schemaType);
        }

        // a type the author wrote out is the whole type, so the PHP type's `null` is not added to it
        if (!$this->hasExplicitType($schema)) {
            $schema->nullable ??= $schemaType->nullable;
        }
    }

    /**
     * Fills the declared properties from an array shape by name, and adds the shape's other properties.
     *
     * A declared property keeps what its author wrote and takes the rest from the shape. One the
     * shape does not have stays as declared.
     */
    protected function mergeProperties(OA\Schema $schema, SchemaType $schemaType): void
    {
        $declared = [];
        foreach ($schema->properties ?? [] as $property) {
            if ($property->property !== null) {
                $declared[$property->property] = $property;
            }
        }

        foreach ($schemaType->properties ?? [] as $name => $propertyType) {
            if (!isset($declared[$name])) {
                $schema->properties[] = new OA\Property(property: $name, schema: $this->schemaTypeToSchema($propertyType));
            } elseif ($declared[$name]->schema instanceof OA\Schema) {
                $this->mergeIntoNested($declared[$name]->schema, $propertyType);
            } else {
                $declared[$name]->schema = $this->schemaTypeToSchema($propertyType);
            }
        }

        if ($schema->required !== null || $schemaType->required === null) {
            return;
        }

        // the shape's optional keys, with a declared property's own `required` in place of its key's
        $required = $schemaType->required;
        foreach ($declared as $name => $property) {
            if ($property->required === true) {
                $required[] = $name;
            } elseif ($property->required === false) {
                $required = array_diff($required, [$name]);
            }
        }

        $required = array_values(array_unique($required));
        $schema->required = $required === [] ? null : $required;
    }

    /**
     * Fills an `items` or `additionalProperties` schema that has no type of its own from the PHP
     * type, keeping what the author wrote. One with a `ref` stays as written.
     */
    protected function mergeIntoNested(OA\Schema $schema, SchemaType $schemaType): void
    {
        if ($schema->ref === null) {
            $this->mergeIntoSchema($schema, $schemaType);
        }
    }

    /**
     * The type without `null`, for a schema whose author set `nullable: false`.
     *
     * @param  string|list<string> $type
     * @return string|list<string>
     */
    protected function withoutNull(string|array $type): string|array
    {
        $types = array_values(array_diff((array) $type, ['null']));

        return match (count($types)) {
            0 => $type,
            1 => $types[0],
            default => $types,
        };
    }

    /**
     * Whether the author gave the schema its type, rather than a shortcut or this augmenter.
     *
     * `Schema\Items` is always an array, whatever its arguments say, and `inferSchemaType()` types
     * a schema from its `items` or `properties`.
     */
    protected function hasExplicitType(OA\Schema $schema): bool
    {
        if ($schema->oneOf !== null || $schema->allOf !== null || $schema->anyOf !== null) {
            return true;
        }

        return $schema->type !== null
            && !$schema instanceof OA\Schema\Items
            && !$this->inferredTypes->offsetExists($schema);
    }

    protected function applySchemaType(OA\Schema $schema, SchemaType $schemaType): void
    {
        if ($schemaType->nullable !== null && $schema->nullable === null) {
            $schema->nullable = $schemaType->nullable;
        }

        if ($schemaType->type !== null) {
            if ($schemaType->isRef()) {
                // a class is referenced only when it is a component, and never in place of an explicit enum.
                // A use with type arguments, such as `Envelope<Customer>`, means its copy where there is one
                if ($schema->enum === null) {
                    $copy = $this->copyRef($schemaType);
                    $count = $this->countComponents($schemaType->type);
                    if ($copy !== null) {
                        $schema->ref = $copy;
                    } elseif ($count === 1) {
                        $schema->ref = $this->refTo($schemaType->type);
                    } elseif ($this->fallsBack($schemaType, $count)) {
                        $this->applySchemaType($schema, $schemaType->unmatched);
                    } else {
                        $message = $count === 0
                            ? 'Type "{class}" matches no schema, omitted'
                            : 'Type "{class}" matches several schemas, omitted';
                        $this->logger?->error($message, [
                            'class' => (string) $this->schemaKey($schemaType->type),
                            'hint' => $this->unmatchedHint($schemaType->type, $count),
                            'at' => $this->subject,
                        ]);
                    }
                }
            } else {
                $schema->type = $schema->nullable === false ? $this->withoutNull($schemaType->type) : $schemaType->type;
            }
        }

        $schema->format ??= $schemaType->format;
        $schema->minimum ??= $schemaType->minimum;
        $schema->maximum ??= $schemaType->maximum;
        $schema->minLength ??= $schemaType->minLength;

        if ($schemaType->not !== null && !$schema->not instanceof OA\Schema) {
            $schema->not = new OA\Schema(const: $schemaType->not['const']);
        }

        if ($schemaType->items instanceof SchemaType) {
            $schema->type = 'array';
            $schema->items ??= $this->schemaTypeToSchema($schemaType->items);
        }

        if ($schemaType->additionalProperties instanceof SchemaType) {
            if ($schema->additionalProperties instanceof OA\Schema) {
                $this->mergeIntoNested($schema->additionalProperties, $schemaType->additionalProperties);
            } else {
                $schema->additionalProperties ??= $this->schemaTypeToSchema($schemaType->additionalProperties);
            }
        } elseif ($schemaType->additionalProperties === true) {
            $schema->additionalProperties ??= true;
        }

        if ($schemaType->oneOf !== null) {
            // a member typed with a class that is no component matches anything, and so does the union
            $unmatched = [];
            foreach ($schemaType->oneOf as $member) {
                if (!$member->isRef()) {
                    continue;
                }

                $count = $this->countComponents($member->type);
                if ($count === 1 || $this->fallsBack($member, $count)) {
                    continue;
                }

                $unmatched[$member->type] = $count;
            }

            if ($unmatched === []) {
                $schema->oneOf = array_map($this->schemaTypeToSchema(...), $schemaType->oneOf);
            } else {
                foreach ($unmatched as $class => $count) {
                    $message = $count === 0
                        ? 'Type "{class}" matches no schema, omitted with the rest of its union'
                        : 'Type "{class}" matches several schemas, omitted with the rest of its union';
                    $this->logger?->error($message, [
                        'class' => (string) $this->schemaKey($class),
                        'hint' => $this->unmatchedHint($class, $count),
                        'at' => $this->subject,
                    ]);
                }
            }
        }

        if ($schemaType->allOf !== null) {
            $schema->allOf = array_map($this->schemaTypeToSchema(...), $schemaType->allOf);
        }

        if ($schemaType->anyOf !== null) {
            $schema->anyOf = array_map($this->schemaTypeToSchema(...), $schemaType->anyOf);
        }

        if ($schemaType->properties !== null) {
            $schema->type = 'object';
            $schema->properties = [];
            foreach ($schemaType->properties as $name => $propertyType) {
                $schema->properties[] = new OA\Property(property: $name, schema: $this->schemaTypeToSchema($propertyType));
            }
            if ($schemaType->required !== null) {
                $schema->required = $schemaType->required;
            }
        }
    }
}
