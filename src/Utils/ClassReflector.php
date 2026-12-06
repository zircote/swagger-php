<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Utils;

/**
 * Reflects classes by name, and finds the class and promoted members a reflector belongs to.
 *
 * `class_exists()` and friends normally just answer "does this name resolve", but with
 * autoloading enabled a name that resolves to a file which will not link — a parent class
 * or interface it depends on is missing — throws instead of returning `false`. This wraps
 * that so a single unloadable type costs the caller one name, not a fatal error.
 */
class ClassReflector
{
    /**
     * A reflector for the name, or the reason there is none.
     *
     * `$fqdn` is deliberately plain `string`, not `class-string`: the whole point of this
     * method is to accept a name a caller does not yet know resolves to anything.
     *
     * The reason is `null` when nothing by that name exists, and the throwable's message when the
     * name exists but would not load.
     *
     * @return array{0: \ReflectionClass<object>|null, 1: string|null} the reflector, or the reason
     */
    public static function tryReflect(string $fqdn): array
    {
        try {
            if (!class_exists($fqdn) && !interface_exists($fqdn) && !trait_exists($fqdn) && !enum_exists($fqdn)) {
                return [null, null];
            }

            return [new \ReflectionClass($fqdn), null];
        } catch (\Throwable $throwable) {
            return [null, $throwable->getMessage()];
        }
    }

    /**
     * The class itself, the class declaring a member, or null for a parameter of a function.
     *
     * @return \ReflectionClass<object>|null
     */
    public static function classOf(\Reflector $reflector): ?\ReflectionClass
    {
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
     * The property a promoted constructor parameter declares, or null for any other parameter.
     */
    public static function promotedProperty(\ReflectionParameter $parameter): ?\ReflectionProperty
    {
        if (!$parameter->isPromoted()) {
            return null;
        }

        $class = self::classOf($parameter);

        return $class?->hasProperty($parameter->getName()) ? $class->getProperty($parameter->getName()) : null;
    }

    /**
     * The constructor parameter that declares a promoted property, or null for any other property.
     */
    public static function promotedParameter(\ReflectionProperty $property): ?\ReflectionParameter
    {
        if (!$property->isPromoted()) {
            return null;
        }

        foreach ($property->getDeclaringClass()->getConstructor()?->getParameters() ?? [] as $parameter) {
            if ($parameter->getName() === $property->getName()) {
                return $parameter;
            }
        }

        return null;
    }
}
