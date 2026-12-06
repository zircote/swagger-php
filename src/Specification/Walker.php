<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Specification;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Contracts\RefInterface;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use OpenApi\Utils\JsonPointer;

/**
 * Traversal helpers for walking the Specification tree.
 */
class Walker
{
    /**
     * The visits `deferredVisit()` registered for the next `visitDeferred()`, in registration order.
     *
     * @var list<array{list<class-string<AttributeInterface>>, callable}>
     */
    protected array $deferred = [];

    public function __construct(
        protected readonly Specification $specification,
    ) {
    }

    /**
     * Walk every Schema in the specification, recursively into nested schemas.
     *
     * @param callable(OA\Schema): void $visitor
     */
    public function eachSchema(callable $visitor): void
    {
        $this->visit(OA\Schema::class, $visitor);
    }

    /**
     * Walk every attribute whose schema can be inferred from its reflector's PHP type.
     *
     * That is each property in a schema's `properties`, with that schema, and each parameter and
     * request body: the attributes `Augmenter\Types` types.
     *
     * Whether the reflector carries a type, and whether the attribute's schema leaves room for
     * one, is the visitor's to decide.
     *
     * @param callable(OA\Property|OA\Parameter|OA\RequestBody, ?OA\Schema): void $visitor
     */
    public function eachTypedAttribute(callable $visitor): void
    {
        // one walk for all three kinds; each walk visits the whole document
        $this->visit(AttributeInterface::class, static function (AttributeInterface $attribute) use ($visitor): void {
            if ($attribute instanceof OA\Schema) {
                foreach ($attribute->properties ?? [] as $property) {
                    $visitor($property, $attribute);
                }
            } elseif ($attribute instanceof OA\Parameter || $attribute instanceof OA\RequestBody) {
                $visitor($attribute, null);
            }
        });
    }

    /**
     * Walk every attribute in the specification that has a ref.
     *
     * The visitor also gets the attribute the ref is written on. That is the ref itself, except for
     * the refs made here from a discriminator's mapping or a security requirement, which belong to
     * no attribute in the specification: for those it is the schema or the requirement.
     *
     * @param callable(RefInterface, AttributeInterface): void $visitor
     */
    public function eachRef(callable $visitor): void
    {
        $this->visit(AttributeInterface::class, $this->refVisitor($visitor));
    }

    /**
     * Walk every attribute that has a ref, as `eachRef()` does, but not into the given attributes.
     *
     * An excluded attribute and everything it holds are left out, wherever they sit in the
     * specification.
     *
     * @param list<AttributeInterface>                         $excluded
     * @param callable(RefInterface, AttributeInterface): void $visitor
     */
    public function eachRefOutside(array $excluded, callable $visitor): void
    {
        $seen = new \SplObjectStorage();
        foreach ($excluded as $attribute) {
            $seen->offsetSet($attribute);
        }

        $this->walkSpecification(AttributeInterface::class, $this->refVisitor($visitor), $seen);
    }

    /**
     * Walk every attribute that has a ref, as `eachRef()` does, in the given attribute and what it holds only.
     *
     * @param callable(RefInterface, AttributeInterface): void $visitor
     */
    public function eachRefIn(AttributeInterface $attribute, callable $visitor): void
    {
        $this->walk(AttributeInterface::class, $this->refVisitor($visitor), [$attribute]);
    }

    /**
     * Walk every attribute that is an instance of `$visitee`, or of any class in it.
     *
     * Each call walks the whole specification, so a pass after several kinds of attribute
     * names them all in one call. They arrive in walk order, not grouped by class.
     *
     * @template T of AttributeInterface
     *
     * @param class-string<T>|list<class-string<T>> $visitee
     * @param callable(T): void                     $visitor
     */
    public function visit(string|array $visitee, callable $visitor): void
    {
        $this->walkSpecification($visitee, $visitor, new \SplObjectStorage());
    }

    /**
     * Registers a visit like `visit()`, run by the next `visitDeferred()` rather than now.
     *
     * Nothing is visited before then, so what the visitor collects is ready once
     * `visitDeferred()` returns, not when this does.
     *
     * @template T of AttributeInterface
     *
     * @param class-string<T>|list<class-string<T>> $visitee
     * @param callable(T): void                     $visitor
     */
    public function deferredVisit(string|array $visitee, callable $visitor): void
    {
        $this->deferred[] = [(array) $visitee, $visitor];
    }

    /**
     * Runs every visit `deferredVisit()` registered, in one walk of the specification.
     *
     * Each attribute goes to every visit whose classes it matches, in registration order, so a
     * visitor sees the same attributes in the same order as its own `visit()` would. The visits
     * share the walk, so a visitor must not change the specification. What ran is dropped, so a
     * second call runs only what was registered since.
     */
    public function visitDeferred(): void
    {
        $deferred = $this->deferred;
        $this->deferred = [];

        if ($deferred === []) {
            return;
        }

        $this->visit(AttributeInterface::class, static function (AttributeInterface $attribute) use ($deferred): void {
            foreach ($deferred as [$visitee, $visitor]) {
                foreach ($visitee as $class) {
                    if ($attribute instanceof $class) {
                        $visitor($attribute);
                        break;
                    }
                }
            }
        });
    }

    /**
     * Walk the whole specification, skipping what `$seen` already holds.
     *
     * One `$seen` serves every bucket: an attribute reachable from two of them, such as an
     * operation held both directly and inside a path item, is still one attribute.
     *
     * @template T of AttributeInterface
     *
     * @param class-string<T>|list<class-string<T>> $visitee
     * @param callable(T): void                     $visitor
     * @param \SplObjectStorage<object, mixed>      $seen
     */
    protected function walkSpecification(string|array $visitee, callable $visitor, \SplObjectStorage $seen): void
    {
        foreach (get_object_vars($this->specification) as $buckets) {
            $this->walk($visitee, $visitor, $buckets instanceof AttributeInterface ? [$buckets] : (array) $buckets, $seen);
        }
    }

    /**
     * The visitor that hands each ref in an attribute, and the attribute it is written on, to `$visitor`.
     *
     * @param callable(RefInterface, AttributeInterface): void $visitor
     *
     * @return callable(AttributeInterface): void
     */
    protected function refVisitor(callable $visitor): callable
    {
        return static function (AttributeInterface $attribute) use ($visitor): void {
            if ($attribute instanceof RefInterface && $attribute->getRefValue() !== null) {
                $visitor($attribute, $attribute);
            }

            // special case
            if ($attribute instanceof OA\Schema && $attribute->discriminator instanceof OA\Discriminator) {
                foreach ($attribute->discriminator->mapping ?? [] as $ref) {
                    $visitor(new OA\Schema(ref: $ref), $attribute);
                }
            }

            // special case
            if ($attribute instanceof OA\Security\Requirement) {
                foreach (array_keys($attribute->toArray()) as $schemeName) {
                    $visitor(new OA\Security\Scheme(ref: JsonPointer::ref('components', 'securitySchemes', $schemeName)), $attribute);
                }
            }
        };
    }

    /**
     * @template T of AttributeInterface
     *
     * @param class-string<T>|list<class-string<T>> $visitee
     * @param callable(T): void                     $visitor
     * @param array<mixed>                          $candidates
     * @param \SplObjectStorage<object, mixed>|null $seen
     */
    protected function walk(string|array $visitee, callable $visitor, array $candidates, ?\SplObjectStorage $seen = null): void
    {
        $seen ??= new \SplObjectStorage();

        foreach ($candidates as $candidate) {
            if ($candidate instanceof AttributeInterface) {
                if ($seen->offsetExists($candidate)) {
                    continue;
                }
                $seen->offsetSet($candidate);

                foreach (get_object_vars($candidate) as $property) {
                    if ($property instanceof AttributeInterface) {
                        $this->walk($visitee, $visitor, [$property], $seen);
                    } elseif (is_array($property)) {
                        $this->walk($visitee, $visitor, $property, $seen);
                    }
                }

                foreach ((array) $visitee as $class) {
                    if ($candidate instanceof $class) {
                        $visitor($candidate);
                        break;
                    }
                }
            }
        }
    }
}
