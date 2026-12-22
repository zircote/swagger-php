<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Augmenter;

use OpenApi\Contracts\TypeResolverAwareInterface;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Specification\ComponentKey;
use OpenApi\Type\SchemaType;
use OpenApi\Type\TypeMapper;
use OpenApi\Type\TypeResolver;
use OpenApi\Type\TypeResolverAwareTrait;
use OpenApi\Utils\PipeInterface;
use Psr\Log\LoggerAwareInterface;

/**
 * Adds the schemas the document's types imply but nobody declared.
 *
 * A property, parameter, request body or schema given a type expression, typed with a class that
 * has no schema, would lose its type, since only a component can be referenced. Where the class
 * can be described without guessing, it is added as if it carried `#[OA\Schema]`, and the
 * augmenters after this one name, fill and reference it as they would a declared schema.
 *
 * Today that is a PHP enum, whose cases are the whole description: `Names` names it, `Enums` fills
 * its cases and `Types` references it. A backed enum's schema takes the backing type, so it lists
 * the backing values, which is what a backed enum serialises to. A bare `#[OA\Schema]` on the enum
 * lists the case names instead.
 *
 * @implements PipeInterface<Specification>
 */
class ImpliedSchemas implements PipeInterface, LoggerAwareInterface, TypeResolverAwareInterface
{
    use TypeResolverAwareTrait;

    /** @var array<class-string<\UnitEnum>, true> */
    protected array $enums = [];

    public function __construct(
        protected TypeResolver $typeResolver = new TypeResolver(),
    ) {
    }

    public function __invoke(mixed $payload): mixed
    {
        $this->enums = [];

        $payload->getWalker()->eachTypedAttribute(function (OA\Property|OA\Parameter|OA\RequestBody $attribute): void {
            match (true) {
                $attribute instanceof OA\Property => $this->collectProperty($attribute),
                default => $this->collect($attribute->getReflector(), $attribute instanceof OA\RequestBody ? null : $attribute->schema),
            };
        });
        $payload->getWalker()->eachSchema($this->collectSchema(...));

        $index = $payload->buildComponentIndex();
        foreach (array_keys($this->enums) as $enum) {
            if ($index->hasKey(new ComponentKey($enum))) {
                continue;
            }

            $reflector = new \ReflectionEnum($enum);
            $schema = new OA\Schema(type: TypeMapper::enumType($reflector));
            $schema->setReflector($reflector);
            $payload->add($schema);
        }

        return null;
    }

    public function group(): string|\BackedEnum
    {
        return Group::Resolve;
    }

    /**
     * The enums in a member's type, unless its schema references something or lists its own
     * `enum`, which `Types` keeps in place of a reference.
     */
    protected function collect(?\Reflector $reflector, ?OA\Schema $schema = null): void
    {
        if (!$this->mayReference($schema)) {
            return;
        }

        if ($reflector instanceof \ReflectionProperty || $reflector instanceof \ReflectionParameter || $reflector instanceof \ReflectionMethod) {
            $this->collectFromType($this->typeResolver->resolve($reflector));
        }
    }

    /**
     * The enums in a property's type, the type expression it was given in code or its member's, unless
     * its schema references something or lists its own `enum`.
     */
    protected function collectProperty(OA\Property $property): void
    {
        if ($this->mayReference($property->schema)) {
            $this->collectFromType($this->typeResolver->resolveProperty($property));
        }
    }

    /**
     * The enums in the type expression a schema was given in code, unless it references something
     * or lists its own `enum`.
     */
    protected function collectSchema(OA\Schema $schema): void
    {
        if ($schema->getTypeExpression() !== null && $this->mayReference($schema)) {
            $this->collectFromType($this->typeResolver->resolveTypeExpressionOf($schema));
        }
    }

    /**
     * Whether `Types` may reference an enum in the type: not where the schema references something or lists its own `enum`.
     */
    protected function mayReference(?OA\Schema $schema): bool
    {
        return !$schema instanceof OA\Schema || ($schema->ref === null && $schema->enum === null);
    }

    protected function collectFromType(?SchemaType $type): void
    {
        if (!$type instanceof SchemaType) {
            return;
        }

        $class = $type->isRef() ? ltrim($type->type, '\\') : null;
        if ($class !== null && is_a($class, \UnitEnum::class, true)) {
            $this->enums[$class] = true;
        }

        foreach ($type->nested() as $nested) {
            $this->collectFromType($nested);
        }
    }
}
