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
 * A plain `OA\Operation` names its method as well, which its subclasses carry in their name.
 * An attribute class outside the spec namespace is named by its short name.
 */
class Label
{
    protected const SPEC_NAMESPACE = 'OpenApi\\Spec\\';

    /**
     * @param string ...$fields for an attribute, the fields to try in place of its own; the first
     *                          one set names it, after the method of a plain `OA\Operation`
     */
    public static function of(AttributeInterface|Specification|\Reflector $attribute, string ...$fields): string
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

        if ($fields === []) {
            $fields = self::fields($attribute);
            if ($attribute instanceof OA\AbstractAttribute) {
                // a field the author wrote first, so a generated operationId gives way to the path
                usort($fields, static fn (string $one, string $other): int => (int) $attribute->isAuthored($other) <=> (int) $attribute->isAuthored($one));
            }
        }

        $named = [];
        if ($class->name === OA\Operation::class) {
            $named[] = self::field('method', $attribute->method ?? null);
        }
        foreach ($fields as $field) {
            $value = self::field($field, $attribute->{$field} ?? null);
            if ($value !== null) {
                $named[] = $value;
                break;
            }
        }
        $named = array_filter($named, static fn (?string $field): bool => $field !== null);

        return $named !== [] ? $label . '(' . implode(', ', $named) . ')' : $label;
    }

    /**
     * A field as it reads in code, or null where its value is not a string or an integer.
     */
    protected static function field(string $field, mixed $value): ?string
    {
        return match (true) {
            is_string($value) => $field . ': "' . str_replace('"', '\\"', $value) . '"',
            is_int($value) => $field . ': ' . $value,
            default => null,
        };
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
