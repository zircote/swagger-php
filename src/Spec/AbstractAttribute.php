<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Specification\ComponentKey;
use OpenApi\Undefined;
use OpenApi\Utils\SourceLocation;

abstract class AbstractAttribute implements AttributeInterface
{
    protected ?\Reflector $reflector = null;

    protected ?SourceLocation $sourceLocation = null;

    /**
     * @var array<string,mixed>
     */
    protected array $meta = [];

    protected ?Fan $fan = null;

    protected ?ComponentKey $componentKey = null;

    /**
     * The public fields set by the time the constructor ran; names only, so a copy stays cheap.
     *
     * @var list<string>
     */
    protected array $authored = [];

    /** @var (\Closure(object): array<string, mixed>)|null */
    protected static ?\Closure $publicFields = null;

    /**
     * @param array<string,mixed>|null $x
     * @param list<Attachable>|null    $attachables Reusable custom attachable attributes
     * @param Fan|null                 $fan         Where this attribute goes when more than one attribute could hold it
     */
    public function __construct(
        public ?array $x = null,
        public ?array $attachables = null,
        ?Fan $fan = null,
    ) {
        $this->fan = $fan;
        $this->authored = static::authoredFields($this);
    }

    public function isRoot(): bool
    {
        return false;
    }

    public function merge(): array
    {
        return [];
    }

    public function contained(): array
    {
        return [];
    }

    /**
     * The fields that identify this attribute where it has no component name, the first one set
     * used: the key it is filed under in the map holding it, such as a property's name.
     *
     * Joins `AttributeInterface` in 8.0. Added to the interface in a minor, it would break a class
     * implementing the interface without extending this one.
     *
     * @return list<string>
     */
    public function keyFields(): array
    {
        return [];
    }

    public function getReflector(): ?\Reflector
    {
        return $this->reflector;
    }

    /**
     * @return \ReflectionClass<object>|null
     */
    public function getClassReflector(): ?\ReflectionClass
    {
        $reflector = $this->reflector;

        if ($reflector instanceof \ReflectionClass) {
            return $reflector;
        }

        if ($reflector instanceof \ReflectionMethod || $reflector instanceof \ReflectionProperty || $reflector instanceof \ReflectionClassConstant) {
            return $reflector->getDeclaringClass();
        }

        if ($reflector instanceof \ReflectionParameter) {
            $function = $reflector->getDeclaringFunction();

            return $function instanceof \ReflectionMethod ? $function->getDeclaringClass() : null;
        }

        return null;
    }

    /**
     * @return class-string|null
     */
    public function getClassName(): ?string
    {
        return $this->getClassReflector()?->getName();
    }

    public function getShortClassName(): ?string
    {
        return $this->getClassReflector()?->getShortName();
    }

    public function getComponentKey(): ?ComponentKey
    {
        if ($this->componentKey instanceof ComponentKey) {
            return $this->componentKey;
        }

        return $this->reflector instanceof \ReflectionClass ? new ComponentKey($this->reflector->getName()) : null;
    }

    public function setComponentKey(?ComponentKey $componentKey): static
    {
        $this->componentKey = $componentKey;

        return $this;
    }

    public function setReflector(?\Reflector $reflector): static
    {
        $this->reflector = $reflector;
        $this->sourceLocation = null;

        return $this;
    }

    public function getFan(): ?Fan
    {
        return $this->fan;
    }

    public function setFan(?Fan $fan): static
    {
        $this->fan = $fan;

        return $this;
    }

    public function copy(): static
    {
        $copy = clone $this;

        foreach (get_object_vars($copy) as $property => $value) {
            $copy->{$property} = self::copyValue($value);
        }

        return $copy;
    }

    public function getMeta(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->meta) ? $this->meta[$key] : $default;
    }

    public function setMeta(string $key, mixed $value): static
    {
        $this->meta[$key] = $value;

        return $this;
    }

    /**
     * Whether the author set the field: it held something other than a default once the attribute
     * was constructed.
     *
     * A field set later, by an augmenter or anything else, is not authored. An attribute an
     * augmenter constructs itself counts as authored all the same.
     *
     * Joins `AttributeInterface` in 8.0. Added to the interface in a minor, it would break a class
     * implementing the interface without extending this one.
     */
    public function isAuthored(string $field): bool
    {
        return in_array($field, $this->authored, true);
    }

    public function getSourceLocation(): SourceLocation
    {
        if (!$this->sourceLocation instanceof SourceLocation) {
            $this->sourceLocation = $this->reflector instanceof \Reflector
                ? SourceLocation::fromReflector($this->reflector)
                : new SourceLocation();
        }

        return $this->sourceLocation;
    }

    /**
     * The public fields of an attribute holding something other than a default.
     *
     * @return list<string>
     */
    protected static function authoredFields(AttributeInterface $attribute): array
    {
        // bound outside the class, so only the public fields are read; once, as every attribute
        // constructed runs this
        self::$publicFields ??= \Closure::bind(static fn (object $object): array => get_object_vars($object), null, null);

        $authored = [];
        foreach ((self::$publicFields)($attribute) as $field => $value) {
            if ($value !== null && $value !== Undefined::UNDEFINED && $value !== []) {
                $authored[] = $field;
            }
        }

        return $authored;
    }

    /**
     * @template T
     *
     * @param T|list<T>|null $value
     *
     * @return list<T>|null
     */
    protected static function wrapList(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (!is_array($value)) {
            return [$value];
        }

        /** @var list<T> $list array_values() guarantees the list shape the return type declares */
        $list = array_values($value);

        return $list;
    }

    /**
     * A bare schema stands for one media type with that payload and no `mediaType` yet.
     *
     * @param MediaType|list<MediaType>|Schema|null $content
     *
     * @return list<MediaType>|null
     */
    protected static function wrapContent(MediaType|Schema|array|null $content): ?array
    {
        return $content instanceof Schema ? [new MediaType(schema: $content)] : self::wrapList($content);
    }

    protected static function copyValue(mixed $value): mixed
    {
        if ($value instanceof AttributeInterface) {
            return $value->copy();
        }

        return is_array($value) ? array_map(self::copyValue(...), $value) : $value;
    }
}
