<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Specification;

use OpenApi\OpenApiException;
use Symfony\Component\TypeInfo\Type;

/**
 * Which component a use means: a class, its type arguments, plus the qualifiers that tell its descriptions apart.
 *
 * A key without type arguments or qualifiers is plain, and is what a class name written as a
 * `$ref` or a property typed with a class looks up. A class can be described more than once, such as once per
 * serialization group, and each further description adds qualifiers to tell it apart.
 * The key is not the component's name: two keys can be told apart before either has a name.
 *
 * Qualifiers are one level deep, a name mapped to a scalar or a list of scalars. Names are sorted,
 * and so is each list, so two keys built in a different order are the same key and a list acts as
 * a set. A value whose order matters goes in as one string.
 *
 * Type arguments make a use of a generic class, such as `Envelope<Customer>`, a type of its own,
 * whatever qualifiers it has besides. They are kept in order, as types.
 */
readonly class ComponentKey implements \Stringable
{
    /**
     * @var array<string, scalar|list<scalar>>
     */
    public array $qualifiers;

    /**
     * @var list<Type>
     */
    public array $typeArguments;

    /**
     * @param array<string, mixed> $qualifiers    a scalar or a list of scalars each, checked here
     * @param list<mixed>          $typeArguments a type each, checked here
     */
    public function __construct(
        public string $class,
        array $qualifiers = [],
        array $typeArguments = [],
    ) {
        if (array_filter($typeArguments, fn (mixed $typeArgument): bool => !$typeArgument instanceof Type) !== []) {
            throw new OpenApiException("Component key type arguments of {$class} must be a list of types");
        }

        $this->typeArguments = array_values($typeArguments);

        foreach ($qualifiers as $name => $value) {
            if (is_array($value)) {
                if (!array_is_list($value) || array_filter($value, fn (mixed $item): bool => !is_scalar($item)) !== []) {
                    throw new OpenApiException("Component key qualifier '{$name}' of {$class} must be a scalar or a list of scalars");
                }

                sort($value);
                $qualifiers[$name] = $value;
            } elseif (!is_scalar($value)) {
                throw new OpenApiException("Component key qualifier '{$name}' of {$class} must be a scalar or a list of scalars");
            }
        }

        ksort($qualifiers);
        $this->qualifiers = $qualifiers;
    }

    /**
     * The class, followed by the type arguments in angle brackets and the qualifiers as JSON when
     * there are any. Equal keys give equal strings.
     *
     * A class name is written without a leading backslash, however the type has it:
     * `App\Envelope<App\Customer>`.
     */
    public function __toString(): string
    {
        $typeArguments = array_map(
            // the type's own string, which writes a class name with a leading backslash or without
            static fn (Type $typeArgument): string => (string) preg_replace('/(^|[^\w\\\\])\\\\/', '$1', (string) $typeArgument),
            $this->typeArguments,
        );

        return $this->class
            . ($typeArguments === [] ? '' : '<' . implode(',', $typeArguments) . '>')
            . ($this->qualifiers === [] ? '' : json_encode($this->qualifiers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * The key a `$ref` string looks its component up by.
     *
     * Null for a JSON pointer, and for a ref to another document, such as a URL or a file: a class
     * name never has a `:`, `/` or `#`, and a document has its extension. A ref into this document
     * that is not a pointer, such as `#Pet`, is still a key, so a mistyped pointer is reported.
     *
     * Null for a ref with `<`, `>`, `{` or `}` too. A key's string writes its type arguments and
     * qualifiers with them, so `App\Envelope<App\Customer>` read as a class would equal the key
     * with that type argument.
     *
     * @param array<string, mixed> $qualifiers
     */
    public static function fromRef(string $ref, array $qualifiers = []): ?self
    {
        if (strpbrk($ref, '<>{}') !== false) {
            return null;
        }

        if (str_starts_with($ref, '#')) {
            return str_starts_with($ref, '#/') ? null : new self($ref, $qualifiers);
        }

        if (strpbrk($ref, ':/#') !== false || preg_match('/\.(json|ya?ml)$/i', $ref) === 1) {
            return null;
        }

        return new self($ref, $qualifiers);
    }

    /**
     * Whether the key is the class alone, without type arguments or qualifiers.
     */
    public function isPlain(): bool
    {
        return $this->qualifiers === [] && $this->typeArguments === [];
    }

    public function equals(self $other): bool
    {
        return (string) $this === (string) $other;
    }
}
