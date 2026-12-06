<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Resolver;

use OpenApi\Assembler;
use OpenApi\Contracts\KeyResolverInterface;
use OpenApi\Contracts\TypeResolverAwareInterface;
use OpenApi\Resolver\Concerns\KeyResolverTrait;
use OpenApi\Spec as OA;
use OpenApi\Specification\ComponentKey;
use OpenApi\Type\TypeResolver;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\EnumType;
use Symfony\Component\TypeInfo\Type\ObjectType;

/**
 * Makes the copy of a generic class for a set of type arguments, such as `Envelope<Customer>`.
 *
 * Not in the default chain: add it with `Builder::withResolver()` to get a component per set of
 * type arguments. Without it, a use of a generic class references the plain class.
 *
 * The copy is the class's own `#[OA\Schema]`, collected again so it has attribute instances of its
 * own, and filed under the key with the type arguments. It keeps no name the class gives itself,
 * so the namer names it from the key. `Augmenter\Types` types its properties with the class's
 * templates bound to the arguments.
 *
 * Supported so far: a class with one `#[OA\Schema]` of its own, one type argument per template,
 * each a class. Any other use keeps the plain schema, with a warning. A key with qualifiers, or
 * without type arguments, is left to the next resolver.
 */
class Generics implements KeyResolverInterface, TypeResolverAwareInterface, LoggerAwareInterface
{
    use KeyResolverTrait;
    use LoggerAwareTrait;

    public function __construct(protected TypeResolver $typeResolver = new TypeResolver())
    {
    }

    public function setTypeResolver(TypeResolver $typeResolver): static
    {
        $this->typeResolver = $typeResolver;

        return $this;
    }

    public function resolveKey(ComponentKey $key, Assembler $assembler): bool
    {
        if ($key->typeArguments === [] || $key->qualifiers !== [] || !class_exists($key->class)) {
            return false;
        }

        $templates = $this->typeResolver->templatesOf($key->class);
        $refusal = match (true) {
            $templates === [] => ['Type "{type}" names a class without templates, using the plain schema', null],
            count($templates) !== count($key->typeArguments) => ['Type "{type}" does not give one type argument per template of its class, using the plain schema', null],
            !$this->allClasses($key->typeArguments) => ['Type "{type}" has a type argument that is no class, using the plain schema', 'only classes are supported as type arguments so far'],
            default => null,
        };
        if ($refusal !== null) {
            $this->logger?->warning($refusal[0], ['type' => (string) $key, 'hint' => $refusal[1]]);

            return false;
        }

        $class = new \ReflectionClass($key->class);
        $schemas = $this->schemasOf($class, $assembler);
        if (count($schemas) !== 1) {
            $this->logger?->warning(
                $schemas === []
                    ? 'Type "{type}" names a class without a schema of its own, using the plain schema'
                    : 'Type "{type}" names a class with several schemas, using the plain schema',
                ['type' => (string) $key, 'hint' => $schemas === [] ? "add #[OA\\Schema] to {$class->getShortName()}" : null],
            );

            return false;
        }

        [$copy] = $schemas;
        $copy->component = null;
        $assembler->getSpecification()->add($copy->setComponentKey($key));

        return true;
    }

    /**
     * Whether each type argument is a class, not an enum, a builtin or another generic.
     *
     * @param list<Type> $typeArguments
     */
    protected function allClasses(array $typeArguments): bool
    {
        foreach ($typeArguments as $typeArgument) {
            if (!$typeArgument instanceof ObjectType || $typeArgument instanceof EnumType) {
                return false;
            }
        }

        return true;
    }

    /**
     * The schemas a class declares on itself, collected anew, so a copy changes none another uses.
     *
     * @param \ReflectionClass<object> $class
     *
     * @return list<OA\Schema>
     */
    protected function schemasOf(\ReflectionClass $class, Assembler $assembler): array
    {
        $scratch = new Assembler(attributeFactory: $assembler->getAttributeFactory());
        $scratch->collect($class);

        return array_values(array_filter(
            $scratch->getSpecification()->schemas,
            static fn (OA\Schema $schema): bool => $schema->getReflector() instanceof \ReflectionClass
                && $schema->getReflector()->getName() === $class->getName(),
        ));
    }
}
