<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec\Property;

use OpenApi\Spec as OA;

/**
 * Shortcut for a property that carries its own encoding definition.
 *
 * Instead of declaring `OA\Encoding` separately on the `OA\MediaType`, this attribute
 * bundles property and encoding together. The `MediaTypes` augmenter promotes the nested
 * encoding to the parent MediaType automatically.
 *
 * Allows to shorten this:
 *
 * ```php
 * new OA\MediaType\Json(
 *     properties: [
 *         new OA\Property(property: 'avatar', schema: new OA\Schema(type: 'object')),
 *     ],
 *     encoding: [
 *         new OA\Encoding(encoding: 'avatar', contentType: 'image/png'),
 *     ],
 * )
 * ```
 *
 * to this:
 *
 * ```php
 * new OA\MediaType\Json(
 *     properties: [
 *         new OA\Property\Encoded(
 *             property: 'avatar',
 *             schema: new OA\Schema(type: 'object'),
 *             encoding: new OA\Encoding(contentType: 'image/png'),
 *         ),
 *     ],
 * )
 * ```
 *
 * @see [Encoding Object](https://spec.openapis.org/oas/v3.1.1.html#encoding-object)
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::TARGET_PARAMETER | \Attribute::TARGET_CLASS_CONSTANT | \Attribute::IS_REPEATABLE)]
class Encoded extends OA\Property
{
    /**
     * @param string|null                      $property    The property name
     * @param OA\Schema|OA\Type|OA\Format|null $schema      The schema defining the property type and constraints, or just its `Type` or `Format`
     * @param array<string,mixed>|null         $x           Vendor extensions (x-* properties)
     * @param list<OA\Attachable>|null         $attachables Reusable custom attachable attributes
     * @param OA\Fan|null                      $fan         Where this attribute goes when more than one attribute could hold it
     * @param bool|null                        $required    Whether the parent schema lists this property as required; left out, the PHP declaration decides, and without one it is not
     */
    public function __construct(
        ?string $property = null,
        OA\Schema|OA\Type|OA\Format|null $schema = null,
        public ?OA\Encoding $encoding = null,
        ?array $x = null,
        ?array $attachables = null,
        ?OA\Fan $fan = null,
        ?bool $required = null,
    ) {
        parent::__construct(property: $property, schema: $schema, x: $x, attachables: $attachables, fan: $fan, required: $required);
    }

    public function merge(): array
    {
        return [];
    }

    public function contained(): array
    {
        return [
            OA\Schema::class => 'properties[]',
        ];
    }
}
