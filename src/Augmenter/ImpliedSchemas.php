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
 * A property, parameter or request body typed with a class that has no schema would lose its
 * type, since only a component can be referenced. Where the class can be described without
 * guessing, it is added as if it carried `#[OA\Schema]`, and the augmenters after this one name,
 * fill and reference it as they would a declared schema.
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
            if ($attribute instanceof OA\Property && $attribute->getDocblockType() !== null) {
                $this->collectDocblockType($attribute);

                return;
            }

            $this->collect($attribute->getReflector(), $attribute instanceof OA\RequestBody ? null : $attribute->schema);
        });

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
        if ($schema instanceof OA\Schema && ($schema->ref !== null || $schema->enum !== null)) {
            return;
        }

        if ($reflector instanceof \ReflectionProperty || $reflector instanceof \ReflectionParameter || $reflector instanceof \ReflectionMethod) {
            $this->collectFromType($this->typeResolver->resolve($reflector));
        }
    }

    /**
     * The enums in the docblock type a property is given in code, unless its schema references
     * something or lists its own `enum`.
     */
    protected function collectDocblockType(OA\Property $property): void
    {
        $docblockType = $property->getDocblockType();
        if ($docblockType === null || ($property->schema instanceof OA\Schema && ($property->schema->ref !== null || $property->schema->enum !== null))) {
            return;
        }

        $this->collectFromType($this->typeResolver->resolveDocblockType($docblockType, $property->getReflector()));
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
