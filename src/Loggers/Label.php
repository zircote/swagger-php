<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Loggers;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Spec as OA;
use OpenApi\Specification;

/**
 * How a message names what it is about.
 *
 * An attribute reads as in code, `OA\Schema(component: "Pet")`. A PHP member is named by its kind,
 * `Property App\Pet::$name`.
 *
 * One field identifies the attribute: its component name where it has one, otherwise the first of
 * its `keyFields()` that is set. A field the author wrote comes before one filled in later, so a
 * generated `operationId` gives way to the path. Without a value there, the class alone.
 * An attribute class outside the spec namespace is named by its short name.
 */
class Label
{
    protected const SPEC_NAMESPACE = 'OpenApi\\Spec\\';

    public static function of(AttributeInterface|Specification|\Reflector $attribute): string
    {
        if ($attribute instanceof Specification) {
            return 'Components';
        }

        if ($attribute instanceof \Reflector) {
            return self::member($attribute);
        }

        // an anonymous class is named by the class it extends
        $class = new \ReflectionClass($attribute);
        while ($class->isAnonymous() && $class->getParentClass() instanceof \ReflectionClass) {
            $class = $class->getParentClass();
        }
        $label = str_starts_with($class->name, self::SPEC_NAMESPACE)
            ? 'OA\\' . substr($class->name, strlen(self::SPEC_NAMESPACE))
            : $class->getShortName();

        $fields = self::fields($attribute);
        if ($attribute instanceof OA\AbstractAttribute) {
            // a field the author wrote first, so a generated operationId gives way to the path
            usort($fields, static fn (string $one, string $other): int => (int) $attribute->isAuthored($other) <=> (int) $attribute->isAuthored($one));
        }

        foreach ($fields as $field) {
            $value = $attribute->{$field} ?? null;
            if (is_string($value)) {
                return $label . '(' . $field . ': "' . str_replace('"', '\\"', $value) . '")';
            }
            if (is_int($value)) {
                return $label . '(' . $field . ': ' . $value . ')';
            }
        }

        return $label;
    }

    /**
     * @return list<string>
     */
    protected static function fields(AttributeInterface $attribute): array
    {
        return [
            ...(property_exists($attribute, 'component') ? ['component'] : []),
            ...($attribute instanceof OA\AbstractAttribute ? $attribute->keyFields() : []),
        ];
    }

    protected static function member(\Reflector $member): string
    {
        return match (true) {
            $member instanceof \ReflectionMethod => 'Method ' . $member->class . '::' . $member->name . '()',
            $member instanceof \ReflectionProperty => 'Property ' . $member->class . '::$' . $member->name,
            $member instanceof \ReflectionClassConstant => 'Constant ' . $member->class . '::' . $member->name,
            $member instanceof \ReflectionParameter => 'Parameter $' . $member->name . ' of '
                . (($class = $member->getDeclaringClass()) instanceof \ReflectionClass ? $class->name . '::' : '')
                . $member->getDeclaringFunction()->name . '()',
            $member instanceof \ReflectionFunction => 'Function ' . $member->name . '()',
            $member instanceof \ReflectionClass => 'Class ' . $member->name,
            default => $member::class,
        };
    }
}
