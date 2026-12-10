<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Type;

use Radebatz\TypeInfoExtras\Type\ExplicitType;
use Radebatz\TypeInfoExtras\TypeMapper;
use Radebatz\TypeInfoExtras\TypeResolver\StringTypeResolver;
use Symfony\Component\TypeInfo\Type;

/**
 * Reads a PHP type written as a string with its names resolved, such as a component key's type
 * argument, and writes a type as one.
 */
trait TypeStringsTrait
{
    /**
     * The types strings with their names resolved stand for, in order.
     *
     * @param  list<string>      $types
     * @return list<Type<mixed>>
     */
    protected static function typesOf(array $types): array
    {
        $resolver = new StringTypeResolver();

        return array_map($resolver->resolve(...), $types);
    }

    /**
     * A type as its string, so that one type has one string.
     *
     * The string holds symfony/type-info's own types only, at any depth: a type only the docblock
     * resolver knows, such as `positive-int`, is written as the builtin it narrows, `int`. A class
     * name has no leading backslash.
     *
     * @param Type<mixed>|string $type
     */
    protected static function typeString(Type|string $type): string
    {
        $type = is_string($type) ? self::typesOf([$type])[0] : $type;
        $plain = TypeMapper::map($type, static fn (Type $part): Type => $part instanceof ExplicitType ? $part->getBuiltinType() : $part);

        return (string) preg_replace('/(^|[^\w\\\\])\\\\/', '$1', (string) $plain);
    }
}
