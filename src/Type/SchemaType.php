<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Type;

use Symfony\Component\TypeInfo\Type;

/**
 * Value object describing the resolved OpenAPI schema type for a PHP reflector.
 *
 * Produced by TypeResolver::resolve() and consumed by both the spec-attributes
 * augmenter and the classic annotation type resolver.
 */
class SchemaType
{
    /**
     * @param string|list<string>|null $type                 The OpenAPI type(s) or a FQCN for object refs
     * @param string|null              $format               OpenAPI format (e.g. int32, date-time)
     * @param bool|null                $nullable             Whether the value can be null
     * @param self|null                $items                For array types: the items schema
     * @param self|bool|null           $additionalProperties For map types: the value schema
     * @param list<self>|null          $oneOf                Union composition
     * @param list<self>|null          $allOf                Intersection composition
     * @param list<self>|null          $anyOf                AnyOf composition
     * @param array{const: mixed}|null $not                  NOT constraint (e.g. non-zero-int)
     * @param int|float|null           $minimum              Numeric minimum
     * @param int|float|null           $maximum              Numeric maximum
     * @param array<string, self>|null $properties           Named properties (from array shapes)
     * @param list<string>|null        $required             Required property names (from array shapes)
     * @param int|null                 $minLength            String minimum length
     * @param self|null                $unmatched            For a class ref: the type to use where the class matches no component
     * @param list<string>|null        $typeArguments        For a class ref to a generic class, such as `Envelope<Customer>`: its type arguments, in order, as strings with their names resolved
     */
    public function __construct(
        public string|array|null $type = null,
        public ?string $format = null,
        public ?bool $nullable = null,
        public ?self $items = null,
        public self|bool|null $additionalProperties = null,
        public ?array $oneOf = null,
        public ?array $allOf = null,
        public ?array $anyOf = null,
        public ?array $not = null,
        public int|float|null $minimum = null,
        public int|float|null $maximum = null,
        public ?array $properties = null,
        public ?array $required = null,
        public ?int $minLength = null,
        public ?self $unmatched = null,
        public ?array $typeArguments = null,
    ) {
    }

    /**
     * A clone holds clones of the types nested in it, so changing it leaves the original alone.
     */
    public function __clone()
    {
        $copy = static fn (self $type): self => clone $type;

        $this->items = $this->items instanceof self ? clone $this->items : null;
        $this->additionalProperties = $this->additionalProperties instanceof self ? clone $this->additionalProperties : $this->additionalProperties;
        $this->oneOf = $this->oneOf === null ? null : array_map($copy, $this->oneOf);
        $this->allOf = $this->allOf === null ? null : array_map($copy, $this->allOf);
        $this->anyOf = $this->anyOf === null ? null : array_map($copy, $this->anyOf);
        $this->properties = $this->properties === null ? null : array_map($copy, $this->properties);
        $this->unmatched = $this->unmatched instanceof self ? clone $this->unmatched : null;
    }

    /**
     * The types nested in this one: items, map values, the members of a composition and the
     * properties of an array shape.
     *
     * The `unmatched` fallback is not one of them: it stands in for the class ref, not beside it.
     *
     * @return list<self>
     */
    public function nested(): array
    {
        return array_values(array_filter(
            [
                $this->items,
                $this->additionalProperties,
                ...$this->oneOf ?? [],
                ...$this->allOf ?? [],
                ...$this->anyOf ?? [],
                ...array_values($this->properties ?? []),
            ],
            static fn (mixed $type): bool => $type instanceof self,
        ));
    }

    /**
     * @phpstan-assert-if-true string $this->type
     */
    public function isRef(): bool
    {
        return is_string($this->type) && !$this->isNativeType();
    }

    protected function isNativeType(): bool
    {
        if (!is_string($this->type)) {
            return false;
        }

        return in_array($this->type, ['string', 'number', 'integer', 'boolean', 'array', 'object', 'null'], true);
    }
}
