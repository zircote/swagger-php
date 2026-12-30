<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec;

use OpenApi\Contracts\RefInterface;
use OpenApi\Spec\Concerns\RefTrait;
use OpenApi\Spec\Concerns\SchemaInputTrait;
use OpenApi\Undefined;

/**
 * Describes a single HTTP header.
 *
 * @see [Header Object](https://spec.openapis.org/oas/v3.1.1.html#header-object)
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
class Header extends AbstractAttribute implements RefInterface
{
    use RefTrait;
    use SchemaInputTrait;

    /** The name this attribute is filed under in `components`; null for an inline one. */
    public ?string $component = null;

    public ?string $style = null;

    public ?Schema $schema = null;

    /** @var list<MediaType>|null */
    public ?array $content = null;

    /**
     * @param string|null                    $header      The header name — the key the header nests under in a response or an encoding
     * @param string|null                    $description A brief description of the header (CommonMark syntax)
     * @param bool|null                      $required    Whether the header is mandatory
     * @param bool|null                      $deprecated  Whether the header is deprecated
     * @param string|Schema\Ref|null         $ref         A JSON Reference to a reusable header
     * @param string|ParameterStyle|null     $style       How the header value is serialized
     * @param bool|null                      $explode     Whether arrays/objects generate separate parameters
     * @param Schema|Type|Format|null        $schema      The schema defining the type for the header, or just its `Type` or `Format`
     * @param mixed                          $example     Example of the header's value
     * @param list<Example>|null             $examples    Examples of the header's value
     * @param MediaType|list<MediaType>|null $content     Content-type based header serialization
     * @param string|null                    $component   The name this is filed under in `components`, which makes it a reusable component
     * @param array<string,mixed>|null       $x           Vendor extensions (x-* properties)
     * @param list<Attachable>|null          $attachables Reusable custom attachable attributes
     * @param Fan|null                       $fan         Where this attribute goes when more than one attribute could hold it
     * @param string|null                    $summary     A short summary of what `ref` points to, written only beside `ref` and from OpenAPI 3.1 on
     */
    public function __construct(
        public ?string $header = null,
        public ?string $description = Undefined::UNDEFINED,
        public ?bool $required = null,
        public ?bool $deprecated = null,
        public string|Schema\Ref|null $ref = null,
        string|ParameterStyle|null $style = null,
        public ?bool $explode = null,
        Schema|Type|Format|null $schema = null,
        public mixed $example = Undefined::UNDEFINED,
        public ?array $examples = null,
        MediaType|array|null $content = null,
        ?string $component = null,
        ?array $x = null,
        ?array $attachables = null,
        ?Fan $fan = null,
        public ?string $summary = null,
    ) {
        $this->component = $component;
        $this->style = $style instanceof \BackedEnum ? $style->value : $style;
        $this->schema = self::schemaValue($schema);
        $this->content = self::wrapList($content);

        parent::__construct(x: $x, attachables: $attachables, fan: $fan);
    }

    public function isRoot(): bool
    {
        return $this->component !== null;
    }

    public function merge(): array
    {
        return [
            Components::class => 'headers[]',
            Response::class => 'headers[]',
            Encoding::class => 'headers[]',
        ];
    }

    public function contained(): array
    {
        return [
            Components::class => 'headers[]',
            Response::class => 'headers[]',
        ];
    }

    public function keyFields(): array
    {
        return ['header'];
    }
}
