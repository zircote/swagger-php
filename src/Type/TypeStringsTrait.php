<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Type;

use Radebatz\TypeInfoExtras\TypeResolver\StringTypeResolver;
use Symfony\Component\TypeInfo\Type;

/**
 * Reads a PHP type written as a string with its names resolved, such as a component key's type
 * argument, and writes a type as one.
 */
trait TypeStringsTrait
{
    /**
     * The type a string with its names resolved stands for.
     *
     * @return Type<mixed>
     */
    protected static function typeOf(string $type): Type
    {
        /** @var array<string, Type<mixed>> $types */
        static $types = [];
        static $resolver = null;
        $resolver ??= new StringTypeResolver();

        return $types[$type] ??= $resolver->resolve($type);
    }

    /**
     * A type as its string, with no leading backslash on a class name, so that one type has one string.
     *
     * @param Type<mixed>|string $type
     */
    protected static function typeString(Type|string $type): string
    {
        $type = is_string($type) ? self::typeOf($type) : $type;

        return (string) preg_replace('/(^|[^\w\\\\])\\\\/', '$1', (string) $type);
    }
}
