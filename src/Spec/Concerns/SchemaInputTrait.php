<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec\Concerns;

use OpenApi\OpenApiException;
use OpenApi\Spec\Format;
use OpenApi\Spec\Property;
use OpenApi\Spec\Schema;
use OpenApi\Spec\Type;

/**
 * Narrows the schema input `type`, `properties` and `schema` accept to what the model stores.
 *
 * Shared by `Schema`, the media types and the attributes that take a `schema`.
 *
 * @phpstan-import-type TypeInput from Schema
 * @phpstan-import-type PropertiesInput from Schema
 */
trait SchemaInputTrait
{
    /**
     * Narrows a `type` to the string, or list of strings, the model stores.
     *
     * @param TypeInput|null $type
     *
     * @return string|list<string>|null
     */
    protected static function typeValue(string|Type|array|null $type): string|array|null
    {
        if (!is_array($type)) {
            return $type instanceof Type ? $type->value : $type;
        }

        return array_values(array_map(static fn (string|Type $type): string => $type instanceof Type ? $type->value : $type, $type));
    }

    /**
     * Narrows a `schema` to the `Schema` the model stores.
     *
     * A `Type` stands for a schema that sets nothing but that type, and a `Format` for one with
     * that format and the type it implies.
     */
    protected static function schemaValue(Schema|Type|Format|null $schema): ?Schema
    {
        return match (true) {
            $schema instanceof Type => new Schema(type: $schema),
            $schema instanceof Format => new Schema(type: $schema->type(), format: $schema),
            default => $schema,
        };
    }

    /**
     * Turns keyed `properties` into the list of `Property` the model stores.
     *
     * A key names the property only where its value is a `Schema`, a `Type` or a `Format`, so a
     * list of `Property` passes through as it always has. A `Format` brings the type it implies.
     * A `Schema`, `Type` or `Format` without a string key has no name, and is an error.
     *
     * @param PropertiesInput|null $properties
     *
     * @return list<Property>|null
     *
     * @throws OpenApiException for a `Schema`, `Type` or `Format` without a string key
     */
    protected static function propertyList(?array $properties): ?array
    {
        if ($properties === null) {
            return null;
        }

        $list = [];
        foreach ($properties as $key => $value) {
            if ($value instanceof Property) {
                $list[] = $value;
                continue;
            }

            if (!is_string($key)) {
                throw new OpenApiException(sprintf(
                    'Property %s in properties needs a string key that names it',
                    $value instanceof Schema ? $value::class : $value::class . '::' . $value->name,
                ));
            }

            $list[] = new Property(property: $key, schema: self::schemaValue($value));
        }

        return $list;
    }
}
