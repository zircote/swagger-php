<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Contracts\AttributeTranslatorInterface;
use OpenApi\Spec as OA;
use OpenApi\Utils\AttributeFactory;

/**
 * Collects OpenAPI spec attributes from PHP reflectors and assembles them into a Specification.
 *
 * Resolution is purely attribute-relationship driven — no PHP structural semantics:
 *
 * 1. Merge (resolveNesting): sibling attributes on the same reflector are merged
 *    using merge() — e.g., a Schema adjacent to a Property fills the Property's $schema slot.
 *
 * 2. Absorb (resolveHierarchy): resolved attributes flow upward level by level using
 *    contained() (first match wins). Roots that aren't absorbed pass through to the spec.
 *
 * @phpstan-import-type AttributeReflector from AttributeTranslatorInterface
 */
class Assembler
{
    /**
     * Member attributes of a class without attributes of its own that a schema on the class would hold.
     *
     * @var array<class-string, list<AttributeInterface>>
     */
    protected array $unattached = [];

    public function __construct(
        protected Specification $specification = new Specification(),
        protected AttributeFactory $attributeFactory = new AttributeFactory(),
    ) {
    }

    public function getSpecification(): Specification
    {
        return $this->specification;
    }

    public function getAttributeFactory(): AttributeFactory
    {
        return $this->attributeFactory;
    }

    /**
     * Collect all OpenAPI attributes from the given reflectors into the specification.
     *
     * @param AttributeReflector ...$reflectors
     */
    public function collect(\ReflectionClass|\ReflectionMethod|\ReflectionProperty|\ReflectionParameter|\ReflectionClassConstant ...$reflectors): static
    {
        foreach ($reflectors as $reflector) {
            $this->collectFromReflector($reflector);
        }

        return $this;
    }

    /**
     * Adds a schema for a collected class whose members carry attributes a schema holds, as if the
     * class carried `#[OA\Schema]`.
     *
     * Returns whether the class has such members. A class with attributes of its own, a trait and an
     * enum have none.
     *
     * @param \ReflectionClass<object> $class
     */
    public function addImpliedSchema(\ReflectionClass $class): bool
    {
        $members = $this->unattached[$class->getName()] ?? [];
        if ($members === []) {
            return false;
        }

        $schema = new OA\Schema();
        $schema->setReflector($class);
        $this->attributeFactory->resolveHierarchy([$schema], $members);

        unset($this->unattached[$class->getName()]);
        $this->specification->add($schema);

        return true;
    }

    /**
     * The member attributes of each collected class that a schema on the class would hold, where the
     * class carries no attributes of its own.
     *
     * @internal read by `Resolver` to report the ones left over
     *
     * @return array<class-string, list<AttributeInterface>>
     */
    public function getUnattached(): array
    {
        return $this->unattached;
    }

    /**
     * @param AttributeReflector $reflector
     */
    protected function collectFromReflector(\ReflectionClass|\ReflectionMethod|\ReflectionProperty|\ReflectionParameter|\ReflectionClassConstant $reflector): void
    {
        $this->attributeFactory->resetTranslators();

        $this->specification->add(...$this->resolveReflector($reflector));
    }

    /**
     * @param AttributeReflector $reflector
     *
     * @return list<AttributeInterface>
     */
    protected function resolveReflector(\ReflectionClass|\ReflectionMethod|\ReflectionProperty|\ReflectionParameter|\ReflectionClassConstant $reflector): array
    {
        if (!$reflector instanceof \ReflectionClass) {
            return $this->attributeFactory->fromReflector($reflector);
        }

        $outer = $this->attributeFactory->fromReflector($reflector);
        unset($this->unattached[$reflector->getName()]);
        $inner = $this->attributeFactory->membersOf($reflector);

        if ($outer === [] && $inner === []) {
            return [];
        }

        $resolved = $this->attributeFactory->withoutStrayComponents($outer, $this->attributeFactory->resolveHierarchy($outer, $inner));

        $roots = [];
        foreach ($resolved as $attribute) {
            if ($attribute->isRoot()) {
                $roots[] = $attribute;
            } elseif ($outer === []) {
                if ($this->impliesSchema($reflector, $attribute)) {
                    $this->unattached[$reflector->getName()][] = $attribute;
                }
            } else {
                throw OpenApiException::fromSource(
                    sprintf('Non-root attribute %s remains after resolution', $attribute::class),
                    $attribute->getSourceLocation(),
                );
            }
        }

        return $roots;
    }

    /**
     * Whether a member attribute would make its class a schema: one a schema holds, on a class that
     * can be one.
     *
     * @param \ReflectionClass<object> $class
     */
    protected function impliesSchema(\ReflectionClass $class, AttributeInterface $attribute): bool
    {
        if ($class->isTrait() || $class->isEnum()) {
            return false;
        }

        foreach (array_keys($attribute->contained()) as $type) {
            if (is_a(OA\Schema::class, $type, true)) {
                return true;
            }
        }

        return false;
    }
}
