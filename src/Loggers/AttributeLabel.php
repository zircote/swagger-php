<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Loggers;

use OpenApi\Contracts\AttributeInterface;
use OpenApi\Spec as OA;
use OpenApi\Specification;

/**
 * How a message names an attribute: as it reads in code, `OA\Schema(component: "Pet")`.
 *
 * One field identifies the attribute: its component name where it has one, otherwise the first of
 * its `keyFields()` that is set. Without a value there, the class alone.
 * An attribute class outside the spec namespace is named by its short name.
 */
class AttributeLabel
{
    protected const SPEC_NAMESPACE = 'OpenApi\\Spec\\';

    public static function of(AttributeInterface|Specification $attribute): string
    {
        if ($attribute instanceof Specification) {
            return 'Components';
        }

        $class = $attribute::class;
        $label = str_starts_with($class, self::SPEC_NAMESPACE)
            ? 'OA\\' . substr($class, strlen(self::SPEC_NAMESPACE))
            : (new \ReflectionClass($attribute))->getShortName();

        foreach (self::fields($attribute) as $field) {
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
}
