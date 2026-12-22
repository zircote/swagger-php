<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Spec;

use OpenApi\Contracts\RefInterface;
use OpenApi\Contracts\TypeExpressionInterface;
use OpenApi\Spec\Concerns\RefTrait;
use OpenApi\Spec\Concerns\SchemaInputTrait;
use OpenApi\Spec\Concerns\TypeExpressionTrait;
use OpenApi\Undefined;

/**
 * Defines the structure and validation rules for a data type.
 *
 * On a class — becomes a reusable component schema (name inferred from class):
 *
 *   #[OA\Schema]
 *   class Pet {
 *       #[OA\Property]
 *       public string $name;
 *       #[OA\Property]
 *       public ?int $age;
 *   }
 *
 * Produces:
 *   components:
 *     schemas:
 *       Pet:
 *         type: object
 *         properties:
 *           name: { type: string }
 *           age: { type: integer, nullable: true }
 *
 * Inline — used within parameters, responses, or other schemas:
 *
 *   new OA\Schema(type: 'array', items: new OA\Schema(ref: Pet::class))
 *
 * Only a class supplies a name. On a method or a parameter, pass `schema:` explicitly;
 * without it the schema has no component name and is reported as missing one.
 *
 * A schema built in code can take its type from `setTypeExpression()`, written as a docblock writes
 * it, such as the return type of the method a response describes.
 *
 * @phpstan-type EnumValue string|int|float|bool|\UnitEnum
 * @phpstan-type TypeInput string|Type|list<string|Type>
 * @phpstan-type PropertiesInput array<array-key,Property|Schema|Type|Format>
 *
 * @see [Schema Object](https://spec.openapis.org/oas/v3.1.1.html#schema-object)
 * @see [JSON Schema](https://json-schema.org/draft/2020-12/json-schema-validation)
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD | \Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER | \Attribute::IS_REPEATABLE)]
class Schema extends AbstractAttribute implements RefInterface, TypeExpressionInterface
{
    use RefTrait;
    use SchemaInputTrait;
    use TypeExpressionTrait;

    public const ARRAY_PROPERTIES = [
        'items',
        'minItems',
        'maxItems',
        'uniqueItems',
        'prefixItems',
        'contains',
        'minContains',
        'maxContains',
        'unevaluatedItems',
    ];

    /** The name this attribute is filed under in `components`; null for an inline one. */
    public ?string $component = null;

    /** @var string|list<string>|null */
    public string|array|null $type = null;

    public ?string $format = null;

    /** @var list<Property>|null */
    public ?array $properties = null;

    public ?Xml $xml = null;

    /**
     * @param string|null                                       $schema                Deprecated since 6.12, removed in 8.0 - use `component` instead
     * @param string|null                                       $title                 A title for the schema
     * @param string|null                                       $description           A description of the schema (CommonMark syntax)
     * @param string|null                                       $ref                   A JSON Reference to a reusable schema
     * @param TypeInput|null                                    $type                  The value type(s) (string, number, integer, boolean, array, object, null)
     * @param string|Format|null                                $format                Further refines the type (e.g. int32, int64, float, double, date-time, email)
     * @param bool|null                                         $nullable              Whether the value can be null (OAS 3.0 only; use type array in 3.1+)
     * @param int|null                                          $minLength             Minimum string length
     * @param int|null                                          $maxLength             Maximum string length
     * @param string|null                                       $pattern               Regular expression pattern the string must match
     * @param string|null                                       $contentMediaType      The media type of string content encoding
     * @param string|null                                       $contentEncoding       The encoding used for string content (e.g. base64)
     * @param Schema|null                                       $contentSchema         Schema for the decoded content described by contentMediaType
     * @param int|float|null                                    $minimum               Minimum numeric value (inclusive)
     * @param int|float|null                                    $maximum               Maximum numeric value (inclusive)
     * @param int|float|bool|null                               $exclusiveMinimum      Exclusive minimum value
     * @param int|float|bool|null                               $exclusiveMaximum      Exclusive maximum value
     * @param int|float|null                                    $multipleOf            The value must be a multiple of this number
     * @param Schema|string|null                                $items                 Schema for array items
     * @param int|null                                          $minItems              Minimum number of array items
     * @param int|null                                          $maxItems              Maximum number of array items
     * @param bool|null                                         $uniqueItems           Whether array items must be unique
     * @param list<Schema>|null                                 $prefixItems           Schemas for positional array items (tuple validation)
     * @param Schema|bool|null                                  $contains              Schema that at least one array item must match
     * @param int|null                                          $minContains           Minimum number of items matching contains
     * @param int|null                                          $maxContains           Maximum number of items matching contains
     * @param Schema|bool|null                                  $unevaluatedItems      Schema for items not covered by other keywords
     * @param PropertiesInput|null                              $properties            Object property definitions, as a list of `Property` or keyed by property name
     * @param list<string>|null                                 $required              List of required property names
     * @param Schema|Schema\AdditionalProperties|bool|null      $additionalProperties  Schema or boolean for additional properties
     * @param array<string,Schema>|null                         $patternProperties     Schemas for properties matching regex patterns
     * @param int|null                                          $minProperties         Minimum number of properties
     * @param int|null                                          $maxProperties         Maximum number of properties
     * @param Schema|bool|null                                  $unevaluatedProperties Schema for properties not covered by other keywords
     * @param Schema|null                                       $propertyNames         Schema that property names must validate against
     * @param array<string,list<string>>|null                   $dependentRequired     Property-level required dependencies
     * @param array<string,Schema>|null                         $dependentSchemas      Property-level schema dependencies
     * @param list<Schema>|null                                 $allOf                 All schemas must match (AND composition)
     * @param list<Schema>|null                                 $anyOf                 At least one schema must match (OR composition)
     * @param list<Schema>|null                                 $oneOf                 Exactly one schema must match (XOR composition)
     * @param Schema|null                                       $not                   The schema must NOT match
     * @param Schema|null                                       $if                    Conditional schema (if-then-else)
     * @param Schema|null                                       $then                  Applied when 'if' succeeds
     * @param Schema|null                                       $else                  Applied when 'if' fails
     * @param list<EnumValue|class-string<\UnitEnum>|null>|null $enum                  Allowed values
     * @param mixed                                             $const                 A single allowed value
     * @param mixed                                             $example               An example value
     * @param list<mixed>|null                                  $examples              A list of example values
     * @param bool|null                                         $deprecated            Whether the schema is deprecated
     * @param bool|null                                         $readOnly              Whether the value is read-only
     * @param bool|null                                         $writeOnly             Whether the value is write-only
     * @param mixed                                             $default               The default value
     * @param Discriminator|null                                $discriminator         Discriminator for polymorphism
     * @param ExternalDocumentation|null                        $externalDocs          Additional external documentation
     * @param Xml|XmlNodeType|null                              $xml                   XML representation metadata; a node type alone stands for an `Xml` with only that `nodeType`
     * @param string|null                                       $component             The name this is filed under in `components`, which makes it a reusable component
     * @param array<string,mixed>|null                          $x                     Vendor extensions (x-* properties)
     * @param list<Attachable>|null                             $attachables           Reusable custom attachable attributes
     * @param Fan|null                                          $fan                   Where this attribute goes when more than one attribute could hold it
     */
    public function __construct(
        // Identity
        public ?string $schema = null,
        public ?string $title = null,
        public ?string $description = Undefined::UNDEFINED,

        // Reference
        public string|Schema\Ref|null $ref = null,

        // Core type
        string|Type|array|null $type = null,
        string|Format|null $format = null,
        public ?bool $nullable = null,

        // String constraints
        public ?int $minLength = null,
        public ?int $maxLength = null,
        public ?string $pattern = null,
        public ?string $contentMediaType = null,
        public ?string $contentEncoding = null,
        public ?Schema $contentSchema = null,

        // Numeric constraints
        public int|float|null $minimum = null,
        public int|float|null $maximum = null,
        public int|float|bool|null $exclusiveMinimum = null,
        public int|float|bool|null $exclusiveMaximum = null,
        public int|float|null $multipleOf = null,

        // Array constraints
        public Schema|string|null $items = null,
        public ?int $minItems = null,
        public ?int $maxItems = null,
        public ?bool $uniqueItems = null,
        public ?array $prefixItems = null,
        public Schema|bool|null $contains = null,
        public ?int $minContains = null,
        public ?int $maxContains = null,
        public Schema|bool|null $unevaluatedItems = null,

        // Object constraints
        ?array $properties = null,
        public ?array $required = null,
        public Schema|Schema\AdditionalProperties|bool|null $additionalProperties = null,
        public ?array $patternProperties = null,
        public ?int $minProperties = null,
        public ?int $maxProperties = null,
        public Schema|bool|null $unevaluatedProperties = null,
        public ?Schema $propertyNames = null,
        public ?array $dependentRequired = null,
        public ?array $dependentSchemas = null,

        // Composition
        public ?array $allOf = null,
        public ?array $anyOf = null,
        public ?array $oneOf = null,
        public ?Schema $not = null,

        // Conditional
        public ?Schema $if = null,
        public ?Schema $then = null,
        public ?Schema $else = null,

        // Enum/const
        public ?array $enum = null,
        public mixed $const = Undefined::UNDEFINED,

        // Examples
        public mixed $example = Undefined::UNDEFINED,
        public ?array $examples = null,

        // Meta
        public ?bool $deprecated = null,
        public ?bool $readOnly = null,
        public ?bool $writeOnly = null,
        public mixed $default = Undefined::UNDEFINED,

        // OpenAPI extensions on Schema
        public ?Discriminator $discriminator = null,
        public ?ExternalDocumentation $externalDocs = null,
        Xml|XmlNodeType|null $xml = null,
        ?string $component = null,
        ?array $x = null,
        ?array $attachables = null,
        ?Fan $fan = null,
    ) {
        $this->type = self::typeValue($type);
        $this->format = $format instanceof Format ? $format->value : $format;
        $this->properties = self::propertyList($properties);
        $this->xml = $xml instanceof XmlNodeType ? new Xml(nodeType: $xml) : $xml;
        $this->component = $component;
        if ($component === null && $this->schema !== null) {
            trigger_deprecation('zircote/swagger-php', '6.12', '`schema` is deprecated as the component name of %s and will be removed in 8.0; use `component`', static::class);
            $this->component = $this->schema;
        }

        parent::__construct(x: $x, attachables: $attachables, fan: $fan);
    }

    public function isRoot(): bool
    {
        return true;
    }

    public function merge(): array
    {
        return [
            Components::class => 'schemas[]',
            Property::class => 'schema',
            Parameter::class => 'schema',
            Header::class => 'schema',
            MediaType::class => 'schema',
        ];
    }

    public function contained(): array
    {
        return [
            Components::class => 'schemas[]',
        ];
    }
}
