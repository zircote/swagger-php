<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec;

/**
 * Defines a single property within a Schema object.
 *
 * The name comes from the property, parameter or constant the attribute sits on. A method
 * supplies none, so a getter needs `property:` explicitly; without it the property is
 * reported as missing one and omitted.
 *
 * @see [Schema Object](https://spec.openapis.org/oas/v3.1.1.html#schema-object)
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::TARGET_PARAMETER | \Attribute::TARGET_CLASS_CONSTANT | \Attribute::IS_REPEATABLE)]
class Property extends AbstractAttribute
{
    /**
     * @param string|null              $property    The property name
     * @param Schema|null              $schema      The schema defining the property type and constraints
     * @param array<string,mixed>|null $x           Vendor extensions (x-* properties)
     * @param list<Attachable>|null    $attachables Reusable custom attachable attributes
     * @param Fan|null                 $fan         Where this attribute goes when more than one attribute could hold it
     * @param bool|null                $required    Whether the parent schema lists this property as required; left out, the PHP declaration decides, and without one it is not
     */
    public function __construct(
        public ?string $property = null,
        public ?Schema $schema = null,
        ?array $x = null,
        ?array $attachables = null,
        ?Fan $fan = null,
        public ?bool $required = null,
    ) {
        parent::__construct(x: $x, attachables: $attachables, fan: $fan);
    }

    public function merge(): array
    {
        return [];
    }

    public function contained(): array
    {
        return [
            Schema::class => 'properties[]',
        ];
    }

    public function keyFields(): array
    {
        return ['property'];
    }
}
