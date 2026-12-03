<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec;

use OpenApi\Contracts\RefInterface;
use OpenApi\Spec\Concerns\RefTrait;
use OpenApi\Undefined;

/**
 * Describes an example value for a parameter, media type, or schema.
 *
 * @see [Example Object](https://spec.openapis.org/oas/v3.1.1.html#example-object)
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER | \Attribute::IS_REPEATABLE)]
class Example extends AbstractAttribute implements RefInterface
{
    use RefTrait;

    /** The name this attribute is filed under in `components`; null for an inline one. */
    public ?string $component = null;

    /**
     * @param string|null              $example         The example name — the key the example nests under in a media type, parameter or header
     * @param string|null              $summary         Short description of the example
     * @param string|null              $description     Long description of the example (CommonMark syntax)
     * @param mixed                    $value           Embedded literal example value
     * @param string|null              $externalValue   A URI pointing to the literal example
     * @param string|null              $ref             A JSON Reference to a reusable example
     * @param string|null              $component       The name this is filed under in `components`, which makes it a reusable component
     * @param array<string,mixed>|null $x               Vendor extensions (x-* properties)
     * @param list<Attachable>|null    $attachables     Reusable custom attachable attributes
     * @param Fan|null                 $fan             Where this attribute goes when more than one attribute could hold it
     * @param mixed                    $dataValue       The example value before serialization, from OpenAPI 3.2 on; mutually exclusive with `value`
     * @param string|null              $serializedValue The example value after serialization, from OpenAPI 3.2 on; mutually exclusive with `value` and `externalValue`
     */
    public function __construct(
        public ?string $example = null,
        public ?string $summary = null,
        public ?string $description = null,
        public mixed $value = Undefined::UNDEFINED,
        public ?string $externalValue = null,
        public string|Schema\Ref|null $ref = null,
        ?string $component = null,
        ?array $x = null,
        ?array $attachables = null,
        ?Fan $fan = null,
        public mixed $dataValue = Undefined::UNDEFINED,
        public ?string $serializedValue = null,
    ) {
        $this->component = $component;

        parent::__construct(x: $x, attachables: $attachables, fan: $fan);
    }

    public function isRoot(): bool
    {
        return $this->component !== null;
    }

    public function merge(): array
    {
        return [
            Components::class => 'examples[]',
            MediaType::class => 'examples[]',
            Parameter::class => 'examples[]',
            Header::class => 'examples[]',
        ];
    }

    public function contained(): array
    {
        return [
            Components::class => 'examples[]',
            MediaType::class => 'examples[]',
            Parameter::class => 'examples[]',
            Header::class => 'examples[]',
        ];
    }

    public function keyFields(): array
    {
        return ['example'];
    }
}
