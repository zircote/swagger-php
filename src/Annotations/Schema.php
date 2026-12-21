<?php declare(strict_types=1);

/**
 * @license Apache 2.0
 */

namespace OpenApi\Annotations;

use OpenApi\Analysis;
use OpenApi\Undefined;

/**
 * The definition of input and output data types.
 *
 * These types can be objects, but also primitives and arrays.
 *
 * This object is based on the [JSON Schema Specification](http://json-schema.org) and uses a predefined subset of it.
 * On top of this subset, there are extensions provided by this specification to allow for more complete documentation.
 *
 * @see [Schema Object](https://spec.openapis.org/oas/v3.1.1.html#schema-object)
 * @see [JSON Schema](http://json-schema.org/)
 *
 * @Annotation
 *
 * @deprecated since 7.0, removed in 8.0 - use `OpenApi\Spec\Schema` instead
 */
class Schema extends AbstractAnnotation
{
    use JsonSchemaTrait;

    /**
     * The relative or absolute path to the endpoint.
     *
     * @see [Reference Object](https://spec.openapis.org/oas/v3.1.1.html#reference-object)
     *
     * @var string|class-string|object
     */
    public $ref = Undefined::UNDEFINED;

    /**
     * The key into Components->schemas array.
     *
     * @var string
     */
    public $schema = Undefined::UNDEFINED;

    /**
     * Can be used to decorate a user interface with information about the data produced by this user interface.
     *
     * Preferably short; use <code>description</code> for more details.
     *
     * @var string
     */
    public $title = Undefined::UNDEFINED;

    /**
     * A description will provide explanation about the purpose of the instance described by this schema.
     *
     * @var string
     */
    public $description = Undefined::UNDEFINED;

    /**
     * The maximum number of properties allowed in an object instance.
     * An object instance is valid against this property if its number of properties is less than, or equal to, the
     * value of this attribute.
     *
     * @var int
     */
    public $maxProperties = Undefined::UNDEFINED;

    /**
     * The minimum number of properties allowed in an object instance.
     * An object instance is valid against this property if its number of properties is greater than, or equal to, the
     * value of this attribute.
     *
     * @var int
     */
    public $minProperties = Undefined::UNDEFINED;

    /**
     * An object instance is valid against this property if its property set contains all elements in this property's
     * array value.
     *
     * @var list<string>|string
     */
    public $required = Undefined::UNDEFINED;

    /**
     * A collection of properties to define for an object.
     *
     * Each property is represented as an instance of the <a href="#property">Property</a> class.
     *
     * @var list<Property>|string
     */
    public $properties = Undefined::UNDEFINED;

    /**
     * The type of the schema/property.
     *
     * OpenApi v3.0: The value MUST be one of "string", "number", "integer", "boolean", "array" or "object".
     *
     * Since OpenApi v3.1 an array of types may be used.
     *
     * @var string|non-empty-array<string>
     */
    public $type = Undefined::UNDEFINED;

    /**
     * The extending format for the previously mentioned type.
     *
     * @see [Data Types](https://spec.openapis.org/oas/v3.1.1.html#data-types)
     *
     * @var string
     */
    public $format = Undefined::UNDEFINED;

    /**
     * Required if type is "array". Describes the type of items in the array.
     *
     * @var Items
     */
    public $items = Undefined::UNDEFINED;

    /**
     * Determines the format of the array if type array is used.
     *
     * Possible values are:
     * - csv: comma separated values foo,bar.
     * - ssv: space separated values foo bar.
     * - tsv: tab separated values foo\tbar.
     * - pipes: pipe separated values foo|bar.
     * - multi: corresponds to multiple parameter instances instead of multiple values for a single instance
     * foo=bar&foo=baz. This is valid only for parameters of type <code>query</code> or <code>formData</code>. Default
     * value is csv.
     *
     * @var string
     */
    public $collectionFormat = Undefined::UNDEFINED;

    /**
     * A string instance is considered valid if the regular expression matches the instance successfully.
     *
     * @var string
     */
    public $pattern = Undefined::UNDEFINED;

    /**
     * A numeric instance is valid against "multipleOf" if the result of the division of the instance by this
     * property's value is an integer.
     *
     * @var int|float
     */
    public $multipleOf = Undefined::UNDEFINED;

    /**
     * Adds support for polymorphism.
     *
     * The discriminator is an object name that is used to differentiate between other schemas which may satisfy the
     * payload description. See Composition and Inheritance for more details.
     *
     * @var Discriminator
     */
    public $discriminator = Undefined::UNDEFINED;

    /**
     * Declares the property as "read only".
     *
     * Relevant only for Schema "properties" definitions.
     *
     * This means that it may be sent as part of a response but should not be sent as part of the request.
     * If the property is marked as readOnly being true and is in the required list, the required will take effect on
     * the response only. A property must not be marked as both readOnly and writeOnly being true. Default value is
     * false.
     *
     * @var bool
     */
    public $readOnly = Undefined::UNDEFINED;

    /**
     * Declares the property as "write only".
     *
     * Relevant only for Schema "properties" definitions.
     * Therefore, it may be sent as part of a request but should not be sent as part of the response.
     * If the property is marked as writeOnly being true and is in the required list, the required will take effect on
     * the request only. A property must not be marked as both readOnly and writeOnly being true. Default value is
     * false.
     *
     * @var bool
     */
    public $writeOnly = Undefined::UNDEFINED;

    /**
     * This may be used only on properties schemas.
     *
     * It has no effect on root schemas.
     * Adds additional metadata to describe the XML representation of this property.
     *
     * @var Xml
     */
    public $xml = Undefined::UNDEFINED;

    /**
     * Additional external documentation for this schema.
     *
     * @var ExternalDocumentation
     */
    public $externalDocs = Undefined::UNDEFINED;

    /**
     * A free-form property to include an example of an instance for this schema.
     *
     * To represent examples that cannot naturally be represented in JSON or YAML, a string value can be used to
     * contain the example with escaping where necessary.
     *
     * @var mixed
     */
    public $example = Undefined::UNDEFINED;

    /**
     * Examples of the schema.
     *
     * This is the JSON Schema keyword, so it takes a list of values. A nested <code>@OA\Examples</code>
     * contributes its <code>value</code> and nothing else.
     * The examples object is mutually exclusive of the example object.
     * Furthermore, if referencing a schema which contains an example, the examples value shall override the example provided by the schema.
     *
     * @since OpenAPI 3.1.0
     * @var array<mixed>
     */
    public $examples = Undefined::UNDEFINED;

    /**
     * Allows sending a null value for the defined schema.
     * Default value is false.
     *
     * This must not be used when using OpenApi version 3.1,
     * instead make the "type" property an array and add "null" as a possible type.
     *
     * @var bool
     *
     * @see https://www.openapis.org/blog/2021/02/16/migrating-from-openapi-3-0-to-3-1-0
     */
    public $nullable = Undefined::UNDEFINED;

    /**
     * Specifies that a schema is deprecated and should be transitioned out of usage.
     * Default value is false.
     *
     * @var bool
     */
    public $deprecated = Undefined::UNDEFINED;

    /**
     * An instance validates successfully against this property if it validates successfully against all schemas
     * defined by this property's value.
     *
     * @var array<Schema|\OpenApi\Attributes\Schema>
     */
    public $allOf = Undefined::UNDEFINED;

    /**
     * An instance validates successfully against this property if it validates successfully against at least one
     * schema defined by this property's value.
     *
     * @var array<Schema|\OpenApi\Attributes\Schema>
     */
    public $anyOf = Undefined::UNDEFINED;

    /**
     * An instance validates successfully against this property if it validates successfully against exactly one schema
     * defined by this property's value.
     *
     * @var array<Schema|\OpenApi\Attributes\Schema>
     */
    public $oneOf = Undefined::UNDEFINED;

    /**
     * https://spec.openapis.org/oas/v3.1.0.html#considerations-for-file-uploads
     * https://json-schema.org/draft/2020-12/draft-bhutton-json-schema-validation-00#rfc.section.8.3.
     *
     * @var string
     */
    public $contentEncoding = Undefined::UNDEFINED;

    /**
     * https://spec.openapis.org/oas/v3.1.0.html#considerations-for-file-uploads
     * https://json-schema.org/draft/2020-12/draft-bhutton-json-schema-validation-00#rfc.section.8.4.
     *
     * @var string
     */
    public $contentMediaType = Undefined::UNDEFINED;

    /**
     * @inheritdoc
     */
    public static $_types = [
        'title' => 'string',
        'description' => 'string',
        'required' => '[string]',
        'format' => 'string',
        'collectionFormat' => ['csv', 'ssv', 'tsv', 'pipes', 'multi'],
        'maximum' => 'number',
        'exclusiveMaximum' => 'boolean|number',
        'minimum' => 'number',
        'exclusiveMinimum' => 'boolean|number',
        'maxLength' => 'integer',
        'minLength' => 'integer',
        'pattern' => 'string',
        'maxItems' => 'integer',
        'minItems' => 'integer',
        'uniqueItems' => 'boolean',
        'multipleOf' => 'integer',
        'allOf' => '[' . Schema::class . ']',
        'oneOf' => '[' . Schema::class . ']',
        'anyOf' => '[' . Schema::class . ']',
        'prefixItems' => '[' . Schema::class . ']',
        'minContains' => 'integer',
        'maxContains' => 'integer',
        'contentEncoding' => 'string',
        'contentMediaType' => 'string',
    ];

    /**
     * @inheritdoc
     */
    public static $_nested = [
        Discriminator::class => 'discriminator',
        Items::class => 'items',
        Property::class => ['properties', 'property'],
        ExternalDocumentation::class => 'externalDocs',
        Examples::class => ['examples'],
        Xml::class => 'xml',
        AdditionalProperties::class => 'additionalProperties',
        Attachable::class => ['attachables'],
    ];

    /**
     * @inheritdoc
     */
    public static $_parents = [
        Components::class,
        Parameter::class,
        PathParameter::class,
        MediaType::class,
        Header::class,
    ];

    /**
     * Type safe nullable check.
     *
     * Defaults to `false` when nullable is not set.
     */
    public function isNullable(): bool
    {
        return !Undefined::isDefault($this->nullable) && $this->nullable;
    }

    /**
     * Check if the given type is valid for this schema.
     */
    public function hasType(string $type): bool
    {
        return in_array($type, (array) $this->type, strict: true);
    }

    public function jsonSerialize(): \stdClass
    {
        $data = parent::jsonSerialize();

        if ($this->_context->isVersion('3.0.x')) {
            unset($data->examples);
            foreach ([
                'contains', 'minContains', 'maxContains', 'prefixItems',
                'patternProperties', 'propertyNames', 'unevaluatedProperties', 'unevaluatedItems',
                'dependentRequired', 'dependentSchemas', 'if', 'then', 'else',
                'contentMediaType', 'contentEncoding', 'contentSchema',
            ] as $keyword) {
                unset($data->{$keyword});
            }
            if (isset($data->const)) {
                $data->enum = [$data->const];
                unset($data->const);
            }
            if (isset($data->not) && is_array($data->not) && array_key_exists('const', $data->not)) {
                $data->not = ['enum' => [$data->not['const']]];
            }
        } elseif (isset($data->examples)) {
            $data->examples = $this->exampleValues();

            if ($data->examples === []) {
                unset($data->examples);
            }
        }

        return $data;
    }

    #[\Override]
    public function validate(?Analysis $analysis = null, string $version = OpenApi::DEFAULT_VERSION, ?object $context = null): bool
    {
        $isValid = parent::validate($analysis, $version, $context);

        if ($this->hasType('array') && Undefined::isDefault($this->items)
            && (OpenApi::versionMatch($version, '3.0.x')
                || (Undefined::isDefault($this->prefixItems) && Undefined::isDefault($this->contains)))) {
            // 3.1 array schemas may describe their items via prefixItems or contains; 3.0 requires items
            $this->_context->logger->warning('@OA\\Items() is required when ' . $this->identity() . ' has type "array" in ' . $this->_context);

            $isValid = false;
        }

        if (OpenApi::versionMatch($version, '3.0.x')) {
            if (!Undefined::isDefault($this->examples)) {
                $this->_context->logger->warning(static::shorten(static::class) . '::examples is only allowed as of 3.1.0 in ' . $this->_context);
                $isValid = false;
            }

            // the same keywords the spec compiler warns about; the rest drop silently
            foreach (['prefixItems', 'unevaluatedProperties', 'unevaluatedItems'] as $keyword) {
                if (!Undefined::isDefault($this->{$keyword})) {
                    $this->_context->logger->warning($this->identity() . ': ' . $keyword . ' is not supported in OpenAPI 3.0 in ' . $this->_context);
                    $isValid = false;
                }
            }
            if (!Undefined::isDefault($this->if) || !Undefined::isDefault($this->then) || !Undefined::isDefault($this->else)) {
                $this->_context->logger->warning($this->identity() . ': if/then/else is not supported in OpenAPI 3.0 in ' . $this->_context);
                $isValid = false;
            }
        }

        // the keyword takes values, so an annotation other than `@OA\Examples` is serialised whole
        $nested = static::$_nested[Examples::class] ?? null;
        if (is_array($nested) && count($nested) === 1) {
            foreach ((array) $this->examples as $example) {
                if ($example instanceof AbstractAnnotation && !$example instanceof Examples) {
                    $this->_context->logger->warning($this->identity() . '->examples takes values, not ' . $example->identity() . ' in ' . $example->_context);
                    $isValid = false;
                }
            }
        }

        return $isValid;
    }

    /**
     * `examples` on a schema is the JSON Schema keyword, and takes a list of values. Values are
     * kept as written; a nested `@OA\Examples` contributes its value, so an example carrying an
     * `externalValue`, or nothing but a summary, has none to give and drops out — a list has
     * nowhere to put the rest of an Example Object. Use a media type, parameter or header for
     * those: their `examples` is a map of Example Objects and keeps every field.
     *
     * @return list<mixed>
     */
    protected function exampleValues(): array
    {
        $values = [];

        foreach ((array) $this->examples as $example) {
            if (!$example instanceof Examples) {
                $values[] = $example;
            } elseif (!Undefined::isDefault($example->value)) {
                $values[] = $example->value;
            }
        }

        return $values;
    }
}
